<?php

namespace Tests\Feature;

use App\Support\Seo;
use Tests\TestCase;

/**
 * Buscadores en la página comercial: robots.txt, sitemap.xml, URL canónicas, metadatos,
 * datos estructurados y que nada privado quede indexable.
 */
class SeoTest extends TestCase
{
    private const DOMINIO = 'https://arqentasystem.tech';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'restaurante.pagina_comercial' => true,
            'seo.url' => self::DOMINIO,
            'seo.ga4' => null,
        ]);
    }

    /** URL del sitemap: [loc, ...] */
    private function urlsDelSitemap(): array
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $sitemap = simplexml_load_string($xml);
        $this->assertNotFalse($sitemap, 'El sitemap no es XML válido.');

        $urls = [];
        foreach ($sitemap->url as $url) {
            $urls[] = (string) $url->loc;
        }

        return $urls;
    }

    private function ruta(string $url): string
    {
        return parse_url($url, PHP_URL_PATH) ?: '/';
    }

    /** @return array<string, mixed> el @graph de JSON-LD de la página, indexado por @type */
    private function datosEstructurados(string $html): array
    {
        $this->assertSame(1, preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m), 'Debe haber un solo bloque JSON-LD.');
        $datos = json_decode($m[1][0], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('https://schema.org', $datos['@context']);

        return collect($datos['@graph'])->keyBy('@type')->all();
    }

    public function test_la_pagina_comercial_se_deja_indexar_pero_no_los_paneles(): void
    {
        $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        $this->assertStringContainsString("User-agent: *\nAllow: /\n", $robots);
        foreach (['/admin', '/caja', '/mesero', '/cocina', '/plataforma', '/login', '/contratar', '/api'] as $ruta) {
            $this->assertStringContainsString("Disallow: {$ruta}\n", $robots);
        }
        // CSS, JavaScript e imágenes se pueden rastrear (Google los necesita para ver la página)
        foreach (['/css', '/js', '/img', '/vendor'] as $ruta) {
            $this->assertStringNotContainsString("Disallow: {$ruta}", $robots);
        }
        $this->assertStringContainsString('Sitemap: ' . self::DOMINIO . '/sitemap.xml', $robots);
    }

    public function test_la_instalacion_de_un_restaurante_no_aparece_en_buscadores(): void
    {
        config(['restaurante.pagina_comercial' => false]);

        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->assertOk()->getContent());
        $this->get('/sitemap.xml')->assertNotFound();
        $this->get('/')->assertRedirect(route('login'));

        foreach (['/sistema-punto-de-venta', '/blog', '/blog/como-elegir-software-para-restaurante', '/demostracion', '/aviso-de-privacidad'] as $ruta) {
            $this->get($ruta)->assertNotFound();
        }
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_el_sitemap_lista_solo_las_paginas_publicas_con_el_dominio_canonico(): void
    {
        $urls = $this->urlsDelSitemap();

        $esperadas = [
            self::DOMINIO . '/',
            ...array_values(array_map(fn ($p) => self::DOMINIO . '/' . $p['ruta'], config('soluciones.paginas'))),
            self::DOMINIO . '/blog',
            ...array_map(fn ($slug) => self::DOMINIO . '/blog/' . $slug, array_keys(config('blog.articulos'))),
            self::DOMINIO . '/demostracion',
            self::DOMINIO . '/condiciones-de-contratacion',
            self::DOMINIO . '/aviso-de-privacidad',
        ];
        $this->assertSame($esperadas, $urls);
        $this->assertSame($urls, array_unique($urls));

        foreach ($urls as $url) {
            $this->assertStringStartsWith(self::DOMINIO . '/', $url);
            $this->assertStringNotContainsString('?', $url);
            foreach (['/admin', '/login', '/privacidad', '/terminos', '/contratar', '/mi-plan', '/plataforma'] as $privada) {
                $this->assertStringNotContainsString(self::DOMINIO . $privada . '/', $url . '/', "El sitemap no debe incluir {$privada}");
            }
        }
    }

    public function test_cada_pagina_del_sitemap_es_indexable_y_tiene_metadatos_propios(): void
    {
        $titulos = [];
        $descripciones = [];

        foreach ($this->urlsDelSitemap() as $url) {
            $respuesta = $this->get($this->ruta($url))->assertOk();
            $html = $respuesta->getContent();

            $this->assertFalse($respuesta->headers->has('X-Robots-Tag'), "{$url} no debe llevar X-Robots-Tag.");
            $this->assertStringContainsString('<link rel="canonical" href="' . $url . '">', $html, "Canónica de {$url}");
            $this->assertStringContainsString('<meta property="og:url" content="' . $url . '">', $html);
            $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large">', $html);
            $this->assertStringContainsString('<html lang="es-CR">', $html);
            $this->assertSame(1, substr_count($html, '<h1'), "{$url} debe tener un solo H1.");

            preg_match('#<title>(.*?)</title>#s', $html, $titulo);
            preg_match('#<meta name="description" content="(.*?)">#s', $html, $descripcion);
            $this->assertNotEmpty($titulo[1] ?? null);
            $this->assertNotEmpty($descripcion[1] ?? null);
            $this->assertLessThanOrEqual(70, mb_strlen(html_entity_decode($titulo[1])), "Título largo en {$url}: {$titulo[1]}");
            $this->assertLessThanOrEqual(170, mb_strlen(html_entity_decode($descripcion[1])), "Descripción larga en {$url}");
            $titulos[] = $titulo[1];
            $descripciones[] = $descripcion[1];

            $grafo = $this->datosEstructurados($html);
            $this->assertArrayHasKey('Organization', $grafo);
            $this->assertArrayHasKey('WebSite', $grafo);
            // Sin valoraciones ni reseñas inventadas
            $this->assertStringNotContainsString('aggregateRating', $html);
            $this->assertStringNotContainsString('"review"', $html);

            // Toda imagen tiene alt (vacío solo si es decorativa) y dimensiones contra saltos de diseño
            preg_match_all('#<img\b[^>]*>#', $html, $imagenes);
            foreach ($imagenes[0] as $img) {
                $this->assertMatchesRegularExpression('/\salt="/', $img, "Imagen sin alt en {$url}: {$img}");
                $this->assertMatchesRegularExpression('/\swidth="\d+"/', $img, "Imagen sin ancho en {$url}: {$img}");
            }
        }

        $this->assertSame($titulos, array_unique($titulos), 'Los títulos deben ser únicos.');
        $this->assertSame($descripciones, array_unique($descripciones), 'Las descripciones deben ser únicas.');
    }

    public function test_las_capturas_se_sirven_en_webp_con_jpg_de_respaldo(): void
    {
        foreach (['/', '/sistema-punto-de-venta', '/blog', '/blog/como-controlar-inventario-restaurante'] as $ruta) {
            $html = $this->get($ruta)->assertOk()->getContent();

            preg_match_all('#<source srcset="[^"]*/img/sistema/(\w+)\.webp" type="image/webp">\s*<img src="[^"]*/img/sistema/(\w+)\.jpg"#', $html, $m);
            $this->assertNotEmpty($m[0], "{$ruta} debe servir las capturas en WebP.");
            $this->assertSame($m[1], $m[2], 'Cada WebP debe tener su JPG de respaldo con la misma captura.');
            foreach ($m[1] as $imagen) {
                $this->assertFileExists(public_path("img/sistema/{$imagen}.webp"));
            }
        }
    }

    public function test_la_canonica_no_cambia_con_el_dominio_de_la_peticion(): void
    {
        foreach (['http://www.arqentasystem.tech/', 'http://127.0.0.1/', 'https://algun-tunel.trycloudflare.com/'] as $origen) {
            $this->get($origen . 'sistema-punto-de-venta?utm_source=prueba')->assertOk()
                ->assertSee('<link rel="canonical" href="' . self::DOMINIO . '/sistema-punto-de-venta">', false);
        }

        $this->get('http://www.arqentasystem.tech/')->assertOk()
            ->assertSee('<link rel="canonical" href="' . self::DOMINIO . '/">', false);
    }

    public function test_la_pagina_inicial_tiene_open_graph_y_el_software_con_sus_planes(): void
    {
        $html = $this->get('/')->assertOk()
            ->assertSee('<meta property="og:image" content="' . self::DOMINIO . '/img/sistema/social.jpg">', false)
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta property="og:image:height" content="630">', false)
            ->assertSee('<meta property="og:locale" content="es_CR">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->getContent();

        $grafo = $this->datosEstructurados($html);
        $software = $grafo['SoftwareApplication'];
        $this->assertCount(count(config('planes.lista')), $software['offers']);
        $this->assertSame('CRC', $software['offers'][0]['priceCurrency']);
        $this->assertSame((string) config('planes.lista.esencial.mensual'), $software['offers'][0]['price']);
        // Sin FAQPage: Google ya no muestra ese resultado para sitios comerciales
        $this->assertArrayNotHasKey('FAQPage', $grafo);
    }

    public function test_la_pagina_inicial_dice_la_palabra_clave_sin_perder_el_eslogan(): void
    {
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['<h1', 'Software para restaurantes en Costa Rica', 'Deje la libreta. El pedido llega solo a la cocina.', '</h1>'], false)
            ->assertSee('<title>Software para restaurantes en Costa Rica | Arqenta System</title>', false)
            ->assertSee(route('demostracion'), false);
    }

    public function test_los_articulos_tienen_datos_de_articulo_y_migas(): void
    {
        foreach (config('blog.articulos') as $slug => $articulo) {
            $html = $this->get('/blog/' . $slug)->assertOk()
                ->assertSee('<meta property="og:type" content="article">', false)
                ->assertSee('<meta property="article:published_time" content="' . $articulo['publicado'] . '">', false)
                ->getContent();

            $grafo = $this->datosEstructurados($html);
            $this->assertSame($articulo['titulo'], $grafo['BlogPosting']['headline']);
            $this->assertSame(self::DOMINIO . '/blog/' . $slug, $grafo['BlogPosting']['mainEntityOfPage']);
            $this->assertSame(['Inicio', 'Blog', $articulo['titulo']], array_column($grafo['BreadcrumbList']['itemListElement'], 'name'));
            // Cada artículo enlaza al menos a una página de soluciones y lleva el llamado a demostración
            $this->assertMatchesRegularExpression('#href="[^"]*/(' . implode('|', array_column(config('soluciones.paginas'), 'ruta')) . ')"#', $html);
            $this->assertStringContainsString('href="' . route('demostracion') . '"', $html);
        }

        $this->get('/blog/no-existe')->assertNotFound();
    }

    public function test_las_soluciones_tienen_migas_y_enlazan_entre_si(): void
    {
        foreach (config('soluciones.paginas') as $clave => $pagina) {
            $html = $this->get('/' . $pagina['ruta'])->assertOk()
                ->assertSee('<h1 id="titulo-pagina">' . e($pagina['h1']) . '</h1>', false)
                ->getContent();

            $grafo = $this->datosEstructurados($html);
            $this->assertSame(['Inicio', $pagina['menu']], array_column($grafo['BreadcrumbList']['itemListElement'], 'name'));
            foreach ($pagina['relacionadas'] as $relacionada) {
                $this->assertStringContainsString('href="' . route('soluciones.' . $relacionada) . '"', $html);
            }
            $this->assertStringContainsString('href="' . route('demostracion') . '"', $html);
        }
    }

    public function test_la_factura_electronica_se_anuncia_en_certificacion(): void
    {
        $this->get('/facturacion-electronica-restaurantes')->assertOk()->assertSee('En certificación.');
        $this->get('/')->assertOk()
            ->assertSee('Factura electrónica de Hacienda: en certificación')
            ->assertDontSee('Factura electrónica de Hacienda en todos los planes');
    }

    public function test_lo_privado_lleva_noindex(): void
    {
        foreach (['/login', '/privacidad', '/terminos', '/contrasena/olvido', '/sin-conexion'] as $ruta) {
            $this->get($ruta)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->get('/admin')->assertRedirect()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_sin_google_analytics_no_hay_aviso_ni_dominios_de_google(): void
    {
        $respuesta = $this->get('/')->assertOk()
            ->assertDontSee('analitica-ga4', false)
            ->assertDontSee('data-consentimiento', false);

        $this->assertStringNotContainsString('googletagmanager', $respuesta->headers->get('Content-Security-Policy'));
    }

    public function test_con_google_analytics_se_pide_permiso_y_solo_en_paginas_publicas(): void
    {
        config(['seo.ga4' => 'G-ABC123XYZ']);

        $respuesta = $this->get('/sistema-punto-de-venta')->assertOk()
            ->assertSee('<meta name="analitica-ga4" content="G-ABC123XYZ">', false)
            ->assertSee('data-consentimiento', false)
            ->assertSee('data-preferencias-cookies', false)
            // gtag.js no viene en la página: lo carga analitica.js después de que la persona acepta
            ->assertDontSee('googletagmanager.com/gtag/js', false);
        $this->assertStringContainsString('https://www.googletagmanager.com', $respuesta->headers->get('Content-Security-Policy'));

        $login = $this->get('/login');
        $this->assertStringNotContainsString('googletagmanager', $login->headers->get('Content-Security-Policy'));
    }

    public function test_acepta_un_contenedor_de_tag_manager(): void
    {
        config(['seo.ga4' => 'GTM-5ST2K2SH']);

        $respuesta = $this->get('/')->assertOk()
            ->assertSee('<meta name="analitica-ga4" content="GTM-5ST2K2SH">', false);
        $this->assertStringContainsString('https://www.googletagmanager.com', $respuesta->headers->get('Content-Security-Policy'));
    }

    public function test_un_id_de_analytics_mal_escrito_se_ignora(): void
    {
        config(['seo.ga4' => 'UA-1234-1']);

        $this->assertNull(Seo::ga4());
        $this->get('/')->assertOk()->assertDontSee('analitica-ga4', false);
    }

    public function test_la_verificacion_de_search_console_va_solo_en_la_pagina_inicial(): void
    {
        config(['seo.verificacion' => 'codigo-de-prueba']);

        $this->get('/')->assertSee('<meta name="google-site-verification" content="codigo-de-prueba">', false);
        $this->get('/blog')->assertDontSee('google-site-verification', false);
    }
}
