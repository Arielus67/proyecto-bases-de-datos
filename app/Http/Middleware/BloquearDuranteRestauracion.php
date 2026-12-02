<?php

namespace App\Http\Middleware;

use App\Support\Restauracion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mientras se restaura un respaldo, el resto de usuarios recibe un 503 (no puede registrar
 * pedidos ni cobros que se perderían al reemplazar la base). Solo pasa quien inició la
 * restauración.
 */
class BloquearDuranteRestauracion
{
    public function handle(Request $request, Closure $next): Response
    {
        $responsable = Restauracion::enCurso();

        if ($responsable !== null && (int) ($request->user() instanceof \App\Models\Empleado ? $request->user()->id_empleado : 0) !== $responsable) {
            $mensaje = 'Se está restaurando un respaldo de la base de datos. Intenta de nuevo en unos minutos.';

            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 503, ['Retry-After' => '60'])
                : response()->view('errors.503', ['mensaje' => $mensaje], 503, ['Retry-After' => '60']);
        }

        return $next($request);
    }
}
