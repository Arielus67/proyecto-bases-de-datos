<?php

namespace App\Http\Controllers;

use App\Support\Seo;
use Illuminate\Http\Request;

/** Páginas de soluciones de la página comercial (config/soluciones.php). */
class SolucionController extends Controller
{
    public function __invoke(Request $request, string $clave)
    {
        $pagina = config("soluciones.paginas.{$clave}");
        abort_unless(Seo::comercial() && $pagina, 404);

        return view("soluciones.{$clave}", [
            'clave' => $clave,
            'pagina' => $pagina,
            'cliente' => ContratacionController::clienteDe($request),
        ]);
    }
}
