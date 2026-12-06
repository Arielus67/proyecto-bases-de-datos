<?php

namespace App\Http\Controllers;

use App\Support\Preferencias;
use App\Support\PreciosPlanes;
use Illuminate\Http\Request;

/**
 * Página inicial «/».
 *
 * - Con sesión: lleva al módulo de inicio del empleado (como antes).
 * - Cliente que ya pagó (cookie de su contratación): lleva a «Mi plan», salvo que pida ver los planes (?planes=1).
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

        // Un cliente que ya pagó ve su plan; los planes, solo si los pide («Ver planes y precios»)
        $cliente = ContratacionController::clienteDe($request);
        if ($cliente && ! $request->boolean('planes')) {
            return redirect()->route('mi-plan');
        }

        $datos = ContratacionController::datosVentana();

        return view('inicio.pagina', $datos + [
            'cliente' => $cliente,
            'comparacion' => self::comparacion($datos['planes']),
            'preguntas' => config('planes.preguntas'),
            'mesesGratis' => (int) config('planes.meses_gratis_anual'),
        ]);
    }

    /**
     * Planes con los valores derivados que muestra la página (ahorro anual, total de usuarios), en
     * la moneda y el idioma del visitante. Sin los ocultos desde la consola, salvo que se pidan
     * todos (para nombrar el plan de una contratación ya hecha).
     */
    public static function planes(bool $soloVisibles = true, ?string $moneda = null): array
    {
        $moneda ??= Preferencias::moneda();
        $planes = [];

        foreach ((array) config('planes.lista') as $clave => $plan) {
            if ($soloVisibles && ! ($plan['visible'] ?? true)) {
                continue;
            }

            if ($moneda === 'USD') {
                if (empty($plan['usd']['mensual'])) {
                    // Sin precio en dólares no se puede contratar con PayPal
                    if ($soloVisibles) {
                        continue;
                    }
                } else {
                    $plan = array_replace($plan, array_intersect_key((array) $plan['usd'], PreciosPlanes::CAMPOS));
                }
            }

            if (Preferencias::ingles()) {
                foreach (['nombre', 'descripcion', 'incluye_anterior', 'incluye'] as $campo) {
                    if (! empty($plan['en'][$campo])) {
                        $plan[$campo] = $plan['en'][$campo];
                    }
                }
            }

            // Promoción vigente: el precio de lista en esta moneda, para mostrarlo tachado
            $plan['antes'] = isset($plan['precio_lista'][$moneda]['mensual']) ? $plan['precio_lista'][$moneda] : null;
            $plan['etiqueta_promocion'] = ! empty($plan['promocion_vigente'])
                ? (string) ((Preferencias::ingles() ? ($plan['promocion']['etiqueta_en'] ?? '') : '') ?: ($plan['promocion']['etiqueta'] ?? '') ?: '−' . (int) $plan['promocion']['porcentaje'] . ' %')
                : null;

            $plan['clave'] = $clave;
            $plan['moneda'] = $moneda;
            $plan['anual_por_mes'] = round($plan['anual'] / 12, 2);
            $plan['ahorro_anual'] = $plan['mensual'] * 12 - $plan['anual'];
            $plan['total_usuarios'] = array_sum($plan['usuarios']);
            $planes[$clave] = $plan;
        }

        return $planes;
    }

    /**
     * Tabla comparativa con una columna por plan mostrado: [texto, valor del 1.º plan, del 2.º…].
     * Un plan creado en la consola toma la columna del plan de lista en que se basa.
     */
    public static function comparacion(array $planes): array
    {
        return array_map(
            fn (array $fila) => array_merge([$fila[0]], array_map(fn ($clave) => $fila[PreciosPlanes::columnaComparacion($clave)] ?? true, array_keys($planes))),
            (array) config('planes.comparacion')
        );
    }
}
