<?php

namespace App\Http\Controllers;

use App\Models\Insumo;
use App\Models\Proveedor;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Inventario de insumos. Escrituras por sp_insumo_insertar / actualizar / eliminar.
 * Las alertas de stock las crea y cierra el trigger trg_insumo_stock.
 * El proveedor habitual (INSUMO.id_proveedor, actualización 008) se guarda aparte, después
 * del procedimiento, igual que el CABYS de los productos.
 */
class InsumoController extends Controller
{
    public function index()
    {
        $items = Insumo::with('proveedor')->orderBy('nombre_insumo')->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['nombre_insumo', 'unidad_medida', 'proveedor.nombre_proveedor']))
                ->paginate(15)->withQueryString();

        return view('admin.insumos.index', compact('items'));
    }

    public function create()
    {
        return view('admin.insumos.form', ['item' => null, 'proveedores' => $this->proveedores()]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $proveedor = $this->extraerProveedor($datos);

        return $this->intentar(
            fn () => $this->guardarProveedor(Sp::insertar('sp_insumo_insertar', $datos, 'id_insumo'), $proveedor),
            'Insumo creado correctamente.',
            'admin.insumos.index'
        );
    }

    public function edit($id)
    {
        $item = Insumo::findOrFail($id);

        return view('admin.insumos.form', ['item' => $item, 'proveedores' => $this->proveedores($item->id_proveedor)]);
    }

    public function update(Request $request, $id)
    {
        $datos = ['id_insumo' => (int) $id] + $this->validar($request, $id);
        $proveedor = $this->extraerProveedor($datos);

        return $this->intentar(function () use ($datos, $proveedor) {
            Sp::ejecutar('sp_insumo_actualizar', $datos);
            $this->guardarProveedor($datos['id_insumo'], $proveedor);
        }, 'Insumo actualizado correctamente.', 'admin.insumos.index');
    }

    public function destroy($id)
    {
        return $this->intentar(
            fn () => Sp::ejecutar('sp_insumo_eliminar', ['id_insumo' => (int) $id]),
            'Insumo eliminado correctamente.',
            'admin.insumos.index'
        );
    }

    private function validar(Request $request, $id = null): array
    {
        return $request->validate([
            'nombre_insumo'  => ['required', 'string', 'max:100', Rule::unique(Insumo::class, 'nombre_insumo')->ignore($id, 'id_insumo')],
            'unidad_medida'  => ['required', 'string', 'max:20'],
            'stock_actual'   => ['required', 'numeric', 'decimal:0,2', 'max:99999999.99', 'min:0'],
            'stock_minimo'   => ['required', 'numeric', 'decimal:0,2', 'max:99999999.99', 'min:0'],
            'costo_unitario' => ['required', 'numeric', 'decimal:0,2', 'max:99999999.99', 'min:0'],
            'id_proveedor'   => ['nullable', 'integer', Rule::exists(Proveedor::class, 'id_proveedor')],
        ]);
    }

    /** Proveedores activos (id => nombre) más el que ya tiene el insumo, aunque esté inactivo. */
    private function proveedores(?int $actual = null): array
    {
        return Proveedor::where('activo', 1)
            ->when($actual, fn ($consulta) => $consulta->orWhere('id_proveedor', $actual))
            ->orderBy('nombre_proveedor')
            ->pluck('nombre_proveedor', 'id_proveedor')
            ->all();
    }

    private function extraerProveedor(array &$datos): ?int
    {
        $proveedor = $datos['id_proveedor'] ?? null;
        unset($datos['id_proveedor']);

        return filled($proveedor) ? (int) $proveedor : null;
    }

    private function guardarProveedor(int $idInsumo, ?int $idProveedor): void
    {
        DB::connection()->table('INSUMO')->where('id_insumo', $idInsumo)->update(['id_proveedor' => $idProveedor]);
    }
}
