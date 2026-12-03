<?php

namespace Tests\Feature;

use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Revisión de seguridad antes del lanzamiento: registro de actividad sospechosa, CORS y cabeceras. */
class SeguridadLanzamientoTest extends TestCase
{
    use EsquemaSqlite;

    private string $bitacora;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $this->crearEmpleado('Mesero', 'mesero@prueba.test');

        $this->bitacora = storage_path('logs/seguridad-prueba-' . getmypid() . '.log');
        @unlink($this->bitacora);
        config(['logging.channels.seguridad' => ['driver' => 'single', 'path' => $this->bitacora, 'level' => 'info']]);
    }

    protected function tearDown(): void
    {
        @unlink($this->bitacora);
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    private function bitacora(): string
    {
        return is_file($this->bitacora) ? (string) file_get_contents($this->bitacora) : '';
    }

    public function test_un_inicio_de_sesion_fallido_queda_registrado_sin_la_contrasena(): void
    {
        $this->post(route('login.store'), ['correo' => 'admin@prueba.test', 'contrasena' => 'ContrasenaEquivocada9'])
            ->assertSessionHasErrors('correo');

        $texto = $this->bitacora();
        $this->assertStringContainsString('login_fallido', $texto);
        $this->assertStringContainsString('admin@prueba.test', $texto);
        $this->assertStringNotContainsString('ContrasenaEquivocada9', $texto);
    }

    public function test_el_bloqueo_por_intentos_queda_registrado(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('login.store'), ['correo' => 'admin@prueba.test', 'contrasena' => 'mal' . $i]);
        }

        $this->assertStringContainsString('login_bloqueado_por_intentos', $this->bitacora());
    }

    public function test_entrar_a_un_modulo_sin_permiso_queda_registrado(): void
    {
        $this->post(route('login.store'), ['correo' => 'mesero@prueba.test', 'contrasena' => 'secreto123']);

        $this->get(route('admin.empleados.index'))->assertForbidden();

        $this->assertStringContainsString('acceso_denegado', $this->bitacora());
    }

    public function test_un_enlace_firmado_alterado_queda_registrado(): void
    {
        $this->get('/contrasena/restablecer/1/abc?expires=9999999999&signature=falsa')->assertForbidden();

        $this->assertStringContainsString('enlace_firmado_invalido', $this->bitacora());
    }

    public function test_un_formulario_sin_token_csrf_valido_queda_registrado(): void
    {
        // En las pruebas Laravel no verifica el token: se simula el rechazo del middleware
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_prueba-csrf', fn () => throw new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.'));

        $this->post('/_prueba-csrf')->assertStatus(419);

        $this->assertStringContainsString('csrf_invalido', $this->bitacora());
    }

    public function test_las_rutas_api_no_permiten_lecturas_desde_otro_sitio(): void
    {
        $this->post(route('login.store'), ['correo' => 'admin@prueba.test', 'contrasena' => 'secreto123']);

        $respuesta = $this->withHeaders(['Origin' => 'https://sitio-malicioso.example'])->get(route('api.ubicaciones.paises'));

        $respuesta->assertHeaderMissing('Access-Control-Allow-Origin');
        $respuesta->assertHeaderMissing('Access-Control-Allow-Credentials');

        $this->call('OPTIONS', route('api.ubicaciones.paises'), server: [
            'HTTP_ORIGIN' => 'https://sitio-malicioso.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_las_respuestas_llevan_las_cabeceras_de_seguridad(): void
    {
        $respuesta = $this->get(route('login'));

        $respuesta->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('X-Powered-By');
        $this->assertStringContainsString("script-src 'self'", $respuesta->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('unsafe-inline', $respuesta->headers->get('Content-Security-Policy'));
    }

    public function test_la_cookie_de_sesion_es_httponly_y_samesite(): void
    {
        $cookie = collect($this->get(route('login'))->headers->getCookies())
            ->first(fn ($c) => $c->getName() === config('session.cookie'));

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
    }

    public function test_el_servidor_de_produccion_no_sirve_respaldos_ni_configuracion(): void
    {
        $conf = (string) file_get_contents(base_path('deploy/windows/apache-restaurante.conf'));

        $this->assertMatchesRegularExpression('/<FilesMatch "\\\\\.\(sql\|zip[^"]*env[^"]*p12/', $conf);
    }
}
