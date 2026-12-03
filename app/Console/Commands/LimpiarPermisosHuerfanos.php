<?php

namespace App\Console\Commands;

use App\Support\AprovisionadorEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Revoca los permisos de MySQL que apuntan a bases de empresa que ya no existen.
 * DROP DATABASE no borra los GRANT: sin esto, una base nueva con el mismo nombre los heredaría.
 * Solo toca bases con el prefijo de las empresas; la principal y la central nunca.
 */
class LimpiarPermisosHuerfanos extends Command
{
    protected $signature = 'empresas:limpiar-permisos {--revisar : Solo muestra lo que se revocaría}';

    protected $description = 'Revoca los permisos de MySQL de bases de empresa que ya se borraron';

    public function handle(): int
    {
        $prefijo = strtolower((string) config('restaurante.multiempresa.prefijo_base', 'RestauranteDB_e'));
        $existentes = array_map(fn ($fila) => strtolower((string) array_values((array) $fila)[0]), DB::select('SHOW DATABASES'));
        $huerfanas = [];

        foreach (DB::select('SHOW GRANTS') as $fila) {
            $permiso = (string) array_values((array) $fila)[0];

            if (preg_match('/ ON `([A-Za-z0-9_]+)`\./', $permiso, $m)) {
                $base = preg_replace('/_seguridad$/i', '', $m[1]);

                if (str_starts_with(strtolower($base), $prefijo) && ! in_array(strtolower($base), $existentes, true)) {
                    $huerfanas[strtolower($base)] = $base;
                }
            }
        }

        if ($huerfanas === []) {
            $this->info('No hay permisos huérfanos.');

            return self::SUCCESS;
        }

        foreach ($huerfanas as $base) {
            if ($this->option('revisar')) {
                $this->line("{$base}: tiene permisos y la base ya no existe.");

                continue;
            }

            $this->line("{$base}: " . AprovisionadorEmpresa::revocarPermisos($base) . ' permisos revocados.');
        }

        return self::SUCCESS;
    }
}
