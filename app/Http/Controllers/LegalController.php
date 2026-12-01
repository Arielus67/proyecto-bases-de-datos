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
