<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/**
 * Trabajo sin internet: lo hecho en el dispositivo se envía después con una clave por operación
 * (X-Idempotencia) para que un reintento nunca la registre dos veces.
 */
class SinConexionTest extends TestCase
{
    use EsquemaSqlite;

    private int $cocinero;

    private int $mesero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        Cache::flush();
        $this->cocinero = $this->crearEmpleado('Cocinero', 'cocina@prueba.test');
        $this->mesero = $this->crearEmpleado('Mesero', 'mesero@prueba.test');
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    private function bd()
    {
        return DB::connection('mysql');
    }

    private function pedidoAbierto(): int
    {
        $id = (int) $this->bd()->table('PEDIDO')->insertGetId([
            'token_idempotencia' => 'tok-' . uniqid('', true), 'id_mesa' => 1, 'id_empleado' => $this->mesero,
            'estado' => 'ABIERTO', 'fecha_hora' => now()->subMinutes(10)->toDateTimeString(),
        ], 'id_pedido');
        $this->bd()->table('DETALLE_PEDIDO')->insert([
            'id_pedido' => $id, 'num_linea' => 1, 'id_producto' => 1, 'cantidad' => 1, 'precio_unitario' => 4500,
            'estado_cocina' => 'PENDIENTE', 'ronda' => 1, 'fecha_envio' => now()->subMinutes(10)->toDateTimeString(),
        ]);

        return $id;
    }

    public function test_un_reintento_con_la_misma_clave_devuelve_la_respuesta_guardada_sin_repetir(): void
    {
        $id = $this->pedidoAbierto();
        $this->iniciarSesionComo($this->cocinero);
        $cabeceras = ['X-Idempotencia' => '0b6c7d3e-5f1a-4c2b-9e8d-7a6b5c4d3e2f'];

        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'EN_PREPARACION'], $cabeceras)
            ->assertOk()->assertJsonPath('success', true)->assertHeaderMissing('X-Idempotencia-Repetida');

        // La respuesta se perdió en la red y el dispositivo vuelve a mandar lo mismo
        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'EN_PREPARACION'], $cabeceras)
            ->assertOk()->assertJsonPath('success', true)->assertHeader('X-Idempotencia-Repetida', '1');

        // Sin la clave, el mismo cambio repetido sí es un conflicto
        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'EN_PREPARACION'])->assertStatus(409);
        $this->assertSame('EN_PREPARACION', $this->bd()->table('PEDIDO')->where('id_pedido', $id)->value('estado'));
    }

    public function test_un_rechazo_no_se_guarda_y_el_reintento_se_vuelve_a_evaluar(): void
    {
        $id = $this->pedidoAbierto();
        $this->iniciarSesionComo($this->cocinero);
        $cabeceras = ['X-Idempotencia' => 'c0ffee00-1234-4abc-8def-0123456789ab'];

        // Rechazado: no se hizo nada, así que al reintentar (ya corregido) sí se procesa
        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'OTRO'], $cabeceras)->assertUnprocessable();
        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'EN_PREPARACION'], $cabeceras)
            ->assertOk()->assertHeaderMissing('X-Idempotencia-Repetida');
        $this->assertSame('EN_PREPARACION', $this->bd()->table('PEDIDO')->where('id_pedido', $id)->value('estado'));
    }

    public function test_la_clave_es_de_cada_usuario_y_debe_tener_formato_valido(): void
    {
        $id = $this->pedidoAbierto();
        $this->iniciarSesionComo($this->cocinero);

        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'EN_PREPARACION'], ['X-Idempotencia' => 'corta'])
            ->assertUnprocessable();
        $this->assertSame('ABIERTO', $this->bd()->table('PEDIDO')->where('id_pedido', $id)->value('estado'));
    }

    public function test_lo_hecho_sin_conexion_queda_en_la_bitacora_con_su_hora_real(): void
    {
        $id = $this->pedidoAbierto();
        $this->iniciarSesionComo($this->cocinero);
        $hecha = now()->subMinutes(40);

        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'LISTO'], [
            'X-Idempotencia' => 'a1b2c3d4-e5f6-4711-8899-aabbccddeeff',
            'X-Sin-Conexion' => (string) $hecha->getTimestampMs(),
        ])->assertOk();

        $evento = $this->bd()->table('BITACORA_EVENTO')->where('evento', 'OPERACION_SIN_CONEXION')->first();
        $this->assertNotNull($evento);
        $this->assertStringContainsString('/cocina/actualizar-estado/' . $id, $evento->detalles);
        $this->assertStringContainsString($hecha->format('d/m/Y H:i'), $evento->detalles);
        $this->assertSame($this->cocinero, (int) $evento->id_empleado);
    }

    public function test_las_pantallas_de_trabajo_se_pueden_guardar_para_usarlas_sin_internet(): void
    {
        $this->iniciarSesionComo($this->cocinero);

        $this->get(route('cocina.index'))->assertOk()
            ->assertHeader('X-Guardar-Sin-Conexion', '1')
            ->assertSee('id="sin-conexion"', false)
            ->assertSee('data-usuario="' . $this->cocinero . '"', false)
            ->assertSee('js/sistema/sin-conexion.js', false);

        // El fragmento del sondeo no se guarda como página
        $this->get(route('cocina.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertHeaderMissing('X-Guardar-Sin-Conexion');
    }

    public function test_al_sincronizar_se_obtiene_un_token_vigente_de_la_sesion(): void
    {
        $this->getJson(route('sesion.token'))->assertUnauthorized();

        $this->iniciarSesionComo($this->mesero)->getJson(route('sesion.token'))
            ->assertOk()
            ->assertJsonPath('usuario', $this->mesero)
            ->assertJsonStructure(['csrf'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_las_operaciones_que_se_guardan_sin_conexion_aceptan_la_clave(): void
    {
        foreach (['mesero.guardar', 'mesero.agregar', 'mesero.entregar', 'cocina.actualizar', 'caja.cobrar'] as $nombre) {
            $this->assertContains('idempotente', app('router')->getRoutes()->getByName($nombre)->gatherMiddleware(), $nombre);
        }
    }
}
