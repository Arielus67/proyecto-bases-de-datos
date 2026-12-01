<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Guarda un valor en una variable de sesión de MySQL (@app_<clave>), que los triggers
 * de auditoría leen. Ejemplo: establecer('id_empleado', 5) deja @app_id_empleado = 5.
 */
class SesionSql
{
    public static function establecer(string $clave, int|string|null $valor): void
    {
        $conexion = DB::connection();

        if ($conexion->getDriverName() !== 'mysql' || ! preg_match('/^[a-z_]+$/', $clave)) {
            return;
        }

        $conexion->statement("SET @app_{$clave} = ?", [$valor]);
    }
}
