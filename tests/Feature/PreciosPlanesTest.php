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
        DB::connection('mysql')->statement('CREATE TABLE PRECIO_PLAN (plan TEXT PRIMARY KEY, mensual NUMERIC NOT NULL, anual NUMERIC NOT NULL, usuario_extra NUMERIC NOT NULL, id_operador INTEGER NULL, fecha_actualizacion TEXT NOT NULL)');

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
}
