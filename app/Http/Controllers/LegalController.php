<?php

namespace App\Http\Controllers;

use App\Support\Empresa;

/**
 * Política de privacidad y términos de uso. Son plantillas que se completan con los datos de
 * Administración → Empresa; el restaurante debe revisarlas con asesoría legal antes de usarlas.
 */
class LegalController extends Controller
{
    public function privacidad()
    {
        return view('legal.privacidad', $this->datos());
    }

    public function terminos()
    {
        return view('legal.terminos', $this->datos());
    }

    /** Condiciones de venta de los planes (página comercial): las fija quien vende el sistema, no el restaurante. */
    public function contratacion()
    {
        $marca = config('restaurante.marca');

        return view('legal.contratacion', [
            'cliente' => ContratacionController::clienteDe(request()),
            'marca' => $marca['nombre'] ?: 'Arqenta System',
            'vendedor' => $marca['razon_social'] ?: ($marca['nombre'] ?: 'Arqenta System'),
            'cedula' => $marca['cedula'],
            'correo' => $marca['correo'],
            'whatsapp' => $marca['whatsapp'],
            'iva' => (float) config('planes.iva_porcentaje', 13),
            'moneda' => config('planes.moneda', 'USD'),
            'pagoEnLinea' => \App\Support\Onvo::disponible(),
        ]);
    }

    /**
     * Aviso de privacidad del sitio comercial de Arqenta System (formulario de demostración,
     * contacto, contratación y analítica). No es la política de privacidad de un restaurante:
     * esa es /privacidad, con los datos de cada empresa.
     */
    public function sitio(\Illuminate\Http\Request $request)
    {
        abort_unless(\App\Support\Seo::comercial(), 404);
        $marca = config('restaurante.marca');

        return view('legal.sitio', [
            'marca' => $marca['nombre'] ?: 'Arqenta System',
            'responsable' => $marca['razon_social'] ?: ($marca['nombre'] ?: 'Arqenta System'),
            'cedula' => $marca['cedula'],
            'correo' => $marca['correo'],
            'cliente' => ContratacionController::clienteDe($request),
        ]);
    }

    private function datos(): array
    {
        $e = Empresa::datos();

        return [
            'e' => $e,
            'responsable' => $e->razon_social ?: $e->nombre_comercial,
            'contacto' => $e->correo_privacidad ?: $e->correo,
        ];
    }
}
