<?php

namespace App\Http\Middleware;

use App\Support\Inquilino;
use App\Support\PlanEmpresa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reglas de la empresa activa que dependen de su plan:
 *
 *  - Primera vez: el administrador elige el nombre de la empresa antes de usar el sistema.
 *  - Plan vencido (después de los días de gracia): solo se consulta. Las peticiones que
 *    guardan algo (POST, PUT, PATCH, DELETE) se rechazan, salvo salir y la seguridad de la cuenta.
 */
class VerificarPlanEmpresa
{
    private const SIEMPRE_PERMITIDAS = [
        'logout', 'sesion.latido', 'sesion.token', 'legal.*', 'cuenta.seguridad', 'cuenta.seguridad.*',
        'bienvenida', 'bienvenida.guardar', 'mi-cuenta.plan', 'contratar.*', 'mi-plan', 'mi-plan.*', 'plataforma.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $empresa = Inquilino::actual();
        // Solo empleados de un restaurante (la consola de la plataforma usa otro guard)
        $empleado = $request->user() instanceof \App\Models\Empleado ? $request->user() : null;

        if (! $empresa || ! $empleado || $request->routeIs(...self::SIEMPRE_PERMITIDAS)) {
            return $next($request);
        }

        if (! $empresa->configurada && $empleado->can('empresa.configurar') && ! $request->expectsJson()) {
            return redirect()->route('bienvenida');
        }

        if (PlanEmpresa::soloLectura() && ! $request->isMethodSafe()) {
            $mensaje = 'El plan de ' . $empresa->nombre . ' venció el ' . $empresa->vence_en->format('d/m/Y')
                . '. Puede consultar su información, pero para registrar pedidos, cobros o cambios debe renovarlo.';

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 402);
            }

            return back()->with('error', $mensaje);
        }

        return $next($request);
    }
}
