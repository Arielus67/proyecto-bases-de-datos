<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/**
 * Pantalla de cocina: las comandas se arman desde PEDIDO y DETALLE_PEDIDO (antes MongoDB).
 */
class CocinaTest extends TestCase
{
    use EsquemaSqlite;

    private int $idCocinero;

    private int $idMesero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        $this->idCocinero = $this->crearEmpleado('Cocinero', 'cocina@prueba.test');
        $this->idMesero = $this->crearEmpleado('Mesero', 'mesero@prueba.test');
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

    private function crearPedido(string $estado = 'ABIERTO', int $mesa = 1): int
    {
        return (int) $this->bd()->table('PEDIDO')->insertGetId([
            'token_idempotencia' => 'tok-' . uniqid('', true), 'id_mesa' => $mesa, 'id_empleado' => $this->idMesero,
            'estado' => $estado, 'fecha_hora' => now()->subMinutes(30)->toDateTimeString(),
        ], 'id_pedido');
    }

    private function linea(int $pedido, int $num, int $ronda, string $estado, string $nota, int $minutosAtras = 15): void
    {
        $this->bd()->table('DETALLE_PEDIDO')->insert([
            'id_pedido' => $pedido, 'num_linea' => $num, 'id_producto' => 1, 'cantidad' => 1, 'precio_unitario' => 4500,
            'estado_cocina' => $estado, 'notas' => $nota, 'ronda' => $ronda,
            'fecha_envio' => now()->subMinutes($minutosAtras)->toDateTimeString(),
        ]);
    }

    public function test_cocina_muestra_las_lineas_pendientes_de_todas_las_rondas(): void
    {
        $id = $this->crearPedido();
        $this->linea($id, 1, 1, 'PENDIENTE', 'PEDIDO-MESERO-A');
        $this->linea($id, 2, 2, 'PENDIENTE', 'PEDIDO-MESERO-B', 5);
        $this->iniciarSesionComo($this->idCocinero);

        $this->get(route('cocina.index'))->assertOk()
            ->assertSee('PEDIDO-MESERO-A')
            ->assertSee('PEDIDO-MESERO-B')
            ->assertSee('Rondas 1–2')
            ->assertSee('#' . $id);
    }

    public function test_si_cocina_ya_termino_la_ronda_anterior_solo_muestra_la_nueva(): void
    {
        $id = $this->crearPedido();
        $this->linea($id, 1, 1, 'ENTREGADO', 'RONDA-VIEJA');
        $this->linea($id, 2, 2, 'PENDIENTE', 'RONDA-NUEVA', 2);
        $this->iniciarSesionComo($this->idCocinero);

        $this->get(route('cocina.index'))->assertOk()
            ->assertDontSee('RONDA-VIEJA')
            ->assertSee('RONDA-NUEVA')
            ->assertSee('Ronda 2');
    }

    public function test_pedidos_facturados_o_anulados_no_aparecen_en_cocina(): void
    {
        foreach (['FACTURADO' => 'NOTA-FACTURADO', 'ANULADO' => 'NOTA-ANULADO', 'LISTO' => 'NOTA-LISTO'] as $estado => $nota) {
            $id = $this->crearPedido($estado, $estado === 'LISTO' ? 2 : 1);
            $this->linea($id, 1, 1, 'PENDIENTE', $nota);
        }

        $this->iniciarSesionComo($this->idCocinero);

        $this->get(route('cocina.index'))->assertOk()
            ->assertDontSee('NOTA-FACTURADO')
            ->assertDontSee('NOTA-ANULADO')
            ->assertDontSee('NOTA-LISTO')
            ->assertSee('No hay comandas pendientes');
    }

    public function test_iniciar_preparacion_actualiza_pedido_lineas_y_registra_el_tiempo(): void
    {
        $id = $this->crearPedido();
        $this->linea($id, 1, 1, 'PENDIENTE', 'X', 12);
        $this->iniciarSesionComo($this->idCocinero);

        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'EN_PREPARACION'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('EN_PREPARACION', $this->bd()->table('PEDIDO')->where('id_pedido', $id)->value('estado'));
        $this->assertSame('PREPARANDO', $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $id)->value('estado_cocina'));

        $tiempo = $this->bd()->table('TIEMPO_COCINA')->where('id_pedido', $id)->first();
        $this->assertNotNull($tiempo);
        $this->assertSame('EN_PREPARACION', $tiempo->etapa);
        $this->assertGreaterThanOrEqual(11, (int) $tiempo->minutos_espera);
        $this->assertSame($this->idCocinero, (int) $tiempo->id_empleado);
    }

    public function test_marcar_listo_dos_veces_responde_conflicto(): void
    {
        $id = $this->crearPedido('EN_PREPARACION');
        $this->linea($id, 1, 1, 'PREPARANDO', 'X');
        $this->iniciarSesionComo($this->idCocinero);

        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'LISTO'])->assertOk();
        $this->putJson(route('cocina.actualizar', $id), ['estado' => 'LISTO'])->assertStatus(409);

        $this->assertSame(1, $this->bd()->table('TIEMPO_COCINA')->where('id_pedido', $id)->count());
        $this->assertSame('LISTO', $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $id)->value('estado_cocina'));
    }

    public function test_entregar_registra_el_evento_en_la_bitacora(): void
    {
        $id = $this->crearPedido('LISTO');
        $this->linea($id, 1, 1, 'LISTO', 'X');
        $this->iniciarSesionComo($this->idMesero);

        $this->patchJson(route('mesero.entregar', $id))->assertOk();

        $this->assertSame('ENTREGADO', $this->bd()->table('PEDIDO')->where('id_pedido', $id)->value('estado'));
        $evento = $this->bd()->table('BITACORA_EVENTO')->where('evento', 'PEDIDO_ENTREGADO')->first();
        $this->assertNotNull($evento);
        $this->assertSame($this->idMesero, (int) $evento->id_empleado);
    }
}
