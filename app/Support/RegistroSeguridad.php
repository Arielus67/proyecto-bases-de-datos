<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Bitácora de actividad sospechosa (storage/logs/seguridad-AAAA-MM-DD.log, 90 días):
 * contraseñas o códigos incorrectos, bloqueos por intentos, formularios sin token CSRF válido,
 * enlaces firmados alterados o vencidos y accesos denegados a módulos sin permiso.
 * Nunca se registran contraseñas ni códigos.
 */
class RegistroSeguridad
{
    public static function evento(string $tipo, array $datos = []): void
    {
        $peticion = request();

        try {
            Log::channel('seguridad')->warning($tipo, $datos + [
                'ip' => $peticion?->ip(),
                'metodo' => $peticion?->method(),
                'ruta' => $peticion?->path(),
                'empleado' => Auth::guard('web')->id(),
                'operador' => Auth::guard('plataforma')->id(),
                'empresa' => Inquilino::id(),
                'navegador' => mb_substr((string) $peticion?->userAgent(), 0, 200),
            ]);
        } catch (\Throwable) {
            // El registro nunca debe impedir que la petición siga
        }
    }
}
