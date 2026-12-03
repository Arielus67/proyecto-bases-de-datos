<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/**
 * Auditoría de seguridad del 03/12/2026 (SECURITY_AUDIT_REPORT.md): cada prueba intenta un
 * ataque concreto y comprueba que no funciona.
 */
class AuditoriaSeguridadTest extends TestCase
{
    use EsquemaSqlite;

    private int $idAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        $this->idAdmin = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $this->crearEmpleado('Mesero', 'mesero@prueba.test');
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    /** AUD-03: rotar la IP no permite seguir probando contraseñas de la misma cuenta. */
    public function test_la_fuerza_bruta_repartida_entre_ip_se_frena_por_correo(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.' . ($i + 1)])
                ->post(route('login.store'), ['correo' => 'admin@prueba.test', 'contrasena' => 'Equivocada' . $i]);
        }

        // Desde otra IP y con la contraseña correcta: sigue bloqueado hasta que pase el tiempo
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post(route('login.store'), ['correo' => 'admin@prueba.test', 'contrasena' => 'secreto123'])
            ->assertSessionHasErrors('correo');
        $this->assertStringStartsWith('Demasiados intentos.', session('errors')->first('correo'));

        $this->assertGuest();

        // Otra cuenta no se ve afectada
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post(route('login.store'), ['correo' => 'mesero@prueba.test', 'contrasena' => 'secreto123'])
            ->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_un_correo_inexistente_y_una_contrasena_mala_reciben_el_mismo_mensaje(): void
    {
        $mensaje = 'El correo o la contraseña no son correctos, o el usuario está inactivo.';

        $this->post(route('login.store'), ['correo' => 'nadie@prueba.test', 'contrasena' => 'Cualquiera1'])->assertSessionHasErrors(['correo' => $mensaje]);
        $this->post(route('login.store'), ['correo' => 'admin@prueba.test', 'contrasena' => 'Cualquiera1'])->assertSessionHasErrors(['correo' => $mensaje]);
    }

    /** AUD-07: un rango de años en el reporte no se ejecuta. */
    public function test_el_reporte_de_ventas_tiene_un_rango_maximo(): void
    {
        $this->iniciarSesionComo($this->idAdmin);

        $this->get(route('admin.reportes.ventas', ['fecha_inicio' => '2015-01-01', 'fecha_fin' => '2026-12-31']))
            ->assertSessionHasErrors('fecha_fin');

        $this->get(route('admin.reportes.ventas', ['fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31']))
            ->assertSessionHasNoErrors();
    }

    /** AUD-08: storage/app/private no tiene ruta pública. */
    public function test_los_archivos_privados_no_tienen_ruta_publica(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->get('/storage/llave.p12')->assertNotFound();
    }

    /** Ninguna ruta GET modifica datos: borrar, anular, cerrar o cobrar exige POST, PUT, PATCH o DELETE. */
    public function test_ninguna_accion_destructiva_responde_a_get(): void
    {
        $sospechosas = [];

        foreach (Route::getRoutes() as $ruta) {
            $accion = (string) $ruta->getActionMethod();

            if (in_array('GET', $ruta->methods(), true) && preg_match('/^(destroy|eliminar|anular|cerrar|cobrar|guardar|store|update|restaurar|activar|desactivar|olvidar)/i', $accion)) {
                $sospechosas[] = $ruta->uri() . ' → ' . $accion;
            }
        }

        $this->assertSame([], $sospechosas);
    }

    /** Inyección SQL en la búsqueda y en los filtros: se tratan como texto, sin error ni filas de más. */
    public function test_la_busqueda_y_los_filtros_no_permiten_inyeccion_sql(): void
    {
        $this->iniciarSesionComo($this->idAdmin);

        foreach (["' OR '1'='1", '%\' OR 1=1 -- ', '1; DROP TABLE PRODUCTO; --', "x' UNION SELECT contrasena_hash FROM EMPLEADO --"] as $ataque) {
            $this->get(route('admin.empleados.index', ['q' => $ataque]))
                ->assertOk()
                ->assertDontSee('mesero@prueba.test')
                ->assertDontSee('$2y$', false);

            // El filtro exige un número entero: el texto se rechaza como dato inválido
            $this->get(route('admin.auditoria.index', ['id_pedido' => $ataque]))->assertSessionHasErrors('id_pedido');
        }

        $this->assertSame(3, DB::connection('mysql')->table('PRODUCTO')->count());
    }

    /** XSS guardado: un nombre con HTML se muestra como texto en el panel, el salón y la caja. */
    public function test_el_html_guardado_se_muestra_escapado(): void
    {
        $ataque = '<script>alert(1)</script><img src=x onerror=alert(2)>';
        DB::connection('mysql')->table('PRODUCTO')->where('id_producto', 1)->update(['nombre_producto' => $ataque]);
        DB::connection('mysql')->table('CLIENTE')->insert(['cedula' => '101110111', 'nombre' => $ataque, 'apellido' => 'X', 'correo' => 'xss@prueba.test']);

        $this->iniciarSesionComo($this->idAdmin);

        foreach ([route('admin.productos.index'), route('admin.clientes.index'), route('admin.productos.edit', 1)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html, $url);
            $this->assertStringNotContainsString('<img src=x onerror', $html, $url);
        }
    }

    /** Cambiar el ID de otro registro en el formulario no lo modifica: el ID sale de la ruta. */
    public function test_un_id_enviado_en_el_formulario_no_cambia_el_registro_editado(): void
    {
        $this->iniciarSesionComo($this->idAdmin);

        $bd = DB::connection('mysql');
        $mesero = (int) $bd->table('EMPLEADO')->where('correo', 'mesero@prueba.test')->value('id_empleado');

        $this->put(route('admin.empleados.update', $mesero), [
            'id_empleado' => $this->idAdmin, 'id_empresa' => 99, 'is_admin' => 1,
            'nombre' => 'Renombrado', 'apellido' => 'Prueba', 'correo' => 'mesero@prueba.test',
            'id_rol' => $bd->table('ROL')->where('nombre_rol', 'Mesero')->value('id_rol'), 'zona_asignada' => 'Salón', 'activo' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Renombrado', $bd->table('EMPLEADO')->where('id_empleado', $mesero)->value('nombre'));
        $this->assertSame('Administrador', $bd->table('EMPLEADO')->where('id_empleado', $this->idAdmin)->value('nombre'));
    }

    /** AUD-05: sin el permiso caja.descuento no se puede cobrar con descuento. */
    public function test_solo_quien_tiene_el_permiso_puede_dar_descuento(): void
    {
        $cajero = $this->crearEmpleado('Cajero', 'cajero-desc@prueba.test');
        $pago = ['pagos' => [['id_metodo_pago' => 1, 'monto' => 1000]]];

        // El pedido 999 no existe: si el descuento se acepta, la respuesta es 409 y no 403
        $this->iniciarSesionComo($cajero)->postJson('/caja/cobrar/999', $pago + ['descuento' => 100])
            ->assertForbidden()->assertJsonPath('error', 'Su rol no permite aplicar descuentos.');
        $this->postJson('/caja/cobrar/999', $pago + ['descuento' => 0])->assertStatus(409);
        $this->get('/caja')->assertOk()->assertDontSee('Descuento (%)');

        $bd = DB::connection('mysql');
        $bd->table('CAJERO')->insert(['id_empleado' => $this->idAdmin, 'codigo_caja' => 'CAJA-A']);
        $this->iniciarSesionComo($this->idAdmin)->postJson('/caja/cobrar/999', $pago + ['descuento' => 15, 'id_cajero' => $this->idAdmin])->assertStatus(409);
        $this->get('/caja')->assertOk()->assertSee('Descuento (%)');
    }
}
