<?php

namespace App\Support\Plataforma;

use App\Models\EmpresaCliente;
use App\Support\Inquilino;
use App\Support\SesionUnica;
use Illuminate\Support\Facades\DB;

/**
 * Cierre forzado de sesiones del personal desde la consola. La sesión se invalida en el
 * servidor: se borra su fila de SESION_ACTIVA (base del restaurante) y, en la siguiente
 * petición de esa persona, VerificarSesionUnica no encuentra su token y la saca del sistema.
 * El sistema no emite tokens de API ni «recordarme»: la sesión es la única credencial viva.
 */
final class SesionesPlataforma
{
    /** Cierra la sesión de una cuenta. Devuelve cuántas se cerraron. */
    public static function cerrarUsuario(EmpresaCliente $empresa, int $idEmpleado): int
    {
        return Inquilino::conEmpresa($empresa, function () use ($idEmpleado) {
            $abiertas = DB::table('SESION_ACTIVA')->where('id_empleado', $idEmpleado)->count();
            SesionUnica::cerrar($idEmpleado);

            return $abiertas;
        });
    }

    /** Cierra una sesión concreta (por su id en SESION_ACTIVA). Devuelve el id del empleado o null. */
    public static function cerrarSesion(EmpresaCliente $empresa, int $idSesion): ?array
    {
        return Inquilino::conEmpresa($empresa, function () use ($idSesion) {
            $sesion = DB::table('SESION_ACTIVA as s')->join('EMPLEADO as e', 'e.id_empleado', '=', 's.id_empleado')
                ->where('s.id_sesion', $idSesion)->first(['s.id_empleado', 's.token', 'e.nombre', 'e.apellido', 'e.correo']);

            if (! $sesion) {
                return null;
            }

            SesionUnica::cerrar((int) $sesion->id_empleado, $sesion->token);

            return ['id_empleado' => (int) $sesion->id_empleado, 'nombre' => trim($sesion->nombre . ' ' . $sesion->apellido), 'correo' => $sesion->correo];
        });
    }

    /** Cierra todas las sesiones de un restaurante. Devuelve cuántas se cerraron. */
    public static function cerrarEmpresa(EmpresaCliente $empresa): int
    {
        if ($empresa->estado === EmpresaCliente::CREANDO) {
            return 0;
        }

        return Inquilino::conEmpresa($empresa, function () {
            $ids = DB::table('SESION_ACTIVA')->distinct()->pluck('id_empleado');
            $ids->each(fn ($id) => SesionUnica::cerrar((int) $id));

            return $ids->count();
        });
    }
}
