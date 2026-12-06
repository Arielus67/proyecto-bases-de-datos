<?php

namespace App\Console\Commands;

use App\Http\Controllers\ContratacionController;
use App\Models\Contratacion;
use App\Models\EmpresaCliente;
use App\Support\Inquilino;
use App\Support\Onvo;
use Illuminate\Console\Command;
use Throwable;

/**
 * Red de seguridad de los pagos con tarjeta: si el cliente cerró el navegador después de pagar y el
 * webhook de ONVO no llegó, la contratación quedaría PENDIENTE. Cada 5 minutos se consultan en ONVO
 * las pendientes de las últimas 48 horas (con unos minutos de margen para que el cliente termine).
 */
class ConciliarPagosOnvo extends Command
{
    protected $signature = 'onvo:conciliar {--minutos=5 : Antigüedad mínima de la contratación pendiente}';

    protected $description = 'Confirma en ONVO o PayPal las contrataciones que quedaron pendientes';

    public function handle(ContratacionController $controlador): int
    {
        $this->reintentarEmpresas($controlador);

        if (! Onvo::configurado() && ! \App\Support\PayPal::configurado()) {
            $this->line('Ni ONVO ni PayPal están configurados; no hay nada que conciliar.');

            return self::SUCCESS;
        }

        $pendientes = Contratacion::where('estado', Contratacion::PENDIENTE)
            ->whereNotNull('sesion_pasarela')
            ->where('sesion_pasarela', '!=', '')
            ->where('fecha_creacion', '<=', now()->subMinutes(max(0, (int) $this->option('minutos'))))
            ->where('fecha_creacion', '>=', now()->subHours(48))
            ->orderBy('fecha_creacion')
            ->limit(50)
            ->get();

        foreach ($pendientes as $contratacion) {
            try {
                $controlador->conciliar($contratacion);
                $this->line("{$contratacion->numero_orden}: " . $contratacion->refresh()->estado);
            } catch (Throwable $e) {
                $this->warn("{$contratacion->numero_orden}: {$e->getMessage()}");
            }
        }

        $this->info($pendientes->count() . ' contratación(es) revisada(s).');

        return self::SUCCESS;
    }

    /** Pagadas cuya empresa no se terminó de crear, o cuya renovación no se aplicó. */
    private function reintentarEmpresas(ContratacionController $controlador): void
    {
        if (! Inquilino::habilitado()) {
            return;
        }

        $sinTerminar = Contratacion::where('estado', Contratacion::PAGADA)
            ->where(function ($q) {
                $q->where(fn ($n) => $n->where('tipo', Contratacion::NUEVA)->where(fn ($e) => $e->whereNull('id_empresa')
                    ->orWhereIn('id_empresa', EmpresaCliente::where('estado', EmpresaCliente::CREANDO)->select('id_empresa'))))
                    ->orWhere(fn ($r) => $r->where('tipo', Contratacion::RENOVACION)->whereNull('fecha_aplicacion'));
            })
            ->orderBy('fecha_pago')
            ->limit(10)
            ->get();

        foreach ($sinTerminar as $contratacion) {
            $controlador->conciliar($contratacion);
            $this->line("{$contratacion->numero_orden}: empresa " . ($contratacion->refresh()->empresa?->estado ?? 'sin crear'));
        }
    }
}
