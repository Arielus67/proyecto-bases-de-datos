<?php

namespace App\View\Composers;

use Illuminate\View\View;

class RecursosPlantilla
{
    public function compose(View $vista): void
    {
        $fabrica = $vista->getFactory();
        $bienvenida = session()->pull('bienvenida', false);

        $estilos = [
            'css/sistema/tokens.css',
            'css/sistema/animaciones.css',
            'css/sistema/componentes.css',
            'css/sistema/utilidades-plantilla.css',
            'css/sistema/plantilla.css',
            'css/sistema/menu-lateral.css',
            'css/sistema/superficies.css',
        ];

        if ($bienvenida) {
            $estilos[] = 'css/sistema/bienvenida.css';
        }

        // Las fuentes se sirven desde public/vendor/fuentes (sin depender de internet ni de terceros)
        $css = '';

        foreach ($estilos as $hoja) {
            $css .= '<link rel="stylesheet" href="' . e(asset($hoja)) . '?v=' . @filemtime(public_path($hoja)) . '">';
        }

        $fabrica->startPrepend('css', $css);

        $scripts = $bienvenida ? view('layouts.partials.bienvenida')->render() : '';
        $scripts .= '<div class="notificaciones" id="notificaciones" aria-live="polite"></div>';
        $scripts .= '<script src="' . e(asset('js/sistema/validacion.js')) . '?v=' . @filemtime(public_path('js/sistema/validacion.js')) . '"></script>';
        $scripts .= '<script src="' . e(asset('js/sistema/app.js')) . '?v=' . @filemtime(public_path('js/sistema/app.js')) . '"></script>';
        $scripts .= '<script src="' . e(asset('js/sistema/menu-movil.js')) . '?v=' . @filemtime(public_path('js/sistema/menu-movil.js')) . '"></script>';

        $fabrica->startPrepend('scripts', $scripts);
    }
}
