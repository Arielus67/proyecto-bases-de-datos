<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Proveedores de insumos. Escrituras por sp_proveedor_insertar / actualizar / eliminar.
 * Un proveedor que abastece insumos no se elimina (FK_INSUMO_PROVEEDOR): se desactiva.
 */
class ProveedorController extends Controller
{
    public function index()
    {
        $items = Proveedor::withCount('insumos')->orderBy('nombre_proveedor')
            ->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['nombre_proveedor', 'identificacion', 'nombre_contacto', 'telefono', 'correo']))
            ->paginate(15)->withQueryString();

        return view('admin.proveedores.index', compact('items'));
    }

    public function create()
    {
        return view('admin.proveedores.form', ['item' => null]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);

        return $this->intentar(
            fn () => Sp::insertar('sp_proveedor_insertar', $datos, 'id_proveedor'),
            'Proveedor creado correctamente.',
            'admin.proveedores.index'
        );
    }

    public function edit($id)
    {
        $item = Proveedor::findOrFail($id);
        $insumos = $item->insumos()->orderBy('nombre_insumo')->get(['id_insumo', 'nombre_insumo', 'unidad_medida', 'stock_actual', 'stock_minimo']);

        return view('admin.proveedores.form', compact('item', 'insumos'));
    }

    public function update(Request $request, $id)
    {
        $datos = ['id_proveedor' => (int) $id] + $this->validar($request, $id);

        return $this->intentar(
            fn () => Sp::ejecutar('sp_proveedor_actualizar', $datos),
            'Proveedor actualizado correctamente.',
            'admin.proveedores.index'
        );
    }

    public function destroy($id)
    {
        return $this->intentar(
            fn () => Sp::ejecutar('sp_proveedor_eliminar', ['id_proveedor' => (int) $id]),
            'Proveedor eliminado correctamente.',
            'admin.proveedores.index'
        );
    }

    private function validar(Request $request, $id = null): array
    {
        // La cédula se guarda sin guiones ni espacios (3-101-123456 → 3101123456)
        $request->merge([
            'identificacion' => filled($request->input('identificacion'))
                ? strtoupper(preg_replace('/[\s-]+/', '', (string) $request->input('identificacion')))
                : null,
        ]);

        $datos = $request->validate([
            'nombre_proveedor' => ['required', 'string', 'max:100', Rule::unique(Proveedor::class, 'nombre_proveedor')->ignore($id, 'id_proveedor')],
            'identificacion'   => ['nullable', 'string', 'regex:/^[0-9A-Z]{9,12}$/', Rule::unique(Proveedor::class, 'identificacion')->ignore($id, 'id_proveedor')],
            'nombre_contacto'  => ['nullable', 'string', 'max:100'],
            'telefono'         => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]+$/'],
            'correo'           => ['nullable', 'email', 'max:100'],
            'direccion'        => ['nullable', 'string', 'max:255'],
            'notas'            => ['nullable', 'string', 'max:255'],
        ], [
            'identificacion.regex' => 'La cédula debe tener entre 9 y 12 dígitos (con o sin guiones).',
            'telefono.regex' => 'El teléfono solo puede tener números, espacios, guiones, paréntesis y «+».',
        ]);

        $datos['activo'] = $request->boolean('activo');

        return $datos;
    }
}
