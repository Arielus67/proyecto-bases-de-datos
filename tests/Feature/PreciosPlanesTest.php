<?php

namespace Tests\Feature;

use App\Support\Cotizacion;
use App\Support\PreciosPlanes;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Precios de los planes cambiados desde la consola de la plataforma (PRECIO_PLAN). */
class PreciosPlanesTest extends TestCase
{
    use EsquemaSqlite;

    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        DB::connection('mysql')->statement('CREATE TABLE PRECIO_PLAN (plan TEXT PRIMARY KEY, mensual NUMERIC NOT NULL, anual NUMERIC NOT NULL, usuario_extra NUMERIC NOT NULL, datos TEXT NULL, id_operador INTEGER NULL, fecha_actualizacion TEXT NOT NULL)');

        $this->archivo = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'precios_' . bin2hex(random_bytes(6)) . '.json';
        config(['planes.archivo_precios' => $this->archivo]);
        PreciosPlanes::reiniciar();
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        PreciosPlanes::reiniciar();
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    public function test_guardar_cambia_los_precios_que_rigen_y_la_cotizacion(): void
    {
        $lista = config('planes.lista.esencial.mensual');

        $antes = PreciosPlanes::guardar('esencial', ['mensual' => 15000, 'anual' => 150000, 'usuario_extra' => 3000], 7);

        $this->assertSame($lista, $antes['mensual']);
        $this->assertSame(15000, config('planes.lista.esencial.mensual'));
        $this->assertSame(150000, config('planes.lista.esencial.anual'));
        $this->assertSame(3000, config('planes.lista.esencial.usuario_extra'));
        $this->assertSame('Esencial', config('planes.lista.esencial.nombre'));
        $this->assertTrue(PreciosPlanes::editado('esencial'));
        $this->assertFalse(PreciosPlanes::editado('premium'));
        $this->assertSame($lista, PreciosPlanes::originales()['esencial']['mensual']);

        $cotizacion = Cotizacion::calcular('esencial', 'mensual', 2);
        $this->assertSame(21000.0, $cotizacion->subtotal);
        $this->assertSame(7, (int) DB::connection('mysql')->table('PRECIO_PLAN')->value('id_operador'));
    }

    public function test_el_archivo_sobrevive_a_la_siguiente_peticion_sin_consultar_la_base(): void
    {
        PreciosPlanes::guardar('premium', ['mensual' => 50000, 'anual' => 500000, 'usuario_extra' => 2000]);

        // Siguiente petición: config/planes.php recién cargado y la base sin la tabla
        PreciosPlanes::reiniciar();
        config(['planes.lista.premium.mensual' => 46900]);
        DB::connection('mysql')->statement('DROP TABLE PRECIO_PLAN');

        PreciosPlanes::cargar();

        $this->assertSame(50000, config('planes.lista.premium.mensual'));
        $this->assertSame(46900, PreciosPlanes::originales()['premium']['mensual']);
    }

    public function test_restablecer_vuelve_a_los_precios_de_lista(): void
    {
        $lista = config('planes.lista.profesional');
        PreciosPlanes::guardar('profesional', ['mensual' => 1000, 'anual' => 10000, 'usuario_extra' => 0]);

        PreciosPlanes::restablecer('profesional');

        $this->assertSame($lista['mensual'], config('planes.lista.profesional.mensual'));
        $this->assertSame($lista['usuario_extra'], config('planes.lista.profesional.usuario_extra'));
        $this->assertFalse(PreciosPlanes::editado('profesional'));
        $this->assertSame([], json_decode(file_get_contents($this->archivo), true));
    }

    public function test_sin_la_tabla_rigen_los_precios_de_config(): void
    {
        @unlink($this->archivo);
        DB::connection('mysql')->statement('DROP TABLE PRECIO_PLAN');
        $lista = config('planes.lista.esencial.mensual');

        PreciosPlanes::cargar();

        $this->assertSame($lista, config('planes.lista.esencial.mensual'));
        $this->assertFileDoesNotExist($this->archivo);
    }

    public function test_el_premium_cuesta_29000_colones(): void
    {
        $this->assertSame(29000, PreciosPlanes::originales()['premium']['mensual']);
        $this->assertSame(290000, PreciosPlanes::originales()['premium']['anual']);
    }

    public function test_se_edita_el_plan_completo_y_se_crean_planes_nuevos(): void
    {
        $plan = PreciosPlanes::deLaConsola('esencial');
        PreciosPlanes::guardarPlan('esencial', ['nombre' => 'Básico', 'visible' => false, 'usd' => ['mensual' => 19, 'anual' => 190, 'usuario_extra' => 5]] + $plan, 7);

        $this->assertSame('Básico', config('planes.lista.esencial.nombre'));
        $this->assertFalse(config('planes.lista.esencial.visible'));
        $this->assertSame(19, config('planes.lista.esencial.usd.mensual'));
        $this->assertArrayNotHasKey('esencial', \App\Http\Controllers\PaginaInicialController::planes());
        $this->assertSame(19.0, Cotizacion::calcular('esencial', 'mensual', 0, 'USD')->precioPlan + 0.0);

        PreciosPlanes::guardarPlan('temporada', ['nombre' => 'Temporada', 'funciones' => 'esencial', 'orden' => 1, 'visible' => true] + $plan, 7);

        $this->assertSame('temporada', array_key_first(config('planes.lista')));
        $this->assertSame(config('planes.restricciones.esencial'), config('planes.restricciones.temporada'));
        $this->assertSame(1, PreciosPlanes::columnaComparacion('temporada'));
        $this->assertFalse(PreciosPlanes::deLista('temporada'));

        // Desde el archivo, en la siguiente petición, sigue igual
        PreciosPlanes::reiniciar();
        config(['planes.lista' => (require config_path('planes.php'))['lista']]);
        PreciosPlanes::cargar();
        $this->assertSame('Temporada', config('planes.lista.temporada.nombre'));

        PreciosPlanes::restablecer('temporada');
        $this->assertNull(config('planes.lista.temporada'));
    }

    public function test_la_promocion_rebaja_el_precio_mientras_dura_y_vuelve_sola(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 5));
        $plan = PreciosPlanes::deLaConsola('premium');
        PreciosPlanes::guardarPlan('premium', ['promocion' => ['porcentaje' => 20, 'hasta' => '2026-12-31', 'etiqueta' => 'Navidad', 'etiqueta_en' => 'Holiday']] + $plan);

        $this->assertSame(23200, config('planes.lista.premium.mensual'));
        $this->assertSame(232000, config('planes.lista.premium.anual'));
        $this->assertSame(46, config('planes.lista.premium.usd.mensual'));
        $this->assertSame(29000, config('planes.lista.premium.precio_lista.CRC.mensual'));
        $this->assertSame(23200.0, Cotizacion::calcular('premium', 'mensual')->precioPlan + 0.0);

        // Lo que se edita y se guarda son los precios de lista, no los rebajados
        $this->assertSame(29000, PreciosPlanes::deLaConsola('premium')['mensual']);
        $this->assertSame(57, PreciosPlanes::deLaConsola('premium')['usd']['mensual']);

        $tarjeta = \App\Http\Controllers\PaginaInicialController::planes()['premium'];
        $this->assertSame(['mensual' => 29000, 'anual' => 290000], $tarjeta['antes']);
        $this->assertSame('Navidad', $tarjeta['etiqueta_promocion']);

        // La página la muestra con el precio de lista tachado, en español y en inglés
        $this->get('/?idioma=es&moneda=CRC')->assertOk()->assertSee('Navidad · hasta el 31 de diciembre')->assertSee('<s>', false);
        $this->get('/?idioma=en&moneda=USD')->assertOk()->assertSee('Holiday · until December 31')->assertSee('$46');

        // Al día siguiente del fin, vuelve sola al precio de lista
        $this->travelTo(now()->setDate(2027, 1, 1));
        PreciosPlanes::cargar();
        $this->assertSame(29000, config('planes.lista.premium.mensual'));
        $this->assertArrayNotHasKey('precio_lista', config('planes.lista.premium'));
    }
}
