<?php

namespace App\Http\Middleware;

use App\Support\Preferencias;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Idioma y moneda de las páginas públicas (ver App\Support\Preferencias). */
class PreferenciasPublicas
{
    public function handle(Request $request, Closure $next): Response
    {
        Preferencias::aplicar($request);

        $respuesta = $next($request);

        // La misma URL cambia según la cookie de idioma y moneda: ninguna caché debe mezclarlas
        $respuesta->headers->set('Vary', trim($respuesta->headers->get('Vary', '') . ', Cookie', ', '));
        $respuesta->headers->set('Content-Language', Preferencias::idioma());

        return $respuesta;
    }
}
