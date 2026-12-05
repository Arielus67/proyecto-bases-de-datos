<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Support\DosPasos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Verificación en dos pasos (TOTP) al iniciar sesión y en «Seguridad de la cuenta». */
class DosPasosTest extends TestCase
{
    use EsquemaSqlite;

    protected function setUp(): void
    {
        parent::setUp();

        // La 2FA viene apagada por defecto; estas pruebas la encienden
        config(['restaurante.dos_pasos.activa' => true]);
        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        RateLimiter::clear('dos-pasos|1');
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    private function codigo(string $secreto, int $desfasePasos = 0): string
    {
        $motor = DosPasos::motor();

        return $motor->oathTotp($secreto, $motor->getTimestamp() + $desfasePasos);
    }

    /** @return array{0: int, 1: string, 2: list<string>} id, secreto y códigos de respaldo */
    private function empleadoConDosPasos(string $rol = 'Cajero', string $correo = 'cajero@prueba.test'): array
    {
        $id = $this->crearEmpleado($rol, $correo, 'ClaveSegura2026');
        $secreto = DosPasos::nuevoSecreto();
        $codigos = DosPasos::activar(Empleado::findOrFail($id), $secreto);

        return [$id, $secreto, $codigos];
    }

    private function iniciar(string $correo = 'cajero@prueba.test', string $clave = 'ClaveSegura2026')
    {
        return $this->post(route('login.store'), ['correo' => $correo, 'contrasena' => $clave]);
    }

    public function test_con_dos_pasos_la_contrasena_sola_no_abre_la_sesion(): void
    {
        [, $secreto] = $this->empleadoConDosPasos();

        $this->iniciar()->assertRedirect(route('dos-pasos.desafio'));
        $this->assertGuest();
        $this->get(route('dos-pasos.desafio'))->assertOk()->assertSee('Código de verificación');

        // Código incorrecto: sigue sin sesión
        $this->post(route('dos-pasos.verificar'), ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->assertGuest();

        $this->post(route('dos-pasos.verificar'), ['codigo' => $this->codigo($secreto)])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_un_codigo_no_se_puede_usar_dos_veces(): void
    {
        [$id, $secreto] = $this->empleadoConDosPasos();
        $codigo = $this->codigo($secreto);

        $this->assertSame('app', DosPasos::verificar($id, $codigo));
        $this->assertNull(DosPasos::verificar($id, $codigo), 'El mismo código fue aceptado dos veces');
        // Un código de un paso posterior sí sirve
        $this->assertSame('app', DosPasos::verificar($id, $this->codigo($secreto, 1)));
    }

    public function test_los_codigos_de_respaldo_sirven_una_sola_vez(): void
    {
        [$id, , $codigos] = $this->empleadoConDosPasos();

        $this->assertCount(8, $codigos);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $codigos[0]);

        // No se guardan en claro
        $guardado = DB::table(DosPasos::TABLA)->where('id_empleado', $id)->first();
        $this->assertStringNotContainsString($codigos[0], $guardado->codigos_respaldo);
        $this->assertStringNotContainsString(str_replace('-', '', $codigos[0]), $guardado->codigos_respaldo);

        $this->assertSame('respaldo', DosPasos::verificar($id, strtolower($codigos[0])));
        $this->assertNull(DosPasos::verificar($id, $codigos[0]));
        $this->assertSame(7, DosPasos::codigosRestantes($id));
    }

    public function test_el_secreto_se_guarda_cifrado(): void
    {
        [$id, $secreto] = $this->empleadoConDosPasos();

        $guardado = DB::table(DosPasos::TABLA)->where('id_empleado', $id)->value('secreto');
        $this->assertStringNotContainsString($secreto, $guardado);
    }

    public function test_demasiados_codigos_incorrectos_descartan_el_desafio(): void
    {
        $this->empleadoConDosPasos();
        $this->iniciar();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('dos-pasos.verificar'), ['codigo' => '111111']);
        }

        $this->post(route('dos-pasos.verificar'), ['codigo' => '111111'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('correo');
        $this->get(route('dos-pasos.desafio'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_el_desafio_vence(): void
    {
        [, $secreto] = $this->empleadoConDosPasos();
        $this->iniciar();

        $this->travel(6)->minutes();

        $this->post(route('dos-pasos.verificar'), ['codigo' => $this->codigo($secreto)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_sin_desafio_no_se_puede_entrar_por_la_pantalla_del_codigo(): void
    {
        $this->post(route('dos-pasos.verificar'), ['codigo' => '123456'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_activar_desde_seguridad_de_la_cuenta(): void
    {
        $id = $this->crearEmpleado('Mesero', 'mesero@prueba.test', 'ClaveSegura2026');
        $this->iniciarSesionComo($id);

        $this->get(route('cuenta.seguridad'))->assertOk()->assertSee('data:image/svg+xml;base64,', false);
        $secreto = session('dos_pasos.secreto_nuevo');
        $this->assertNotEmpty($secreto);

        $this->post(route('cuenta.seguridad.activar'), ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->assertFalse(DosPasos::activa($id));

        $this->post(route('cuenta.seguridad.activar'), ['codigo' => $this->codigo($secreto)])->assertRedirect(route('cuenta.seguridad'));
        $this->assertTrue(DosPasos::activa($id));

        // Los códigos de respaldo se muestran una sola vez
        $this->get(route('cuenta.seguridad'))->assertOk()->assertSee('Ya los guardé');
        $this->get(route('cuenta.seguridad'))->assertOk()->assertDontSee('Ya los guardé')->assertSee('activa');

        $this->assertDatabaseHas('BITACORA_EVENTO', ['evento' => 'DOS_PASOS_ACTIVADA', 'id_empleado' => $id], 'mysql');
    }

    public function test_desactivar_exige_contrasena_y_codigo(): void
    {
        [$id, $secreto] = $this->empleadoConDosPasos();
        $this->iniciarSesionComo($id);

        $this->delete(route('cuenta.seguridad.desactivar'), ['contrasena_actual' => 'equivocada', 'codigo' => $this->codigo($secreto)])
            ->assertSessionHasErrors('contrasena_actual');
        $this->assertTrue(DosPasos::activa($id));

        $this->delete(route('cuenta.seguridad.desactivar'), ['contrasena_actual' => 'ClaveSegura2026', 'codigo' => $this->codigo($secreto)])
            ->assertRedirect(route('cuenta.seguridad'));
        $this->assertFalse(DosPasos::activa($id));
    }

    public function test_es_obligatoria_para_administradores_cuando_la_politica_lo_indica(): void
    {
        config(['restaurante.dos_pasos.obligatoria' => 'administradores']);

        $admin = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $mesero = $this->crearEmpleado('Mesero', 'mesero@prueba.test');

        $this->iniciarSesionComo($admin)->get(route('admin.dashboard'))->assertRedirect(route('cuenta.seguridad'));
        $this->get(route('cuenta.seguridad'))->assertOk()->assertSee('debe usar');

        // Un rol sin permisos administrativos no está obligado
        $this->iniciarSesionComo($mesero)->get(route('mesero.index'))->assertOk();

        // Una vez activada, el administrador entra normalmente y no puede desactivarla
        // (otra cuenta: la sesión única impide reutilizar la misma dentro de la prueba)
        $otroAdmin = $this->crearEmpleado('Administrador', 'admin2@prueba.test');
        DosPasos::activar(Empleado::findOrFail($otroAdmin), DosPasos::nuevoSecreto());
        $this->iniciarSesionComo($otroAdmin)->get(route('admin.dashboard'))->assertOk();
        $this->delete(route('cuenta.seguridad.desactivar'), ['contrasena_actual' => 'secreto123', 'codigo' => '123456'])
            ->assertSessionHas('error');
        $this->assertTrue(DosPasos::activa($otroAdmin));
    }

    public function test_un_administrador_puede_restablecerla_a_otro_empleado(): void
    {
        [$id] = $this->empleadoConDosPasos();
        $admin = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $mesero = $this->crearEmpleado('Mesero', 'mesero@prueba.test');

        $this->iniciarSesionComo($mesero)->delete(route('admin.empleados.dos-pasos.restablecer', $id))->assertForbidden();
        $this->assertTrue(DosPasos::activa($id));

        $this->iniciarSesionComo($admin)->get(route('admin.empleados.index'))->assertOk()->assertSee('Restablecer verificación en dos pasos');
        $this->delete(route('admin.empleados.dos-pasos.restablecer', $id))->assertRedirect();
        $this->assertFalse(DosPasos::activa($id));
        $this->assertDatabaseHas('BITACORA_EVENTO', ['evento' => 'DOS_PASOS_RESTABLECIDA', 'id_empleado' => $admin], 'mysql');
    }

    public function test_sin_dos_pasos_el_inicio_de_sesion_no_cambia(): void
    {
        $this->crearEmpleado('Cajero', 'cajero@prueba.test', 'ClaveSegura2026');

        $this->iniciar()->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_apagada_entra_solo_con_la_contrasena_y_no_se_exige_a_nadie(): void
    {
        $this->empleadoConDosPasos();
        config(['restaurante.dos_pasos.activa' => false, 'restaurante.dos_pasos.obligatoria' => 'todos']);

        $this->iniciar()->assertRedirect();
        $this->assertAuthenticated();
        $this->assertFalse(DosPasos::obligatoria(Empleado::where('correo', 'cajero@prueba.test')->firstOrFail()));

        $this->get(route('cuenta.seguridad'))->assertOk()->assertSee('está desactivada');
        $this->post(route('cuenta.seguridad.activar'), ['codigo' => '123456'])->assertNotFound();
    }

    public function test_la_sesion_dura_treinta_dias_aunque_se_cierre_el_navegador(): void
    {
        $this->assertSame(60 * 24 * 30, (int) config('session.lifetime'));
        $this->assertFalse((bool) config('session.expire_on_close'));
    }
}
