<?php

namespace App\Support;

use App\Models\Empleado;
use App\Models\EmpresaCliente;
use App\Models\Rol;
use Illuminate\Support\Str;

/**
 * Lo que permite el plan contratado por la empresa activa: qué módulos (permisos) incluye,
 * cuántos usuarios de cada rol y si se puede operar (vigente o en gracia) o solo consultar.
 * Sin empresa activa (un solo restaurante, pruebas) no restringe nada.
 */
final class PlanEmpresa
{
    /** Grupos de usuarios del plan (config/planes.php → usuarios) */
    public const GRUPOS = ['administrador', 'mesero', 'cajero', 'cocina'];

    public static function permite(string $permiso): bool
    {
        $plan = Inquilino::actual()?->plan;

        if ($plan === null) {
            return true;
        }

        foreach ((array) config("planes.restricciones.{$plan}", []) as $patron) {
            if (Str::is($patron, $permiso)) {
                return false;
            }
        }

        return true;
    }

    /** true cuando el plan venció y pasaron los días de gracia: solo se puede consultar. */
    public static function soloLectura(): bool
    {
        return Inquilino::actual()?->vigencia() === EmpresaCliente::VENCIDA;
    }

    /** Usuarios incluidos por grupo, sin contar los extra. */
    public static function incluidos(EmpresaCliente $empresa): array
    {
        $usuarios = (array) config("planes.lista.{$empresa->plan}.usuarios", []);

        return array_map(fn ($grupo) => (int) ($usuarios[$grupo] ?? 0), array_combine(self::GRUPOS, self::GRUPOS));
    }

    /** Grupo del plan al que cuenta un rol: mesero, cajero, cocina o administrador. */
    public static function grupoDeRol(?Rol $rol): string
    {
        return match ($rol?->puestoOperativo()) {
            Rol::MESERO => 'mesero',
            Rol::CAJERO => 'cajero',
            Rol::COCINERO => 'cocina',
            default => 'administrador',
        };
    }

    /**
     * Empleados activos por grupo en la empresa activa.
     *
     * @return array<string, int>
     */
    public static function enUso(?int $sinContarEmpleado = null): array
    {
        $conteo = array_fill_keys(self::GRUPOS, 0);

        Empleado::with('rol.permisos')
            ->where('activo', 1)
            ->when($sinContarEmpleado, fn ($q) => $q->where('id_empleado', '!=', $sinContarEmpleado))
            ->get()
            ->each(function (Empleado $empleado) use (&$conteo) {
                $conteo[self::grupoDeRol($empleado->rol)]++;
            });

        return $conteo;
    }

    /** Usuarios extra que ya se están usando (los que pasan de lo incluido en cada grupo). */
    public static function extraEnUso(EmpresaCliente $empresa, array $enUso): int
    {
        $incluidos = self::incluidos($empresa);

        return array_sum(array_map(fn ($grupo) => max(0, $enUso[$grupo] - $incluidos[$grupo]), self::GRUPOS));
    }

    /**
     * Comprueba si la empresa activa puede tener un empleado activo más con ese rol. Devuelve
     * el mensaje de error, o null si el plan lo permite.
     */
    public static function motivoSinCupo(?Rol $rol, ?int $empleadoQueSeEdita = null): ?string
    {
        $empresa = Inquilino::actual();

        if (! $empresa) {
            return null;
        }

        $grupo = self::grupoDeRol($rol);
        $enUso = self::enUso($empleadoQueSeEdita);
        $enUso[$grupo]++;

        if (self::extraEnUso($empresa, $enUso) <= $empresa->usuarios_extra) {
            return null;
        }

        $incluidos = self::incluidos($empresa)[$grupo];
        $nombreGrupo = mb_strtolower((string) config("planes.roles.{$grupo}." . ($incluidos === 1 ? 'nombre' : 'plural'), $grupo));
        $extra = $empresa->usuarios_extra === 1 ? '1 usuario extra' : $empresa->usuarios_extra . ' usuarios extra';

        return "Su plan {$empresa->nombrePlan()} incluye {$incluidos} {$nombreGrupo}" . ($incluidos === 1 ? ' activo' : ' activos') . " y {$extra}, y ya están en uso. "
            . 'Desactive otro usuario o agregue usuarios extra desde «Mi plan».';
    }
}
