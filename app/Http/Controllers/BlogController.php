<?php

namespace App\Http\Controllers;

use App\Support\Seo;
use Illuminate\Http\Request;

/** Blog de la página comercial: artículos en vistas Blade, listados en config/blog.php. */
class BlogController extends Controller
{
    public function indice(Request $request)
    {
        abort_unless(Seo::comercial(), 404);

        return view('blog.indice', [
            'articulos' => config('blog.articulos'),
            'cliente' => ContratacionController::clienteDe($request),
        ]);
    }

    public function articulo(Request $request, string $slug)
    {
        $articulo = config("blog.articulos.{$slug}");
        abort_unless(Seo::comercial() && $articulo && view()->exists("blog.articulos.{$slug}"), 404);

        // Otros artículos para seguir leyendo (los más recientes, sin el actual)
        $otros = collect(config('blog.articulos'))->except($slug)->take(3)->all();

        return view("blog.articulos.{$slug}", [
            'slug' => $slug,
            'articulo' => $articulo,
            'otros' => $otros,
            'cliente' => ContratacionController::clienteDe($request),
        ]);
    }
}
