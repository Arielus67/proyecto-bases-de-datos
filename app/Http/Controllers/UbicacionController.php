<?php

namespace App\Http\Controllers;

use App\Support\Ubicaciones;
use Illuminate\Http\JsonResponse;

/**
 * API interna (JSON) de países y división territorial, para las listas en cascada
 * país → provincia → cantón → distrito. Los datos son locales (resources/data/ubicaciones).
 *
 *   GET /api/ubicaciones/paises
 *   GET /api/ubicaciones/{pais}/provincias
 *   GET /api/ubicaciones/{pais}/provincias/{provincia}/cantones
 *   GET /api/ubicaciones/{pais}/provincias/{provincia}/cantones/{canton}/distritos
 *
 * {provincia} y {canton} aceptan el código (p. ej. 1 y 101) o el nombre.
 */
class UbicacionController extends Controller
{
    public function paises(): JsonResponse
    {
        $datos = collect(Ubicaciones::paises())
            ->map(fn ($nombre, $codigo) => ['codigo' => $codigo, 'nombre' => $nombre, 'division' => Ubicaciones::tieneDivision($codigo)])
            ->values();

        return $this->responder(['paises' => $datos]);
    }

    public function provincias(string $pais): JsonResponse
    {
        $pais = $this->pais($pais);

        return $this->responder([
            'pais' => $pais,
            'niveles' => Ubicaciones::niveles($pais),
            'division' => Ubicaciones::tieneDivision($pais),
            'provincias' => Ubicaciones::provincias($pais),
        ]);
    }

    public function cantones(string $pais, string $provincia): JsonResponse
    {
        $lista = Ubicaciones::cantones($this->pais($pais), $provincia);
        abort_if($lista === [], 404, 'La provincia no existe.');

        return $this->responder(['cantones' => $lista]);
    }

    public function distritos(string $pais, string $provincia, string $canton): JsonResponse
    {
        $lista = Ubicaciones::distritos($this->pais($pais), $provincia, $canton);
        abort_if($lista === [], 404, 'El cantón no existe en esa provincia.');

        return $this->responder(['distritos' => $lista]);
    }

    private function pais(string $pais): string
    {
        $pais = strtoupper($pais);
        abort_unless(Ubicaciones::existePais($pais), 404, 'El país no existe.');

        return $pais;
    }

    /** Los datos casi nunca cambian: el navegador puede guardarlos un día. */
    private function responder(array $datos): JsonResponse
    {
        return response()->json($datos)->header('Cache-Control', 'private, max-age=86400');
    }
}
