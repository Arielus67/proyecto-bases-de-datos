<?php

namespace Tests\Feature;

use App\Support\Empresa;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/**
 * Modalidades de servicio (actualización 010): comandera impresa, venta rápida de mostrador
 * y restaurante sin pantalla de cocina. Los procedimientos (sp_venta_rapida, sp_cobrar_cuenta)
 * se prueban en MySQL; aquí, las pantallas, los permisos y las reglas de la aplicación.
 */
class ModalidadServicioTest extends TestCase
{
    use EsquemaSqlite;

    private int $admin;
    private int $mesero;
    private int $cajero;
    private int $cocinero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();

        $this->admin = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $this->mesero = $this->crearEmpleado('Mesero', 'mesero@prueba.test');
        $this->cajero = $this->crearEmpleado('Cajero', 'cajero@prueba.test');
        $this->cocinero = $this->crearEmpleado('Cocinero', 'cocina@prueba.test');

        // Segunda estación: el bar recibe su propia comanda
        $this->bd()->table('ESTACION')->insert(['nombre_estacion' => 'Bar']);
        $this->bd()->table('PRODUCTO')->where('id_producto', 2)->update(['id_estacion' => 2]);
    }

    protected function tearDown(): void
    {
        Empresa::olvidar();
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    private function bd()
    {
        return DB::connection('mysql');
    }

    private function modalidad(string $operacion, string $cocina, int $ventaRapida = 0): void
    {
        $this->bd()->statement('CREATE TABLE IF NOT EXISTS EMPRESA (id_empresa INTEGER PRIMARY KEY, nombre_comercial TEXT NOT NULL, tasa_iva REAL NOT NULL DEFAULT 13, tasa_servicio REAL NOT NULL DEFAULT 10, modo_operacion TEXT NOT NULL, modo_cocina TEXT NOT NULL, venta_rapida INTEGER NOT NULL DEFAULT 0)');
        $this->bd()->table('EMPRESA')->updateOrInsert(['id_empresa' => 1], [
            'nombre_comercial' => 'Soda de prueba', 'modo_operacion' => $operacion, 'modo_cocina' => $cocina, 'venta_rapida' => $ventaRapida,
        ]);
        Empresa::olvidar();
    }

    private function pedidoMesa(string $estado, string $lineas = 'PENDIENTE'): int
    {
        $id = $this->bd()->table('PEDIDO')->insertGetId([
            'token_idempotencia' => 'tok-' . uniqid(), 'id_mesa' => 1, 'id_empleado' => $this->mesero, 'estado' => $estado, 'subtotal' => 6000,
        ], 'id_pedido');

        $this->bd()->table('DETALLE_PEDIDO')->insert([
            ['id_pedido' => $id, 'num_linea' => 1, 'id_producto' => 1, 'cantidad' => 1, 'precio_unitario' => 4500, 'estado_cocina' => $lineas, 'notas' => 'Sin cebolla'],
            ['id_pedido' => $id, 'num_linea' => 2, 'id_producto' => 2, 'cantidad' => 1, 'precio_unitario' => 1500, 'estado_cocina' => $lineas, 'notas' => null],
        ]);
        $this->bd()->table('MESA')->where('id_mesa', 1)->update(['estado' => 'OCUPADA']);

        return $id;
    }

    private function ventaMostrador(string $lineas, string $nombre = 'Ana'): int
    {
        $id = $this->bd()->table('PEDIDO')->insertGetId([
            'token_idempotencia' => 'tok-' . uniqid(), 'id_mesa' => null, 'tipo_servicio' => 'MOSTRADOR', 'nombre_cliente' => $nombre,
            'id_empleado' => $this->cajero, 'estado' => 'FACTURADO', 'subtotal' => 4500, 'fecha_hora' => now()->toDateTimeString(),
        ], 'id_pedido');

        $this->bd()->table('DETALLE_PEDIDO')->insert([
            'id_pedido' => $id, 'num_linea' => 1, 'id_producto' => 1, 'cantidad' => 1, 'precio_unitario' => 4500, 'estado_cocina' => $lineas,
        ]);

        return $id;
    }

    // ------------------------------------------------------------------ Configuración y menú

    public function test_el_administrador_ve_la_pantalla_de_modalidad(): void
    {
        $this->iniciarSesionComo($this->admin);

        $this->get(route('admin.modalidad.edit'))
            ->assertOk()
            ->assertSee('¿Cómo atiende a sus clientes?')
            ->assertSee('Comandera impresa')
            ->assertSee('Soda o cafetería')
            ->assertSee(route('admin.modalidad.edit'), false);
    }

    public function test_el_cajero_no_puede_cambiar_la_modalidad(): void
    {
        $this->iniciarSesionComo($this->cajero);

        $this->get(route('admin.modalidad.edit'))->assertForbidden();
        $this->put(route('admin.modalidad.update'), ['modo_operacion' => 'MOSTRADOR', 'modo_cocina' => 'SIN_COCINA'])->assertForbidden();
    }

    public function test_por_defecto_el_menu_no_muestra_comandera_ni_venta_rapida(): void
    {
        $this->iniciarSesionComo($this->admin);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('cocina.index'), false)
            ->assertDontSee(route('comandera.index'), false)
            ->assertDontSee(route('venta-rapida.index'), false);
    }

    public function test_con_comandera_el_menu_cambia_la_cocina_por_la_comandera(): void
    {
        $this->modalidad('RESTAURANTE', 'COMANDERA', 1);
        $this->iniciarSesionComo($this->admin);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('comandera.index'), false)
            ->assertSee(route('venta-rapida.index'), false)
            ->assertDontSee('href="' . route('cocina.index') . '"', false);
    }

    public function test_cada_rol_entra_a_la_pantalla_de_su_modalidad(): void
    {
        $this->modalidad('MOSTRADOR', 'SIN_COCINA');
        $this->assertSame(route('venta-rapida.index'), \App\Models\Empleado::findOrFail($this->cajero)->rutaInicio());

        $this->modalidad('RESTAURANTE', 'COMANDERA');
        $this->assertSame(route('comandera.index'), \App\Models\Empleado::findOrFail($this->cocinero)->rutaInicio());
        $this->assertSame(route('caja.index'), \App\Models\Empleado::findOrFail($this->cajero)->rutaInicio());

        $this->modalidad('RESTAURANTE', 'PANTALLA');
        $this->assertSame(route('cocina.index'), \App\Models\Empleado::findOrFail($this->cocinero)->rutaInicio());
    }

    // ------------------------------------------------------------------ Venta rápida

    public function test_venta_rapida_apagada_redirige_y_rechaza_ventas(): void
    {
        $this->iniciarSesionComo($this->cajero);

        $this->get(route('venta-rapida.index'))->assertRedirect()->assertSessionHas('error');
        $this->postJson(route('venta-rapida.store'), [])->assertStatus(409);
    }

    public function test_venta_rapida_muestra_productos_y_abre_el_turno_del_cajero(): void
    {
        $this->modalidad('MOSTRADOR', 'SIN_COCINA');
        $this->iniciarSesionComo($this->cajero);

        $this->get(route('venta-rapida.index'))
            ->assertOk()
            ->assertSee('Casado')
            ->assertSee('Refresco natural')
            ->assertSee('id="datos-venta-rapida"', false)
            ->assertSee('js/modulos/venta-rapida.js', false)
            ->assertDontSee('No tiene un turno de caja abierto');

        $this->assertTrue($this->bd()->table('TURNO_CAJA')->where('id_empleado', $this->cajero)->whereNull('fecha_cierre')->exists());
    }

    public function test_venta_rapida_valida_productos_y_pagos(): void
    {
        $this->modalidad('MOSTRADOR', 'SIN_COCINA');
        $this->iniciarSesionComo($this->cajero);

        $this->postJson(route('venta-rapida.store'), ['token_idempotencia' => 'vr-prueba-1', 'lineas' => [], 'pagos' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lineas', 'pagos']);

        $this->postJson(route('venta-rapida.store'), [
            'token_idempotencia' => 'vr-prueba-2',
            'lineas' => [['id_producto' => 1, 'cantidad' => 1000]],
            'pagos' => [['id_metodo_pago' => 1, 'monto' => 5000]],
        ])->assertStatus(422)->assertJsonValidationErrors(['lineas.0.cantidad']);
    }

    public function test_el_mesero_no_puede_usar_la_venta_rapida(): void
    {
        $this->modalidad('MOSTRADOR', 'SIN_COCINA');
        $this->iniciarSesionComo($this->mesero);

        $this->get(route('venta-rapida.index'))->assertForbidden();
    }

    public function test_venta_rapida_con_cocina_muestra_y_entrega_los_pedidos_para_llevar(): void
    {
        $this->modalidad('MOSTRADOR', 'PANTALLA');
        $listo = $this->ventaMostrador('LISTO', 'Ana');
        $this->iniciarSesionComo($this->cajero);

        $this->get(route('venta-rapida.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('Pedidos para llevar')
            ->assertSee('Ana')
            ->assertSee('data-entregar="' . $listo . '"', false);

        $this->patchJson(route('venta-rapida.entregar', $listo))->assertOk();
        $this->assertSame('ENTREGADO', $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $listo)->value('estado_cocina'));
        $this->patchJson(route('venta-rapida.entregar', $listo))->assertStatus(409);

        $deMesa = $this->pedidoMesa('LISTO', 'LISTO');
        $this->patchJson(route('venta-rapida.entregar', $deMesa))->assertNotFound();
    }

    public function test_la_cocina_ve_y_avanza_las_ventas_de_mostrador_sin_tocar_el_cobro(): void
    {
        $this->modalidad('MOSTRADOR', 'PANTALLA');
        $venta = $this->ventaMostrador('PENDIENTE', 'Luis');
        $this->iniciarSesionComo($this->cocinero);

        $this->get(route('cocina.index'))->assertOk()->assertSee('Para llevar')->assertSee('Luis');

        $this->putJson(route('cocina.actualizar', $venta), ['estado' => 'EN_PREPARACION'])->assertOk();
        $this->assertSame('PREPARANDO', $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $venta)->value('estado_cocina'));

        $this->putJson(route('cocina.actualizar', $venta), ['estado' => 'LISTO'])->assertOk();
        $this->assertSame('LISTO', $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $venta)->value('estado_cocina'));
        $this->assertSame('FACTURADO', $this->bd()->table('PEDIDO')->where('id_pedido', $venta)->value('estado'));

        $this->putJson(route('cocina.actualizar', $venta), ['estado' => 'LISTO'])->assertStatus(409);
    }

    public function test_el_ticket_de_mostrador_no_lleva_mesa_ni_servicio(): void
    {
        $this->modalidad('MOSTRADOR', 'SIN_COCINA');
        $venta = $this->ventaMostrador('ENTREGADO', 'Ana');
        $turno = $this->bd()->table('TURNO_CAJA')->insertGetId(['id_empleado' => $this->cajero, 'monto_inicial' => 0], 'id_turno');
        $this->bd()->table('FACTURA')->insert([
            'numero_factura' => 'FAC-' . str_pad((string) $venta, 8, '0', STR_PAD_LEFT), 'id_pedido' => $venta, 'id_empleado' => $this->cajero, 'id_turno' => $turno,
            'subtotal' => 4500, 'descuento' => 0, 'impuesto_ventas' => 585, 'servicio' => 0, 'total' => 5085, 'vuelto' => 0, 'estado' => 'COBRADA',
        ]);
        $this->iniciarSesionComo($this->cajero);

        $this->get(route('caja.ticket', 'FAC-' . str_pad((string) $venta, 8, '0', STR_PAD_LEFT)))
            ->assertOk()
            ->assertSee('Para llevar')
            ->assertSee('Orden #1')
            ->assertSee('Nueva venta')
            ->assertDontSee('Servicio (');
    }

    // ------------------------------------------------------------------ Comandera

    public function test_la_comandera_entrega_las_comandas_pendientes_por_estacion(): void
    {
        $this->modalidad('RESTAURANTE', 'COMANDERA');
        $pedido = $this->pedidoMesa('ABIERTO');
        $this->bd()->table('COMANDA_IMPRESION')->insert([
            ['id_pedido' => $pedido, 'ronda' => 1, 'id_estacion' => 1],
            ['id_pedido' => $pedido, 'ronda' => 1, 'id_estacion' => 2],
        ]);
        $this->iniciarSesionComo($this->cocinero);

        $this->get(route('comandera.index'))->assertOk()->assertSee('js/modulos/comandera.js', false)->assertSee('Estaciones que imprime este equipo');

        $datos = $this->getJson(route('comandera.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();

        $this->assertTrue($datos['activa']);
        $this->assertCount(2, $datos['pendientes']);
        $parrilla = collect($datos['pendientes'])->firstWhere('estacion', 1);
        $this->assertSame('MESA 1', $parrilla['lugar']);
        $this->assertSame([['cantidad' => 1, 'nombre' => 'Casado', 'nota' => 'Sin cebolla']], $parrilla['lineas']);
        $this->assertSame('Refresco natural', collect($datos['pendientes'])->firstWhere('estacion', 2)['lineas'][0]['nombre']);
    }

    public function test_imprimir_una_comanda_pasa_sus_lineas_a_preparacion_una_sola_vez(): void
    {
        $this->modalidad('RESTAURANTE', 'COMANDERA');
        $pedido = $this->pedidoMesa('ABIERTO');
        $comanda = $this->bd()->table('COMANDA_IMPRESION')->insertGetId(['id_pedido' => $pedido, 'ronda' => 1, 'id_estacion' => 1], 'id_comanda');
        $this->iniciarSesionComo($this->cocinero);

        $this->postJson(route('comandera.impresa', $comanda))->assertOk();

        $this->assertNotNull($this->bd()->table('COMANDA_IMPRESION')->where('id_comanda', $comanda)->value('fecha_impresion'));
        $this->assertSame('EN_PREPARACION', $this->bd()->table('PEDIDO')->where('id_pedido', $pedido)->value('estado'));
        // Solo la línea de la parrilla; la del bar espera su propia comanda
        $this->assertSame('PREPARANDO', $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $pedido)->where('num_linea', 1)->value('estado_cocina'));
        $this->assertSame('PENDIENTE', $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $pedido)->where('num_linea', 2)->value('estado_cocina'));

        // Reimpresión: cuenta la copia, no cambia nada más
        $this->postJson(route('comandera.impresa', $comanda))->assertOk();
        $this->assertSame(2, (int) $this->bd()->table('COMANDA_IMPRESION')->where('id_comanda', $comanda)->value('impresiones'));

        $datos = $this->getJson(route('comandera.index'), ['X-Requested-With' => 'XMLHttpRequest'])->json();
        $this->assertSame([], $datos['pendientes']);
        $this->assertSame($comanda, $datos['recientes'][0]['id']);

        $this->postJson(route('comandera.impresa', 9999))->assertNotFound();
    }

    public function test_el_mesero_no_usa_la_comandera(): void
    {
        $this->iniciarSesionComo($this->mesero);

        $this->get(route('comandera.index'))->assertForbidden();
    }

    // ------------------------------------------------------------------ Sin pantalla de cocina

    public function test_sin_pantalla_la_caja_cobra_pedidos_abiertos_y_el_mesero_los_entrega(): void
    {
        $pedido = $this->pedidoMesa('EN_PREPARACION', 'PREPARANDO');

        // Con pantalla de cocina, un pedido en preparación todavía no se cobra
        $this->iniciarSesionComo($this->cajero);
        $this->get(route('caja.index'))->assertOk()->assertDontSee('data-id="' . $pedido . '"', false);

        $this->modalidad('RESTAURANTE', 'COMANDERA');
        $this->get(route('caja.index'))->assertOk()->assertSee('data-id="' . $pedido . '"', false);

        $this->iniciarSesionComo($this->mesero);
        $this->get(route('mesero.index'))->assertOk()->assertSee('Por entregar');
        $this->patchJson(route('mesero.entregar', $pedido))->assertOk();
        $this->assertSame('ENTREGADO', $this->bd()->table('PEDIDO')->where('id_pedido', $pedido)->value('estado'));
        $this->assertSame(2, $this->bd()->table('DETALLE_PEDIDO')->where('id_pedido', $pedido)->where('estado_cocina', 'ENTREGADO')->count());
    }

    public function test_la_caja_muestra_los_pedidos_de_mostrador_sin_mesa(): void
    {
        $this->modalidad('RESTAURANTE', 'COMANDERA', 1);
        $id = $this->bd()->table('PEDIDO')->insertGetId([
            'token_idempotencia' => 'tok-' . uniqid(), 'id_mesa' => null, 'tipo_servicio' => 'MOSTRADOR', 'nombre_cliente' => 'Rosa',
            'id_empleado' => $this->cajero, 'estado' => 'LISTO', 'subtotal' => 4500,
        ], 'id_pedido');
        $this->bd()->table('DETALLE_PEDIDO')->insert(['id_pedido' => $id, 'num_linea' => 1, 'id_producto' => 1, 'cantidad' => 1, 'precio_unitario' => 4500, 'estado_cocina' => 'ENTREGADO']);
        $this->iniciarSesionComo($this->cajero);

        // Sin impuesto de servicio en el cálculo de la caja
        $this->get(route('caja.index'))->assertOk()->assertSee('Mostrador · Rosa')->assertSee('Venta rápida')->assertSee('"servicio":false', false);
    }
}
