<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Registro de lo que hace cada operador en la consola de la plataforma (base central). */
final class BitacoraPlataforma
{
    public static function registrar(string $accion, string $detalle, ?int $idEmpresa = null): void
    {
        try {
            DB::connection(Inquilino::conexionCentral())->table('BITACORA_PLATAFORMA')->insert([
                'id_operador' => Auth::guard('plataforma')->id(),
                'id_empresa' => $idEmpresa,
                'accion' => Str::limit($accion, 40, ''),
                'detalle' => Str::limit($detalle, 500, ''),
                'direccion_ip' => request()?->ip(),
                'fecha_hora' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar en la bitácora de la plataforma', ['accion' => $accion, 'error' => $e->getMessage()]);
        }
    }

    /** Últimos eventos, con el nombre del operador y de la empresa. */
    /** Últimos cambios hechos desde la consola; los inicios y cierres de sesión quedan guardados pero no se listan. */
    public static function recientes(int $limite = 12, ?int $idEmpresa = null): \Illuminate\Support\Collection
    {
        try {
            return DB::connection(Inquilino::conexionCentral())->table('BITACORA_PLATAFORMA as b')
                ->leftJoin('OPERADOR_PLATAFORMA as o', 'o.id_operador', '=', 'b.id_operador')
                ->leftJoin('EMPRESA_CLIENTE as e', 'e.id_empresa', '=', 'b.id_empresa')
                ->when($idEmpresa, fn ($q) => $q->where('b.id_empresa', $idEmpresa))
                ->whereNotIn('b.accion', ['acceso', 'salida'])
                ->orderByDesc('b.id_evento')
                ->limit($limite)
                ->get(['b.*', 'o.nombre as operador', 'e.nombre as empresa']);
        } catch (\Throwable) {
            return collect();
        }
    }
}
