<?php

namespace App\Http\Controllers;

use App\Support\Seo;
use Illuminate\Http\Response;

/**
 * robots.txt y sitemap.xml para los buscadores (Google Search Console).
 *
 * Solo la instalación con la página comercial (PAGINA_COMERCIAL=true) se deja indexar, y solo
 * en sus páginas públicas. La instalación de un restaurante no aparece en buscadores.
 * Las URL salen de config('seo.url') (dominio canónico), no del dominio de la petición.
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
        if (! Seo::comercial()) {
            return $this->texto("User-agent: *
Disallow: /
");
        }

        $lineas = ['User-agent: *', 'Allow: /'];
        foreach (self::PRIVADAS as $ruta) {
            $lineas[] = 'Disallow: ' . $ruta;
        }
        $lineas[] = '';
        $lineas[] = 'Sitemap: ' . Seo::ruta('seo.sitemap');

        return $this->texto(implode("
", $lineas) . "
");
    }

    /**
     * Solo páginas públicas, indexables y canónicas (las que llevan el middleware «publica»).
     * Las plantillas legales de cada restaurante (/privacidad, /terminos) no entran: no son
     * contenido de la página comercial y llevan noindex.
     */
    public function sitemap(): Response
    {
        abort_unless(Seo::comercial(), 404);

        $vista = fn (string $nombre) => 'resources/views/' . str_replace('.', '/', $nombre) . '.blade.php';

        $paginas = [[Seo::ruta('inicio'), $this->modificada($vista('inicio.pagina'), 'config/planes.php', 'config/soluciones.php'), '1.0']];

        foreach (config('soluciones.paginas') as $clave => $solucion) {
            $paginas[] = [Seo::ruta('soluciones.' . $clave), $this->modificada($vista('soluciones.' . $clave), $vista('comercial.solucion'), 'config/soluciones.php'), '0.8'];
        }

        $articulos = config('blog.articulos');
        $paginas[] = [Seo::ruta('blog.indice'), $articulos ? max(array_column($articulos, 'actualizado')) : null, '0.6'];
        foreach ($articulos as $slug => $articulo) {
            $paginas[] = [Seo::ruta('blog.articulo', $slug), $articulo['actualizado'], '0.6'];
        }

        $paginas[] = [Seo::ruta('demostracion'), $this->modificada($vista('demostracion.formulario')), '0.5'];
        $paginas[] = [Seo::ruta('legal.contratacion'), $this->modificada($vista('legal.contratacion')), '0.3'];
        $paginas[] = [Seo::ruta('legal.sitio'), $this->modificada($vista('legal.sitio')), '0.2'];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "
"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "
";
        foreach ($paginas as [$url, $fecha, $prioridad]) {
            $xml .= '  <url><loc>' . e($url) . '</loc>' . ($fecha ? '<lastmod>' . $fecha . '</lastmod>' : '')
                . '<priority>' . $prioridad . '</priority></url>' . "
";
        }
        $xml .= '</urlset>' . "
";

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
