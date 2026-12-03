<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Buscador de los listados del panel y de las facturas emitidas de la caja (parámetro «q»). */
class BusquedaTablasTest extends TestCase
{
    use EsquemaSqlite;

    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        $this->admin = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $this->iniciarSesionComo($this->admin);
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

    public function test_busca_en_todos_los_registros_no_solo_en_la_pagina_visible(): void
    {
        // 30 insumos: «Zanahoria» queda en la segunda página del orden alfabético
        $this->bd()->table('INSUMO')->insert(collect(range(1, 29))->map(fn ($n) => [
            'nombre_insumo' => 'Arroz ' . str_pad($n, 2, '0', STR_PAD_LEFT), 'unidad_medida' => 'kg',
            'stock_actual' => 10, 'stock_minimo' => 1, 'costo_unitario' => 900,
        ])->push(['nombre_insumo' => 'Zanahoria', 'unidad_medida' => 'kg', 'stock_actual' => 5, 'stock_minimo' => 1, 'costo_unitario' => 700])->all());

        $this->get(route('admin.insumos.index'))->assertOk()
            ->assertSee('class="buscador-tabla"', false)
            ->assertSee('css/sistema/buscador-tabla.css', false)
            ->assertDontSee('Zanahoria');

        $this->get(route('admin.insumos.index', ['q' => 'zanaho']))->assertOk()
            ->assertSee('Zanahoria')
            ->assertDontSee('Arroz 01')
            ->assertSee('1 resultado para «zanaho».')
            ->assertSee('Quitar búsqueda');

        // La paginación conserva lo buscado
        $this->get(route('admin.insumos.index', ['q' => 'arroz']))->assertOk()
            ->assertSee('29 resultados')
            ->assertSee('q=arroz', false);
    }

    public function test_cada_palabra_puede_estar_en_otra_columna_o_en_una_relacion(): void
    {
        DB::connection('mysql')->table('EMPLEADO')->where('id_empleado', $this->admin)->update(['nombre' => 'Ana', 'apellido' => 'Solano']);
        $this->crearEmpleado('Mesero', 'kevin@prueba.test');

        $this->get(route('admin.empleados.index', ['q' => 'ana solano']))->assertOk()
            ->assertSee('admin@prueba.test')
            ->assertDontSee('kevin@prueba.test');

        // Por el nombre del rol (relación)
        $this->get(route('admin.empleados.index', ['q' => 'mesero']))->assertOk()
            ->assertSee('kevin@prueba.test')
            ->assertDontSee('admin@prueba.test');

        // Productos por el nombre de su categoría
        $this->get(route('admin.productos.index', ['q' => 'bebidas']))->assertOk()
            ->assertSee('Refresco natural')
            ->assertDontSee('Pargo frito');
    }

    public function test_sin_resultados_lo_dice_y_los_comodines_se_buscan_como_texto(): void
    {
        $this->get(route('admin.productos.index', ['q' => 'lasaña']))->assertOk()
            ->assertSee('No encontramos nada con «lasaña».');

        // «%» no es un comodín: no trae todos los productos
        $this->get(route('admin.productos.index', ['q' => '%']))->assertOk()
            ->assertDontSee('Pargo frito');
    }

    public function test_la_busqueda_conserva_los_filtros_de_la_pagina(): void
    {
        $this->get(route('admin.pedidos.index', ['estado' => 'ANULADO', 'q' => 'mesa']))->assertOk()
            ->assertSee('<input type="hidden" name="estado" value="ANULADO">', false)
            ->assertSee('href="' . route('admin.pedidos.index') . '?estado=ANULADO"', false);
    }

    public function test_todos_los_listados_del_panel_tienen_buscador(): void
    {
        foreach (['roles', 'empleados', 'categorias', 'estaciones', 'productos', 'insumos', 'proveedores', 'recetas', 'mesas', 'clientes', 'metodos-pago'] as $modulo) {
            $this->get(route("admin.{$modulo}.index", ['q' => 'algo']))->assertOk()->assertSee('class="buscador-tabla"', false);
        }
    }

    public function test_la_caja_busca_facturas_emitidas_por_numero_o_mesa(): void
    {
        $cajero = $this->crearEmpleado('Cajero', 'cajero@prueba.test');
        $turno = $this->bd()->table('TURNO_CAJA')->insertGetId(['id_empleado' => $cajero, 'monto_inicial' => 10000], 'id_turno');

        foreach ([[1, 'FAC-0100'], [2, 'FAC-0200']] as [$mesa, $numero]) {
            $pedido = $this->bd()->table('PEDIDO')->insertGetId(['token_idempotencia' => 't-' . $numero, 'id_mesa' => $mesa, 'id_empleado' => $cajero, 'estado' => 'FACTURADO', 'subtotal' => 4500], 'id_pedido');
            $this->bd()->table('FACTURA')->insert([
                'numero_factura' => $numero, 'id_pedido' => $pedido, 'id_empleado' => $cajero, 'id_turno' => $turno,
                'subtotal' => 4500, 'descuento' => 0, 'impuesto_ventas' => 585, 'servicio' => 450, 'total' => 5535, 'vuelto' => 0, 'estado' => 'COBRADA',
            ]);
        }

        $this->iniciarSesionComo($cajero);

        $this->get(route('caja.facturas'))->assertOk()->assertSee('FAC-0100')->assertSee('FAC-0200');

        $this->get(route('caja.facturas', ['q' => '0200']))->assertOk()
            ->assertSee('FAC-0200')
            ->assertDontSee('FAC-0100')
            ->assertSee('Resultados de los últimos 90 días');

        $this->get(route('caja.facturas', ['q' => 'FAC-9999']))->assertOk()
            ->assertSee('No encontramos «FAC-9999»');
    }
}
