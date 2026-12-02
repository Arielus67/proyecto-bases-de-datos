<?php

namespace App\Http\Middleware;

use App\Models\BitacoraEvento;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Envíos que pueden repetirse sin duplicar nada: comandas, rondas, entregas, cambios de cocina y
 * cobros. El navegador manda la clave X-Idempotencia (una por operación) y, si la misma operación
 * llega otra vez (reintento al volver la conexión, la respuesta anterior se perdió en la red), se
 * devuelve la respuesta guardada en lugar de ejecutarla de nuevo.
 *
 * X-Sin-Conexion (hora en milisegundos) indica que la operación se hizo sin internet y se envía
 * después: queda en la bitácora con la hora real en que se hizo.
 */
class Idempotente
{
    /** Las respuestas se guardan una semana: más que cualquier corte de internet razonable. */
    private const DIAS = 7;

    public function handle(Request $request, Closure $next): Response
    {
        $clave = (string) $request->header('X-Idempotencia', '');
        if ($clave === '') {
            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9_-]{16,80}$/', $clave)) {
            return response()->json(['success' => false, 'error' => 'La clave de la operación no es válida.'], 422);
        }

        $id = 'idempotencia:' . hash('sha256', implode('|', [
            $request->user()?->getAuthIdentifier() ?? '-', $request->method(), $request->path(), $clave,
        ]));

        try {
            // Dos envíos simultáneos de la misma operación: el segundo espera y recibe la misma respuesta
            return Cache::lock($id . ':bloqueo', 60)->block(20, function () use ($id, $request, $next) {
                if (is_array($guardada = Cache::get($id))) {
                    return response($guardada['cuerpo'], $guardada['estado'], [
                        'Content-Type' => $guardada['tipo'],
                        'X-Idempotencia-Repetida' => '1',
                    ]);
                }

                $respuesta = $next($request);
                $estado = $respuesta->getStatusCode();

                // Solo se guarda lo que se hizo. Un rechazo (validación, pedido ya cobrado, sesión vencida,
                // error del servidor) no registró nada: al reintentar se vuelve a evaluar, por ejemplo
                // después de corregir lo que impedía el cobro.
                if ($estado >= 200 && $estado < 300) {
                    Cache::put($id, [
                        'estado' => $estado,
                        'cuerpo' => (string) $respuesta->getContent(),
                        'tipo' => $respuesta->headers->get('Content-Type', 'application/json'),
                    ], now()->addDays(self::DIAS));

                    $this->registrarSinConexion($request);
                }

                return $respuesta;
            });
        } catch (LockTimeoutException) {
            return response()->json(['success' => false, 'error' => 'La operación se está procesando; se reintentará.'], 503);
        }
    }

    private function registrarSinConexion(Request $request): void
    {
        $hecha = (string) $request->header('X-Sin-Conexion', '');
        if (! ctype_digit($hecha)) {
            return;
        }

        $momento = \Illuminate\Support\Carbon::createFromTimestampMs((int) $hecha)->setTimezone(config('app.timezone'));
        // Una hora futura o de hace más de una semana no es creíble: se registra igual, marcada
        $dudosa = $momento->isFuture() || $momento->lt(now()->subDays(self::DIAS));

        BitacoraEvento::registrar('OPERACION_SIN_CONEXION', sprintf(
            '%s %s hecha sin conexión el %s%s y enviada el %s.',
            $request->method(),
            '/' . ltrim($request->path(), '/'),
            $momento->format('d/m/Y H:i:s'),
            $dudosa ? ' (hora del dispositivo dudosa)' : '',
            now()->format('d/m/Y H:i:s'),
        ));
    }
}
