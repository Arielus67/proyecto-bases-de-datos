<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Cierra la sesión del restaurante (guard «web») sin tocar la de la consola de la plataforma.
 *
 * Los dos guards comparten la misma cookie de sesión: invalidarla sin más también sacaría al
 * operador de la consola abierto en el mismo navegador. Aquí se invalida la sesión (nuevo id y
 * datos del restaurante borrados) y luego se devuelven solo los datos de la consola.
 */
class CierreSesion
{
    public static function restaurante(Request $request): void
    {
        Auth::guard('web')->logout();

        $sesion = $request->session();
        $consola = array_filter(
            $sesion->all(),
            fn ($clave) => $clave === 'plataforma' || str_starts_with((string) $clave, 'login_plataforma_'),
            ARRAY_FILTER_USE_KEY
        );

        $sesion->invalidate();
        $sesion->regenerateToken();

        foreach ($consola as $clave => $valor) {
            $sesion->put($clave, $valor);
        }
    }
}
