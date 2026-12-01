<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Página inicial «/».
 *
 * - Con sesión: lleva al módulo de inicio del empleado (como antes).
 * - Sin sesión: muestra la página comercial de Arqenta System con los planes, o el inicio de
 *   sesión si la instalación la apagó (PAGINA_COMERCIAL=false).
 */
class PaginaInicialController extends Controller
{
    public function __invoke(Request $request)
    {
        if ($request->user()) {
            return app(AuthController::class)->inicio($request);
        }

        if (! config('restaurante.pagina_comercial')) {
            return redirect()->route('login');
        }

        return view('inicio.pagina', [
            'planes' => self::planes(),
            'roles' => config('planes.roles'),
            'comparacion' => config('planes.comparacion'),
            'preguntas' => config('planes.preguntas'),
            'simbolo' => config('planes.simbolo'),
            'mesesGratis' => (int) config('planes.meses_gratis_anual'),
            'correoVentas' => config('restaurante.marca.correo'),
            'whatsapp' => config('restaurante.marca.whatsapp'),
            'iva' => (float) config('planes.iva_porcentaje', 13),
            'marca' => config('restaurante.marca.nombre') ?: 'Arqenta System',
        ]);
    }

    /** Planes con los valores derivados que muestra la página (ahorro anual, total de usuarios). */
    public static function planes(): array
    {
        $planes = [];

        foreach (config('planes.lista') as $clave => $plan) {
            $plan['clave'] = $clave;
            $plan['anual_por_mes'] = round($plan['anual'] / 12, 2);
            $plan['ahorro_anual'] = $plan['mensual'] * 12 - $plan['anual'];
            $plan['total_usuarios'] = array_sum($plan['usuarios']);
            $planes[$clave] = $plan;
        }

        return $planes;
    }
}
