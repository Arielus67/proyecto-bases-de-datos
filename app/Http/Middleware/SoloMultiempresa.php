<?php

namespace App\Http\Middleware;

use App\Support\Inquilino;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** La consola de la plataforma solo existe con MULTIEMPRESA=true. */
class SoloMultiempresa
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Inquilino::habilitado(), 404);

        $respuesta = $next($request);
        // Datos de todas las empresas: nunca en la caché del navegador ni de un proxy
        $respuesta->headers->set('Cache-Control', 'no-store, private');

        return $respuesta;
    }
}
