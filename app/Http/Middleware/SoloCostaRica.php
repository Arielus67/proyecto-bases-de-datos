<?php

namespace App\Http\Middleware;

use App\Support\Pais;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Funciones que existen solo en Costa Rica (factura electrónica de Hacienda, catálogo CABYS). */
class SoloCostaRica
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Pais::facturacionElectronica(), 404);

        return $next($request);
    }
}
