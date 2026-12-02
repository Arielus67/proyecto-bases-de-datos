<?php

namespace App\Support\Plataforma;

use App\Support\Inquilino;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Estado de las cuentas del personal guardado en la base central (CUENTA_ESTADO): el bloqueo
 * temporal que pone la consola y el último inicio de sesión. Se identifica por empresa y
 * empleado, no por correo, para que sobreviva a cambios de correo y a sincronizarCuentas().
 */
final class EstadoCuenta
{
    private static function tabla()
    {
        return DB::connection(Inquilino::conexionCentral())->table('CUENTA_ESTADO');
    }

    /** Fila de una cuenta (o null). */
    public static function de(int $idEmpresa, int $idEmpleado): ?object
    {
        try {
            return self::tabla()->where('id_empresa', $idEmpresa)->where('id_empleado', $idEmpleado)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Todas las cuentas de una empresa, por id_empleado. */
    public static function deEmpresa(int $idEmpresa): Collection
    {
        try {
            return self::tabla()->where('id_empresa', $idEmpresa)->get()->keyBy('id_empleado');
        } catch (\Throwable) {
            return collect();
        }
    }

    /** Motivo legible si la cuenta está bloqueada ahora; null si puede entrar. */
    public static function motivoBloqueo(int $idEmpresa, int $idEmpleado): ?string
    {
        $fila = self::de($idEmpresa, $idEmpleado);

        if (! $fila || ! self::bloqueada($fila)) {
            return null;
        }

        return 'Su cuenta está bloqueada' . (self::esIndefinido($fila) ? '' : ' hasta el ' . Carbon::parse($fila->bloqueado_hasta)->format('d/m/Y H:i'))
            . '. Pida ayuda al administrador de su restaurante.';
    }

    public static function bloqueada(?object $fila): bool
    {
        return $fila !== null && $fila->bloqueado_hasta !== null && Carbon::parse($fila->bloqueado_hasta)->isFuture();
    }

    /** Los bloqueos «sin fecha» se guardan a 100 años. */
    public static function esIndefinido(?object $fila): bool
    {
        return $fila !== null && $fila->bloqueado_hasta !== null && Carbon::parse($fila->bloqueado_hasta)->year >= now()->year + 50;
    }

    public static function bloquear(int $idEmpresa, int $idEmpleado, ?Carbon $hasta, string $motivo): void
    {
        self::tabla()->upsert([[
            'id_empresa' => $idEmpresa,
            'id_empleado' => $idEmpleado,
            'bloqueado_hasta' => ($hasta ?? now()->addYears(100))->toDateTimeString(),
            'motivo_bloqueo' => mb_substr($motivo, 0, 255),
        ]], ['id_empresa', 'id_empleado'], ['bloqueado_hasta', 'motivo_bloqueo']);
    }

    public static function desbloquear(int $idEmpresa, int $idEmpleado): void
    {
        self::tabla()->where('id_empresa', $idEmpresa)->where('id_empleado', $idEmpleado)
            ->update(['bloqueado_hasta' => null, 'motivo_bloqueo' => null]);
    }

    /** Último inicio de sesión (lo llama el login del personal). Nunca interrumpe el acceso. */
    public static function registrarAcceso(int $idEmpresa, int $idEmpleado, ?string $ip): void
    {
        try {
            self::tabla()->upsert([[
                'id_empresa' => $idEmpresa,
                'id_empleado' => $idEmpleado,
                'ultimo_acceso' => now()->toDateTimeString(),
                'ultima_ip' => $ip ? mb_substr($ip, 0, 45) : null,
            ]], ['id_empresa', 'id_empleado'], ['ultimo_acceso', 'ultima_ip']);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar el último acceso', ['empresa' => $idEmpresa, 'empleado' => $idEmpleado, 'error' => $e->getMessage()]);
        }
    }
}
