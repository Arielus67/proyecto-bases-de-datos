<?php

namespace Tests\Feature;

use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Aplicación instalable: manifiesto, íconos, service worker y pantalla «Sin conexión». */
class PwaTest extends TestCase
{
    use EsquemaSqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    public function test_el_manifiesto_cumple_lo_que_piden_los_navegadores_para_instalar(): void
    {
        $respuesta = $this->get('/manifest.webmanifest')->assertOk();
        $this->assertStringStartsWith('application/manifest+json', $respuesta->headers->get('Content-Type'));

        $manifiesto = $respuesta->json();
        $this->assertNotEmpty($manifiesto['name']);
        // Nombre completo del sistema, sin recortar (antes quedaba «Arqenta Syst»)
        $this->assertSame(config('restaurante.marca.nombre') ?: 'Arqenta System', $manifiesto['name']);
        $this->assertSame($manifiesto['name'], $manifiesto['short_name']);
        $this->assertSame('standalone', $manifiesto['display']);
        $this->assertSame('/login?origen=app', $manifiesto['start_url']);

        $tamanos = collect($manifiesto['icons'])->pluck('sizes')->all();
        $this->assertContains('192x192', $tamanos);
        $this->assertContains('512x512', $tamanos);
        $this->assertContains('maskable', collect($manifiesto['icons'])->pluck('purpose')->all());

        foreach ($manifiesto['icons'] as $icono) {
            $archivo = public_path(ltrim(parse_url($icono['src'], PHP_URL_PATH), '/'));
            $this->assertFileExists($archivo);
            [$ancho, $alto] = getimagesize($archivo);
            $this->assertSame($icono['sizes'], "{$ancho}x{$alto}");
        }
    }

    public function test_las_pantallas_del_sistema_enlazan_el_manifiesto_y_el_registro(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('js/pwa.js', false)
            ->assertSee('data-instalar-app hidden', false)
            ->assertSee('apple-touch-icon', false);

        $this->get('/no-existe-esta-pagina')->assertNotFound()->assertSee('rel="manifest"', false);
    }

    public function test_la_pantalla_sin_conexion_no_muestra_datos_ni_se_guarda_en_el_navegador(): void
    {
        $respuesta = $this->get('/sin-conexion')->assertOk()
            ->assertSee('No hay conexión a internet')
            ->assertSee('data-recargar-pagina', false)
            ->assertDontSee('Error 0');

        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
    }

    public function test_el_service_worker_no_guarda_pantallas_ni_formularios(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("peticion.method !== 'GET'", $sw);
        $this->assertStringContainsString("'/sin-conexion'", $sw);
        // Las navegaciones van a la red; solo si falla se usa la pantalla «Sin conexión»
        $this->assertMatchesRegularExpression('/mode === .navigate.[\s\S]*fetch\(peticion\)[\s\S]*SIN_CONEXION/', $sw);
    }
}
