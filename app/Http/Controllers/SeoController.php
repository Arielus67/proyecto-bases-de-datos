<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt y sitemap.xml para los buscadores (Google Search Console).
 *
 * Solo la instalación con la página comercial (PAGINA_COMERCIAL=true) se deja indexar, y solo
 * en sus páginas públicas. La instalación de un restaurante no aparece en buscadores.
 */
class SeoController extends Controller
{
    /** Zonas que no deben rastrearse: paneles, formularios y archivos del sistema. */
    private const PRIVADAS = [
        '/admin', '/caja', '/mesero', '/cocina', '/plataforma', '/login', '/contrasena', '/contratar',
        '/mi-plan', '/cuenta', '/sesion', '/bienvenida', '/api', '/storage', '/sin-conexion', '/up',
    ];

    public function robots(): Response
    {
        if (! config('restaurante.pagina_comercial')) {
            return $this->texto("User-agent: *\nDisallow: /\n");
        }

        $lineas = ['User-agent: *', 'Allow: /'];
        foreach (self::PRIVADAS as $ruta) {
            $lineas[] = 'Disallow: ' . $ruta;
        }
        $lineas[] = '';
        $lineas[] = 'Sitemap: ' . route('seo.sitemap');

        return $this->texto(implode("\n", $lineas) . "\n");
    }

    public function sitemap(): Response
    {
        abort_unless(config('restaurante.pagina_comercial'), 404);

        $paginas = [
            [route('inicio'), $this->modificada('resources/views/inicio/pagina.blade.php', 'config/planes.php'), '1.0'],
            [route('legal.contratacion'), $this->modificada('resources/views/legal/contratacion.blade.php'), '0.3'],
            [route('legal.terminos'), $this->modificada('resources/views/legal/terminos.blade.php'), '0.3'],
            [route('legal.privacidad'), $this->modificada('resources/views/legal/privacidad.blade.php'), '0.3'],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($paginas as [$url, $fecha, $prioridad]) {
            $xml .= '  <url><loc>' . e($url) . '</loc>' . ($fecha ? '<lastmod>' . $fecha . '</lastmod>' : '')
                . '<priority>' . $prioridad . '</priority></url>' . "\n";
        }
        $xml .= '</urlset>' . "\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** Fecha (AAAA-MM-DD) del archivo más reciente que define la página. */
    private function modificada(string ...$archivos): ?string
    {
        $fechas = array_filter(array_map(fn ($a) => @filemtime(base_path($a)) ?: null, $archivos));

        return $fechas ? date('Y-m-d', max($fechas)) : null;
    }

    private function texto(string $contenido): Response
    {
        return response($contenido, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
