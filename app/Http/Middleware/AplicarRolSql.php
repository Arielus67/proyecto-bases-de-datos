<?php

namespace App\Http\Middleware;

use App\Support\Inquilino;
use App\Support\UsuarioBdEmpresa;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con DB_IMPERSONAR_ROLES=true, las pantallas de mesero, cocina y caja corren con los
 * permisos de su rol de MySQL (SET ROLE rol_x) y al terminar vuelven al rol por defecto.
 * Solo tiene efecto si la aplicación se conecta con un usuario que tenga esos roles
 * concedidos (restaurante_app, creado por el script 2); con root no restringe nada.
 */
class AplicarRolSql
{
    private const ROLES_SQL = [
        'mesero' => 'rol_mesero',
        'cocinero' => 'rol_cocinero',
        'cajero' => 'rol_cajero',
    ];

    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        $rol = self::ROLES_SQL[$modulo] ?? null;
        $conexion = DB::connection();

        if ($rol === null || ! config('restaurante.impersonar_roles_sql') || $conexion->getDriverName() !== 'mysql') {
            return $next($request);
        }

        // Los permisos del empleado se leen antes de cambiar de rol (rol_x no ve EMPLEADO completo)
        // (ni ROL, que usa la cabecera de la sesión): se cargan antes de cambiar de rol
        $request->user()?->permisos();
        $request->user()?->loadMissing('rol');
        \App\Support\Sp::precargarFirmas();
        // Una empresa con usuario de MySQL propio usa sus roles propios (rol_mesero_e7...)
        $empresa = Inquilino::actual();
        if ($empresa?->usuario_bd) {
            $rol = UsuarioBdEmpresa::rol(substr($rol, 4), $empresa->base_datos);
        }

        $conexion->statement("SET ROLE {$rol}");

        try {
            return $next($request);
        } finally {
            $conexion->statement('SET ROLE DEFAULT');
        }
    }
}
