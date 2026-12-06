<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Auditoría de la plataforma (BITACORA_PLATAFORMA, base central): quién hizo qué, sobre qué
 * restaurante o cuenta, desde qué IP, y los datos antes y después del cambio.
 * La tabla es de solo lectura: disparadores en MySQL rechazan UPDATE y DELETE.
 */
final class BitacoraPlataforma
{
    /** Nombre legible de cada acción registrada. */
    public const ACCIONES = [
        'acceso' => 'Inicio de sesión en la consola',
        'salida' => 'Cierre de sesión en la consola',
        'acceso_fallido' => 'Intento de acceso fallido',
        'dos_pasos_fallido' => 'Código de verificación incorrecto',
        'dos_pasos_activado' => 'Verificación en dos pasos activada',
        'sesion_expirada' => 'Sesión de la consola cerrada por inactividad',
        'empresa_creada' => 'Restaurante creado',
        'empresa_editada' => 'Plan o datos cambiados',
        'empresa_suspendida' => 'Restaurante suspendido',
        'empresa_reactivada' => 'Restaurante reactivado',
        'empresa_desactivada' => 'Restaurante desactivado',
        'empresa_activada' => 'Restaurante activado',
        'empresa_bloqueada' => 'Acceso del restaurante bloqueado',
        'empresa_desbloqueada' => 'Bloqueo del restaurante retirado',
        'empresa_eliminada' => 'Restaurante eliminado',
        'empresa_restaurada' => 'Restaurante restaurado',
        'sesiones_cerradas' => 'Sesiones cerradas a la fuerza',
        'personal_agregado' => 'Cuenta creada',
        'personal_editado' => 'Cuenta editada',
        'rol_cambiado' => 'Rol cambiado',
        'personal_activado' => 'Cuenta activada',
        'personal_desactivado' => 'Cuenta desactivada',
        'personal_bloqueado' => 'Cuenta bloqueada',
        'personal_desbloqueado' => 'Cuenta desbloqueada',
        'personal_eliminado' => 'Cuenta eliminada',
        'enlace_contrasena' => 'Enlace de contraseña generado',
        'contrasena_restablecida' => 'Contraseña restablecida',
        'plan_editado' => 'Plan editado',
        'plan_creado' => 'Plan creado',
        'plan_eliminado' => 'Plan eliminado',
        'precios_cambiados' => 'Precios de un plan cambiados',
        'precios_restablecidos' => 'Precios de un plan restablecidos',
        'operador_activado' => 'Operador activado',
        'operador_desactivado' => 'Operador desactivado',
        'exportacion' => 'Listado exportado',
    ];

    /** Acciones que no son cambios (sesiones de la consola); se guardan pero no llenan los resúmenes. */
    public const DE_SESION = ['acceso', 'salida', 'sesion_expirada'];

    /** Señales de actividad sospechosa. */
    public const SOSPECHOSAS = ['acceso_fallido', 'dos_pasos_fallido'];

    /**
     * @param  string|null  $entidad  empresa, usuario, operador, sesion
     * @param  array|null  $antes  datos anteriores al cambio
     * @param  array|null  $despues  datos posteriores al cambio
     */
    public static function registrar(
        string $accion,
        string $detalle,
        ?int $idEmpresa = null,
        ?string $entidad = null,
        string|int|null $idEntidad = null,
        ?array $antes = null,
        ?array $despues = null,
    ): void {
        try {
            DB::connection(Inquilino::conexionCentral())->table('BITACORA_PLATAFORMA')->insert([
                'id_operador' => Auth::guard('plataforma')->id(),
                'id_empresa' => $idEmpresa,
                'accion' => Str::limit($accion, 40, ''),
                'detalle' => Str::limit($detalle, 500, ''),
                'direccion_ip' => request()?->ip(),
                'fecha_hora' => now(),
                'entidad' => $entidad ?? ($idEmpresa ? 'empresa' : null),
                'id_entidad' => $idEntidad !== null ? Str::limit((string) $idEntidad, 100, '') : ($idEmpresa && $entidad === null ? (string) $idEmpresa : null),
                'antes' => $antes !== null ? json_encode($antes, JSON_UNESCAPED_UNICODE) : null,
                'despues' => $despues !== null ? json_encode($despues, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar en la bitácora de la plataforma', ['accion' => $accion, 'error' => $e->getMessage()]);
        }
    }

    /** Consulta base con el nombre del operador y del restaurante. */
    public static function consulta(): Builder
    {
        return DB::connection(Inquilino::conexionCentral())->table('BITACORA_PLATAFORMA as b')
            ->leftJoin('OPERADOR_PLATAFORMA as o', 'o.id_operador', '=', 'b.id_operador')
            ->leftJoin('EMPRESA_CLIENTE as e', 'e.id_empresa', '=', 'b.id_empresa')
            ->select(['b.*', 'o.nombre as operador', 'e.nombre as empresa']);
    }

    /** Últimos cambios (sin inicios y cierres de sesión de la consola). */
    public static function recientes(int $limite = 12, ?int $idEmpresa = null, ?string $usuario = null): Collection
    {
        try {
            return self::consulta()
                ->when($idEmpresa, fn ($q) => $q->where('b.id_empresa', $idEmpresa))
                ->when($usuario, fn ($q) => $q->where('b.entidad', 'usuario')->where('b.id_entidad', $usuario))
                ->whereNotIn('b.accion', self::DE_SESION)
                ->orderByDesc('b.id_evento')
                ->limit($limite)
                ->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    public static function nombreAccion(string $accion): string
    {
        return self::ACCIONES[$accion] ?? Str::headline($accion);
    }

    /**
     * Diferencias legibles entre antes y después: [['campo' => 'Plan', 'antes' => 'Esencial', 'despues' => 'Premium'], ...]
     */
    public static function diferencias(object $evento): array
    {
        $antes = json_decode((string) ($evento->antes ?? ''), true) ?: [];
        $despues = json_decode((string) ($evento->despues ?? ''), true) ?: [];
        $campos = array_unique(array_merge(array_keys($antes), array_keys($despues)));

        return array_values(array_map(fn ($campo) => [
            'campo' => $campo,
            'antes' => self::valor($antes[$campo] ?? null),
            'despues' => self::valor($despues[$campo] ?? null),
        ], $campos));
    }

    private static function valor(mixed $valor): string
    {
        return match (true) {
            $valor === null, $valor === '' => '—',
            is_bool($valor) => $valor ? 'Sí' : 'No',
            is_array($valor) => implode(', ', $valor),
            default => (string) $valor,
        };
    }
}
