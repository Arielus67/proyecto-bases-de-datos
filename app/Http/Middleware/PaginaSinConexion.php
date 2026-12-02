<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pantallas de trabajo (mesero, cocina, caja) que el service worker puede guardar en el dispositivo
 * para abrirlas sin internet. Solo se marca la página completa (no los fragmentos del sondeo) y
 * nunca la que trae la animación de bienvenida del inicio de sesión.
 */
class PaginaSinConexion
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        if ($request->isMethod('GET') && ! $request->ajax() && $respuesta->getStatusCode() === 200
            && str_contains((string) $respuesta->headers->get('Content-Type'), 'text/html')
            && ! str_contains((string) $respuesta->getContent(), 'id="bienvenida"')) {
            $respuesta->headers->set('X-Guardar-Sin-Conexion', '1');
        }

        return $respuesta;
    }
}
