<?php

namespace App\Http\Middleware;

use App\Support\DosPasos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si la política exige la verificación en dos pasos al empleado (por defecto, a quien tiene
 * permisos administrativos) y todavía no la configuró, solo puede entrar a «Seguridad de la
 * cuenta» hasta activarla. No aplica si la tabla aún no existe (falta restaurante:actualizar).
 */
class ExigirDosPasos
{
    private const PERMITIDAS = ['cuenta.seguridad', 'cuenta.seguridad.*', 'logout', 'sesion.latido', 'legal.*', 'plataforma.*'];

    public function handle(Request $request, Closure $next): Response
    {
        // Solo empleados de un restaurante (la consola de la plataforma usa otro guard)
        $empleado = $request->user() instanceof \App\Models\Empleado ? $request->user() : null;

        if (! $empleado || $request->routeIs(...self::PERMITIDAS)) {
            return $next($request);
        }

        if (DosPasos::obligatoria($empleado) && DosPasos::disponible() && ! DosPasos::activa($empleado)) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'Debe activar la verificación en dos pasos.'], 403);
            }

            return redirect()->route('cuenta.seguridad')
                ->with('error', 'Por seguridad, tu cuenta debe usar verificación en dos pasos. Actívala para continuar.');
        }

        return $next($request);
    }
}
