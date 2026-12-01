<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Support\Empresa;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Sin diálogos nativos del navegador: confirmaciones, validación y páginas de error propias. */
class MensajesPropiosTest extends TestCase
{
    use EsquemaSqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        Empresa::olvidar();
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    public function test_ningun_script_ni_vista_usa_alert_confirm_ni_prompt_del_navegador(): void
    {
        $archivos = array_merge(File::allFiles(public_path('js')), File::allFiles(resource_path('views')));

        foreach ($archivos as $archivo) {
            $codigo = preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $archivo->getContents());
            $this->assertDoesNotMatchRegularExpression(
                '/(?<![\w.])(window\.)?(alert|confirm|prompt)\s*\(/',
                $codigo,
                "{$archivo->getRelativePathname()} usa un diálogo nativo del navegador; use Restaurante.confirmar o Restaurante.notificar"
            );
        }
    }

    public function test_app_js_reemplaza_los_dialogos_nativos_incluso_de_librerias_de_terceros(): void
    {
        $app = file_get_contents(public_path('js/sistema/app.js'));

        foreach (['alert', 'confirm', 'prompt'] as $dialogo) {
            $this->assertStringContainsString("window.{$dialogo} = function", $app, "app.js debe interceptar {$dialogo}");
        }
    }

    public function test_las_pantallas_con_formularios_cargan_la_validacion_propia(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('js/sistema/validacion.js', false);
        $this->get(route('contrasena.solicitar'))->assertOk()->assertSee('js/sistema/validacion.js', false);

        $id = $this->crearEmpleado('Administrador', 'admin-validacion@prueba.test');
        $this->actingAs(Empleado::find($id))->get(route('admin.clientes.create'))
            ->assertOk()->assertSee('js/sistema/validacion.js', false);
    }

    public function test_una_direccion_inexistente_muestra_la_pagina_404_propia(): void
    {
        $this->get('/no-existe-esta-pagina')
            ->assertNotFound()
            ->assertSee('Esta página no está en el menú')
            ->assertSee('Ir al inicio')
            ->assertDontSee('NotFoundHttpException');
    }

    public function test_el_403_traduce_los_mensajes_genericos_y_conserva_los_propios(): void
    {
        Route::get('/prueba-403-generico', fn () => abort(403));
        Route::get('/prueba-403-propio', fn () => abort(403, 'Solo el cajero del turno puede cerrarlo.'));
        Route::get('/prueba-403-firma', fn () => abort(403, 'Invalid signature.'));

        $this->get('/prueba-403-generico')->assertForbidden()->assertSee('No tiene permiso para entrar aquí')->assertDontSee('unauthorized');
        $this->get('/prueba-403-propio')->assertForbidden()->assertSee('Solo el cajero del turno puede cerrarlo.');
        $this->get('/prueba-403-firma')->assertForbidden()->assertSee('El enlace ya no es válido')->assertDontSee('Invalid signature');
    }

    public function test_cada_pagina_de_error_se_dibuja_sin_detalles_internos(): void
    {
        foreach ([401, 403, 404, 405, 413, 419, 429, 500, 503, 418, 502] as $codigo) {
            Route::get("/prueba-error-{$codigo}", fn () => throw new HttpException($codigo, 'SQLSTATE detalle interno', null, $codigo === 429 ? ['Retry-After' => 42] : []));

            $respuesta = $this->get("/prueba-error-{$codigo}");

            $respuesta->assertStatus($codigo)
                ->assertSee("Error {$codigo}")
                ->assertSee('css/paginas/error.css', false)
                ->assertDontSee('SQLSTATE');
        }

        $this->get('/prueba-error-429')->assertSee('data-cuenta-regresiva="42"', false);
        $this->get('/prueba-error-503')->assertSee('data-recargar="1"', false);
    }

    public function test_la_pagina_500_se_dibuja_aunque_la_base_de_datos_no_responda(): void
    {
        config([
            'database.connections.inaccesible' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'x'],
            'database.default' => 'inaccesible',
            'cache.default' => 'array',
        ]);
        Empresa::olvidar();

        $html = view('errors.500')->render();

        $this->assertStringContainsString('Algo se quemó en la cocina', $html);
    }
}
