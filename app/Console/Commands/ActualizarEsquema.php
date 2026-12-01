<?php

namespace App\Console\Commands;

use App\Support\ActualizadorEsquema;
use Illuminate\Console\Command;

/**
 * Aplica las actualizaciones pendientes de database/sql/actualizaciones sin borrar datos.
 * Usa la cuenta administradora (DB_BACKUP_USERNAME), igual que los respaldos.
 */
class ActualizarEsquema extends Command
{
    protected $signature = 'restaurante:actualizar
        {--base= : Base de datos (por defecto DB_DATABASE)}
        {--estado : Solo muestra la versión actual y las pendientes}';

    protected $description = 'Aplica las actualizaciones pendientes del esquema de la base de datos';

    public function handle(): int
    {
        $base = $this->option('base') ?: null;

        try {
            $pendientes = ActualizadorEsquema::pendientes($base);
            $this->line('Versión actual del esquema: ' . ActualizadorEsquema::versionActual($base));

            if ($pendientes === []) {
                $this->info('La base está al día.');

                return self::SUCCESS;
            }

            $this->line('Pendientes: ' . implode(', ', array_map('basename', $pendientes)));

            if ($this->option('estado')) {
                return self::SUCCESS;
            }

            ActualizadorEsquema::aplicarPendientes($base, fn ($nombre) => $this->info('Aplicada ' . $nombre));
        } catch (\Throwable $e) {
            $this->error('No se pudo actualizar: ' . $e->getMessage());
            $this->line('Haga un respaldo antes de reintentar. La actualización que falló no quedó marcada como aplicada.');

            return self::FAILURE;
        }

        $this->call('cache:clear');
        $this->info('Base actualizada a la versión ' . ActualizadorEsquema::versionActual($base) . '.');

        return self::SUCCESS;
    }
}
