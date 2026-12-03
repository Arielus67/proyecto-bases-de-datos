<?php

namespace App\Support;

use App\Models\Empleado;
use App\Models\Rol;

/**
 * Nadie administra a alguien con más permisos que él ni reparte permisos que no tiene.
 *
 * Sin esta regla, quien solo puede editar empleados podría cambiar el ID en la dirección,
 * abrir la ficha del administrador y cambiarle la contraseña, o asignarse un rol más alto.
 */
class Jerarquia
{
    /** Permisos del rol que el actor no tiene (vacío si puede manejarlos todos). */
    public static function faltantes(Empleado $actor, array $permisos): array
    {
        return array_values(array_diff(array_unique($permisos), $actor->permisos()));
    }

    public static function puedeOtorgar(Empleado $actor, array $permisos): bool
    {
        return self::faltantes($actor, $permisos) === [];
    }

    public static function permisosDeRol(?Rol $rol): array
    {
        return $rol ? $rol->permisos()->pluck('clave')->all() : [];
    }

    public static function puedeManejarRol(Empleado $actor, ?Rol $rol): bool
    {
        return self::puedeOtorgar($actor, self::permisosDeRol($rol));
    }

    /** ¿Puede editar o eliminar la cuenta de este empleado? */
    public static function puedeManejarEmpleado(Empleado $actor, Empleado $empleado): bool
    {
        return self::puedeManejarRol($actor, $empleado->rol);
    }

    /** Ids de los roles que el actor puede asignar (todos sus permisos están dentro de los suyos). */
    public static function rolesAsignables(Empleado $actor): array
    {
        return Rol::with('permisos')->get()
            ->filter(fn (Rol $rol) => self::puedeOtorgar($actor, $rol->permisos->pluck('clave')->all()))
            ->pluck('id_rol')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function mensajeEmpleado(): string
    {
        return 'No puede modificar a una persona que tiene permisos que usted no tiene.';
    }

    public static function mensajeRol(): string
    {
        return 'No puede modificar un rol que tiene permisos que usted no tiene.';
    }
}
