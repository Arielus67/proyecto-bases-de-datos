<?php

namespace App\Http\Controllers;

use App\Support\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Aplicación instalable (PWA): el sistema se instala en celulares, tablets y computadoras
 * y abre en su propia ventana con el nombre completo del sistema (SISTEMA_MARCA).
 *
 * El service worker (public/sw.js) solo guarda archivos estáticos y esta pantalla «Sin conexión»;
 * nunca guarda pantallas con datos del restaurante, para no mostrar pedidos o cuentas desactualizados.
 */
class PwaController extends Controller
{
    public function manifiesto(): JsonResponse
    {
        // La aplicación instalada lleva el nombre completo del sistema (sin recortar); el restaurante
        // aparece en la descripción
        $sistema = self::nombreSistema();
        $restaurante = Empresa::nombre() ?: config('app.name');

        return response()->json([
            'id' => '/',
            'name' => $sistema,
            'short_name' => $sistema,
            'description' => 'Pedidos, cocina, caja e inventario' . ($restaurante && $restaurante !== $sistema ? ' de ' . $restaurante : '') . ' con ' . $sistema . '.',
            'lang' => 'es',
            'dir' => 'ltr',
            // Siempre abre en el ingreso: con sesión abierta, lleva directo al módulo del empleado
            'start_url' => '/login?origen=app',
            'scope' => '/',
            'display' => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation' => 'any',
            'background_color' => '#F7F2E8',
            'theme_color' => '#234C3B',
            'categories' => ['business', 'food', 'productivity'],
            'icons' => [
                ['src' => asset('img/pwa/icono-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('img/pwa/icono-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('img/pwa/icono-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Nombre completo del sistema (SISTEMA_MARCA), el que se ve al instalar la aplicación. */
    public static function nombreSistema(): string
    {
        return trim((string) config('restaurante.marca.nombre')) ?: 'Arqenta System';
    }

    /** Pantalla que el service worker muestra cuando no hay red. */
    public function sinConexion(): Response
    {
        return response()->view('errors.plantilla', [
            'codigo' => 0,
            'etiqueta' => 'Sin conexión',
            'tono' => 'aviso',
            'ilustracion' => 'olla',
            'titulo' => 'No hay conexión a internet',
            'mensaje' => 'Lo que ya se guardó sigue a salvo en el servidor. Si estaba enviando un pedido o un cobro, revíselo cuando vuelva la conexión: la pantalla se recarga sola.',
            'sugerencias' => ['Revise el wifi o los datos móviles de este dispositivo.', 'Si el resto del equipo tampoco tiene conexión, revise el módem del restaurante.'],
            'principal' => 'recargar',
        ])->header('Cache-Control', 'no-store');
    }
}
