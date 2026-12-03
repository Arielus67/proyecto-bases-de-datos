<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

class RespaldosTest extends TestCase
{
    use EsquemaSqlite;

    private int $idAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        $this->idAdmin = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $this->iniciarSesionComo($this->idAdmin);
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    private function crearRespaldo(string $archivo, bool $verificado = true): int
    {
        return DB::connection('mysql')->table('RESPALDO_BD')->insertGetId([
            'nombre_archivo' => $archivo,
            'ruta_completa' => 'C:\\RespaldosRestaurante\\' . $archivo,
            'fecha_hora' => now()->toDateTimeString(),
            'id_empleado' => $this->idAdmin,
            'verificado' => $verificado ? 1 : 0,
            'resultado' => 'Prueba',
        ], 'id_respaldo');
    }

    public function test_la_lista_muestra_el_boton_de_restaurar(): void
    {
        $verificado = $this->crearRespaldo('RestauranteDB_bueno.bak');
        $this->crearRespaldo('RestauranteDB_danado.bak', false);

        $html = $this->get(route('admin.respaldos.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Restaurar base de datos', $html);
        $this->assertStringContainsString(route('admin.respaldos.restaurar', ['respaldo' => $verificado]), $html);
        $this->assertSame(1, substr_count($html, 'title="Restaurar este respaldo"'));
    }

    public function test_la_lista_indica_la_carpeta_del_env(): void
    {
        config(['restaurante.respaldos.ruta' => 'C:\\RespaldosRestaurante\\']);

        $this->get(route('admin.respaldos.index'))
            ->assertOk()
            ->assertSee('C:\\RespaldosRestaurante\\')
            ->assertSee('Tomada de DB_BACKUP_PATH');
    }

    public function test_sin_carpeta_configurada_no_intenta_respaldar(): void
    {
        config(['restaurante.respaldos.ruta' => null]);

        $this->from(route('admin.respaldos.index'))
            ->post(route('admin.respaldos.store'))
            ->assertRedirect(route('admin.respaldos.index'))
            ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'DB_BACKUP_PATH'));
    }

    public function test_sin_respaldos_verificados_no_se_puede_restaurar(): void
    {
        $this->crearRespaldo('RestauranteDB_danado.bak', false);

        $this->get(route('admin.respaldos.restaurar'))
            ->assertRedirect(route('admin.respaldos.index'))
            ->assertSessionHas('error');
    }

    public function test_la_pantalla_de_restauracion_preselecciona_el_respaldo(): void
    {
        $this->crearRespaldo('RestauranteDB_viejo.bak');
        $elegido = $this->crearRespaldo('RestauranteDB_elegido.bak');

        $this->get(route('admin.respaldos.restaurar', ['respaldo' => $elegido]))
            ->assertOk()
            ->assertSee('RestauranteDB_elegido.bak')
            ->assertSee('value="' . $elegido . '" selected', false)
            ->assertSee('reemplaza todos los datos actuales');
    }

    public function test_restaurar_pide_la_contrasena_correcta(): void
    {
        $id = $this->crearRespaldo('RestauranteDB_bueno.bak');

        $this->from(route('admin.respaldos.restaurar'))
            ->post(route('admin.respaldos.restaurar.ejecutar'), ['id_respaldo' => $id, 'contrasena' => 'otra', 'confirmo' => '1'])
            ->assertSessionHasErrors('contrasena');
    }

    public function test_restaurar_pide_confirmar_la_casilla(): void
    {
        $id = $this->crearRespaldo('RestauranteDB_bueno.bak');

        $this->from(route('admin.respaldos.restaurar'))
            ->post(route('admin.respaldos.restaurar.ejecutar'), ['id_respaldo' => $id, 'contrasena' => 'secreto123'])
            ->assertSessionHasErrors('confirmo');
    }

    public function test_no_se_restaura_un_respaldo_sin_verificar(): void
    {
        $id = $this->crearRespaldo('RestauranteDB_danado.bak', false);

        $this->from(route('admin.respaldos.restaurar'))
            ->post(route('admin.respaldos.restaurar.ejecutar'), ['id_respaldo' => $id, 'contrasena' => 'secreto123', 'confirmo' => '1'])
            ->assertSessionHas('error', 'Ese respaldo no existe o no está verificado.');
    }

    public function test_fuera_de_mysql_no_toca_la_base(): void
    {
        $id = $this->crearRespaldo('RestauranteDB_bueno.bak');

        $this->from(route('admin.respaldos.restaurar'))
            ->post(route('admin.respaldos.restaurar.ejecutar'), ['id_respaldo' => $id, 'contrasena' => 'secreto123', 'confirmo' => '1'])
            ->assertSessionHas('error', 'La restauración solo está disponible con MySQL.');

        $this->assertSame(1, DB::connection('mysql')->table('RESPALDO_BD')->count());
    }

    public function test_un_mesero_no_puede_restaurar(): void
    {
        $id = $this->crearRespaldo('RestauranteDB_bueno.bak');
        $this->iniciarSesionComo($this->crearEmpleado('Mesero', 'mesero@prueba.test'));

        $this->get(route('admin.respaldos.restaurar'))->assertForbidden();
        $this->post(route('admin.respaldos.restaurar.ejecutar'), ['id_respaldo' => $id, 'contrasena' => 'secreto123', 'confirmo' => '1'])->assertForbidden();
    }

    public function test_verificar_detecta_un_archivo_que_no_existe(): void
    {
        $id = $this->crearRespaldo('RestauranteDB_inexistente.sql');

        $this->from(route('admin.respaldos.index'))
            ->post(route('admin.respaldos.verificar', $id))
            ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'no existe'));

        $this->assertSame(0, (int) DB::connection('mysql')->table('RESPALDO_BD')->where('id_respaldo', $id)->value('verificado'));
    }

    public function test_verificar_acepta_un_dump_completo_y_rechaza_uno_alterado(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'dump_') . '.sql';
        file_put_contents($ruta, "-- MySQL dump\nCREATE TABLE X (id INT);\n-- Dump completed on 2026-01-01 10:00:00\n");
        $hash = hash_file('sha256', $ruta);

        $this->assertNull(\App\Support\RespaldoMysql::verificar($ruta, $hash));

        file_put_contents($ruta, "-- MySQL dump\nDROP TABLE X;\n-- Dump completed on 2026-01-01 10:00:00\n");
        $this->assertStringContainsString('SHA-256', (string) \App\Support\RespaldoMysql::verificar($ruta, $hash));

        file_put_contents($ruta, "-- MySQL dump\nCREATE TABLE X (id INT);\n");
        $this->assertStringContainsString('incompleto', (string) \App\Support\RespaldoMysql::verificar($ruta));

        @unlink($ruta);
    }

    public function test_la_configuracion_documenta_la_carpeta_y_las_herramientas_de_mysql(): void
    {
        $ejemplo = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('DB_BACKUP_PATH=', $ejemplo);
        $this->assertStringContainsString('MYSQL_BIN_PATH=', $ejemplo);
        $this->assertStringContainsString('DB_CONNECTION=mysql', $ejemplo);
    }

    public function test_la_base_central_se_respalda_cada_noche(): void
    {
        $eventos = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'plataforma:respaldar-central'));

        $this->assertCount(1, $eventos);
        $this->assertSame('50 2 * * *', $eventos->first()->expression);
    }

    public function test_sin_multiempresa_no_hay_base_central_que_respaldar(): void
    {
        config(['restaurante.multiempresa.activa' => false]);

        $this->artisan('plataforma:respaldar-central')
            ->expectsOutputToContain('no hay base central')
            ->assertSuccessful();
    }
}
