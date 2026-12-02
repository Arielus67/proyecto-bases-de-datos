<?php

namespace App\Http\Middleware;

use App\Support\BitacoraPlataforma;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Después de auth:plataforma, en cada petición de la consola:
 *  - el operador sigue activo (si lo desactivan, se le cierra la sesión al instante);
 *  - la sesión no lleva más de N minutos sin uso (restaurante.multiempresa.minutos_consola);
 *  - pasó el segundo paso; quien aún no lo configuró solo puede configurarlo o salir.
 */
class VerificarOperador
{
    public const VERIFICADO = 'plataforma.dos_pasos_ok';

    public const ACTIVIDAD = 'plataforma.ultima_actividad';

    private const SIN_SEGUNDO_PASO = ['plataforma.dos-pasos.configurar', 'plataforma.dos-pasos.activar', 'plataforma.salir'];

    public function handle(Request $request, Closure $next): Response
    {
        $operador = Auth::guard('plataforma')->user();

        if (! $operador) {
            return $next($request);
        }

        $minutos = max(5, (int) config('restaurante.multiempresa.minutos_consola', 30));
        $ultima = (int) $request->session()->get(self::ACTIVIDAD, 0);

        if (! $operador->activo || ($ultima > 0 && time() - $ultima > $minutos * 60)) {
            if ($operador->activo) {
                BitacoraPlataforma::registrar('sesion_expirada', "Sesión cerrada tras {$minutos} minutos sin uso.", null, 'operador', $operador->id_operador);
            }

            Auth::guard('plataforma')->logout();
            $request->session()->forget([self::VERIFICADO, self::ACTIVIDAD]);
            $request->session()->regenerateToken();

            return redirect()->route('plataforma.acceso')->withErrors([
                'correo' => $operador->activo ? "Su sesión se cerró tras {$minutos} minutos sin uso. Entre de nuevo." : 'Esta cuenta de la consola está desactivada.',
            ]);
        }

        $request->session()->put(self::ACTIVIDAD, time());

        // Tiene el segundo paso pero esta sesión no lo pasó (no debería ocurrir): a entrar de nuevo
        if (! $request->session()->get(self::VERIFICADO) && $operador->tieneDosPasos()) {
            Auth::guard('plataforma')->logout();
            $request->session()->forget([self::VERIFICADO, self::ACTIVIDAD]);

            return redirect()->route('plataforma.acceso');
        }

        if (! $request->session()->get(self::VERIFICADO) && ! $request->routeIs(...self::SIN_SEGUNDO_PASO)) {
            return redirect()->route('plataforma.dos-pasos.configurar');
        }

        return $next($request);
    }
}
