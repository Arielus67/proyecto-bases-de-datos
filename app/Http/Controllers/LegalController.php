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
