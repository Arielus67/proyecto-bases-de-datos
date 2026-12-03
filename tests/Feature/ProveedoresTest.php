<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/**
 * Módulo de proveedores (actualización 008). Las escrituras pasan por sp_proveedor_* y
 * sp_insumo_*, que SQLite no tiene: aquí se prueban los listados, los formularios, la
 * validación previa al procedimiento y los permisos.
 */
class ProveedoresTest extends TestCase
{
    use EsquemaSqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        $this->iniciarSesionComo($this->crearEmpleado('Administrador', 'admin@prueba.test'));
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

    private function proveedor(string $nombre, array $extra = []): int
    {
        return $this->bd()->table('PROVEEDOR')->insertGetId(['nombre_proveedor' => $nombre] + $extra, 'id_proveedor');
    }

    private function insumo(string $nombre, ?int $proveedor, float $stock = 10): int
    {
        return $this->bd()->table('INSUMO')->insertGetId([
            'nombre_insumo' => $nombre, 'unidad_medida' => 'kg', 'stock_actual' => $stock,
            'stock_minimo' => 2, 'costo_unitario' => 900, 'id_proveedor' => $proveedor,
        ], 'id_insumo');
    }

    public function test_el_listado_muestra_contacto_estado_y_cuantos_insumos_abastece(): void
    {
        $central = $this->proveedor('Distribuidora Central', ['identificacion' => '3101123456', 'nombre_contacto' => 'Laura Vargas', 'telefono' => '2222-3333', 'correo' => 'ventas@central.test']);
        $this->proveedor('Lácteos del Valle', ['activo' => 0]);
        $this->insumo('Arroz', $central);
        $this->insumo('Frijol', $central);

        $this->get(route('admin.proveedores.index'))->assertOk()
            ->assertSeeInOrder(['Distribuidora Central', 'Cédula 3101123456', 'Laura Vargas', 'tel:22223333', 'ventas@central.test', '2', 'Activo'], false)
            ->assertSeeInOrder(['Lácteos del Valle', 'Inactivo']);
    }

    public function test_el_listado_busca_por_nombre_contacto_o_cedula(): void
    {
        $this->proveedor('Distribuidora Central', ['nombre_contacto' => 'Laura Vargas']);
        $this->proveedor('Verduras Doña Rosa', ['identificacion' => '109870654']);

        $this->get(route('admin.proveedores.index', ['q' => 'laura']))->assertOk()
            ->assertSee('Distribuidora Central')->assertDontSee('Verduras Doña Rosa');

        $this->get(route('admin.proveedores.index', ['q' => '109870654']))->assertOk()
            ->assertSee('Verduras Doña Rosa')->assertDontSee('Distribuidora Central');
    }

    public function test_editar_un_proveedor_muestra_los_insumos_que_abastece(): void
    {
        $central = $this->proveedor('Distribuidora Central');
        $this->insumo('Arroz', $central, 1);
        $this->insumo('Azúcar', null);

        $this->get(route('admin.proveedores.edit', $central))->assertOk()
            ->assertSee('Insumos que abastece')
            ->assertSee('Arroz')
            ->assertSee('Stock bajo')
            ->assertDontSee('Azúcar');
    }

    public function test_la_cedula_se_valida_antes_de_llegar_a_la_base(): void
    {
        $this->from(route('admin.proveedores.create'))
            ->post(route('admin.proveedores.store'), ['nombre_proveedor' => 'Distribuidora Central', 'identificacion' => '12-34'])
            ->assertRedirect(route('admin.proveedores.create'))
            ->assertSessionHasErrors(['identificacion' => 'La cédula debe tener entre 9 y 12 dígitos (con o sin guiones).']);

        $this->proveedor('Distribuidora Central', ['identificacion' => '3101123456']);

        // Con guiones es la misma cédula: ya está registrada
        $this->from(route('admin.proveedores.create'))
            ->post(route('admin.proveedores.store'), ['nombre_proveedor' => 'Otra', 'identificacion' => '3-101-123456'])
            ->assertSessionHasErrors('identificacion');
    }

    public function test_el_formulario_de_insumo_ofrece_solo_proveedores_activos_y_el_que_ya_tiene(): void
    {
        $activo = $this->proveedor('Distribuidora Central');
        $inactivo = $this->proveedor('Lácteos del Valle', ['activo' => 0]);
        $otroInactivo = $this->proveedor('Carnes Antiguas', ['activo' => 0]);

        $this->get(route('admin.insumos.create'))->assertOk()
            ->assertSee('Proveedor habitual')
            ->assertSee('Distribuidora Central')
            ->assertDontSee('Lácteos del Valle');

        $leche = $this->insumo('Leche', $inactivo);

        $this->get(route('admin.insumos.edit', $leche))->assertOk()
            ->assertSee('<option value="' . $inactivo . '" selected>Lácteos del Valle</option>', false)
            ->assertSee('<option value="' . $activo . '" >Distribuidora Central</option>', false)
            ->assertDontSee('Carnes Antiguas');
    }

    public function test_el_listado_de_insumos_muestra_y_busca_por_proveedor(): void
    {
        $central = $this->proveedor('Distribuidora Central');
        $this->insumo('Arroz', $central);
        $this->insumo('Azúcar', null);

        $this->get(route('admin.insumos.index'))->assertOk()
            ->assertSeeInOrder(['Arroz', 'Distribuidora Central']);

        $this->get(route('admin.insumos.index', ['q' => 'central']))->assertOk()
            ->assertSee('Arroz')->assertDontSee('Azúcar');
    }

    public function test_el_proveedor_de_un_insumo_debe_existir(): void
    {
        $this->from(route('admin.insumos.create'))
            ->post(route('admin.insumos.store'), [
                'nombre_insumo' => 'Arroz', 'unidad_medida' => 'kg', 'stock_actual' => 10,
                'stock_minimo' => 2, 'costo_unitario' => 900, 'id_proveedor' => 999,
            ])
            ->assertSessionHasErrors('id_proveedor');
    }

    public function test_sin_el_permiso_no_se_ve_el_modulo_ni_el_enlace_del_menu(): void
    {
        $rol = $this->bd()->table('ROL')->insertGetId(['nombre_rol' => 'Bodega'], 'id_rol');
        $this->bd()->table('ROL_PERMISO')->insert([
            'id_rol' => $rol,
            'id_permiso' => $this->bd()->table('PERMISO')->where('clave', 'insumos.ver')->value('id_permiso'),
        ]);
        $this->iniciarSesionComo($this->crearEmpleado('Bodega', 'bodega@prueba.test'));

        $this->get(route('admin.proveedores.index'))->assertForbidden();
        $this->get(route('admin.insumos.index'))->assertOk()
            ->assertDontSee('href="' . route('admin.proveedores.index') . '"', false);
    }

    public function test_el_administrador_recibe_los_permisos_de_proveedores(): void
    {
        $claves = $this->bd()->table('ROL_PERMISO as rp')
            ->join('ROL as r', 'r.id_rol', '=', 'rp.id_rol')
            ->join('PERMISO as p', 'p.id_permiso', '=', 'rp.id_permiso')
            ->where('r.nombre_rol', 'Administrador')
            ->where('p.modulo', 'Proveedores')
            ->pluck('p.clave')->sort()->values()->all();

        $this->assertSame(['proveedores.crear', 'proveedores.editar', 'proveedores.eliminar', 'proveedores.ver'], $claves);
        $this->get(route('admin.insumos.index'))->assertSee('href="' . route('admin.proveedores.index') . '"', false);
    }
}
