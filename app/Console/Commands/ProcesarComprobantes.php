<?php

namespace App\Console\Commands;

use App\Support\Fe\Configuracion;
use App\Support\Fe\Emisor;
use Illuminate\Console\Command;

/**
 * Envía a Hacienda los comprobantes pendientes y consulta la respuesta de los enviados.
 * Corre cada minuto desde el programador (routes/console.php); los que Hacienda no atendió
 * se reintentan con espera creciente.
 */
class ProcesarComprobantes extends Command
{
    protected $signature = 'fe:procesar {--limite=50 : Máximo de comprobantes por corrida}';

    protected $description = 'Envía los comprobantes electrónicos pendientes a Hacienda y consulta su respuesta';

    public function handle(): int
    {
        if (! Configuracion::actual()) {
            $this->line('La facturación electrónica no está instalada (actualización 006).');

            return self::SUCCESS;
        }

        $ids = Emisor::porProcesar(max(1, (int) $this->option('limite')));

        foreach ($ids as $id) {
            $estado = Emisor::procesar($id);
            $this->line("Comprobante {$id}: {$estado}");
        }

        $this->info(count($ids) . ' comprobante(s) procesado(s).');

        return self::SUCCESS;
    }
}
