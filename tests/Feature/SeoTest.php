<?php

namespace Tests\Feature;

use Tests\TestCase;

/** robots.txt, sitemap.xml y etiquetas para buscadores de la página comercial. */
class SeoTest extends TestCase
{
    public function test_la_pagina_comercial_se_deja_indexar_pero_no_los_paneles(): void
    {
        config(['restaurante.pagina_comercial' => true]);

        $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        $this->assertStringContainsString('Allow: /', $robots);
        foreach (['/admin', '/caja', '/mesero', '/cocina', '/plataforma', '/login', '/contratar'] as $ruta) {
            $this->assertStringContainsString("Disallow: {$ruta}\n", $robots);
        }
        $this->assertStringContainsString('Sitemap: ' . route('seo.sitemap'), $robots);
    }

    public function test_la_instalacion_de_un_restaurante_no_aparece_en_buscadores(): void
    {
        config(['restaurante.pagina_comercial' => false]);

        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->assertOk()->getContent());
        $this->get('/sitemap.xml')->assertNotFound();
    }

    public function test_el_sitemap_lista_las_paginas_publicas(): void
    {
        config(['restaurante.pagina_comercial' => true]);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $sitemap = simplexml_load_string($xml);

        $this->assertNotFalse($sitemap, 'El sitemap no es XML válido.');
        $urls = [];
        foreach ($sitemap->url as $url) {
            $urls[] = (string) $url->loc;
        }

        $this->assertSame([route('inicio'), route('legal.contratacion'), route('legal.terminos'), route('legal.privacidad')], $urls);
        $this->assertStringNotContainsString('/admin', $xml);
    }

    public function test_la_pagina_inicial_tiene_canonica_open_graph_y_datos_estructurados(): void
    {
        config(['restaurante.pagina_comercial' => true]);

        $html = $this->get('/')->assertOk()
            ->assertSee('<link rel="canonical" href="' . route('inicio') . '">', false)
            ->assertSee('<meta property="og:image" content="' . asset('img/sistema/salon.jpg') . '">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->getContent();

        $this->assertMatchesRegularExpression('#<script type="application/ld\+json">(.*?)</script>#s', $html);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $datos = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);

        $software = $datos['@graph'][0];
        $this->assertSame('SoftwareApplication', $software['@type']);
        $this->assertCount(count(config('planes.lista')), $software['offers']);
        $this->assertSame('USD', $software['offers'][0]['priceCurrency']);
    }
}
