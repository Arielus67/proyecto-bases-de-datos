<?php

namespace App\Console\Commands;

use App\Models\EmpresaCliente;
use App\Support\Inquilino;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Ejecuta un comando en la base de cada empresa activa de la plataforma (respaldos, depuración,
 * factura electrónica, actualizaciones del esquema). Si falla en una empresa, sigue con las demás.
 *
 *   php artisan empresas:ejecutar restaurante:respaldar
 *   php artisan empresas:ejecutar restaurante:actualizar --empresa=3
 */
class EjecutarPorEmpresa extends Command
{
    private const PERMITIDOS = ['restaurante:respaldar', 'restaurante:depurar', 'fe:procesar', 'restaurante:actualizar'];

    protected $signature = 'empresas:ejecutar
        {comando : restaurante:respaldar, restaurante:depurar, fe:procesar o restaurante:actualizar}
        {--empresa= : Solo esta empresa (id)}';

    protected $description = 'Ejecuta un comando de mantenimiento en la base de cada empresa';

    public function handle(): int
    {
        $comando = (string) $this->argument('comando');

        if (! in_array($comando, self::PERMITIDOS, true)) {
            $this->error('Comando no permitido. Use: ' . implode(', ', self::PERMITIDOS));

            return self::FAILURE;
        }

        if (! Inquilino::habilitado()) {
            return $this->call($comando);
        }

        $empresas = EmpresaCliente::where('estado', EmpresaCliente::ACTIVA)
            ->when($this->option('empresa'), fn ($q, $id) => $q->whereKey((int) $id))
            ->orderBy('id_empresa')
            ->get();

        $fallas = 0;

        foreach ($empresas as $empresa) {
            $this->line("== {$empresa->nombre} ({$empresa->base_datos}) ==");

            try {
                $codigo = Inquilino::conEmpresa($empresa, function () use ($comando, $empresa) {
                    $parametros = $comando === 'restaurante:actualizar' ? ['--base' => $empresa->base_datos] : [];
                    $codigo = Artisan::call($comando, $parametros);
                    $this->output->write(Artisan::output());

                    return $codigo;
                });
                $fallas += $codigo === self::SUCCESS ? 0 : 1;
            } catch (Throwable $e) {
                $fallas++;
                $this->error($e->getMessage());
            }
        }

        return $fallas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
