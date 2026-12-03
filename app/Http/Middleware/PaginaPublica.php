<?php

namespace App\Http\Middleware;

use App\Support\Seo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marca la petición como página comercial pública: se deja indexar y puede cargar la
 * analítica (si se configuró y el visitante la acepta). Todo lo demás lleva
 * «X-Robots-Tag: noindex, nofollow» (CabecerasSeguridad).
 *
 * En la instalación de un restaurante (PAGINA_COMERCIAL=false) nada es indexable.
 */
class PaginaPublica
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Seo::comercial()) {
            $request->attributes->set('indexable', true);
        }

        return $next($request);
    }
}
