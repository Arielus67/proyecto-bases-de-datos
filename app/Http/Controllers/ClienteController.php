<?php

namespace App\Http\Controllers;

use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Clientes para facturación. Escrituras por sp_cliente_insertar / actualizar / eliminar.
 *
 * La cédula se guarda cifrada (AES-256-CBC con fn_cifrar_cedula; la llave vive en el esquema RestauranteDB_seguridad). La aplicación nunca la
 * cifra ni la descifra: la lee ya descifrada de la vista vw_cliente, que solo funciona para quien
 * tiene permiso sobre el certificado (el administrador). Que no se repita lo garantiza la base con
 * la huella cedula_hash, y el mensaje del procedimiento llega tal cual al formulario.
 */
class ClienteController extends Controller
{
    public function index()
    {
        $items = $this->clientes()->orderBy('apellido')->orderBy('nombre')->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['cedula', 'nombre', 'apellido', 'telefono', 'correo']))
                ->paginate(15)->withQueryString();

        return view('admin.clientes.index', compact('items'));
    }

    public function create()
    {
        return view('admin.clientes.form', ['item' => null]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $acepta = (int) $request->boolean('acepta_privacidad');

        return $this->intentar(
            fn () => Sp::ejecutar('sp_cliente_consentimiento', [
                'id_cliente' => Sp::insertar('sp_cliente_insertar', $datos, 'id_cliente'),
                'acepta' => $acepta,
            ]),
            'Cliente creado correctamente.',
            'admin.clientes.index'
        );
    }

    public function edit($id)
    {
        return view('admin.clientes.form', ['item' => $this->clientes()->where('id_cliente', (int) $id)->first() ?? abort(404)]);
    }

    public function update(Request $request, $id)
    {
        $datos = ['id_cliente' => (int) $id] + $this->validar($request, $id);
        $acepta = (int) $request->boolean('acepta_privacidad');

        return $this->intentar(
            function () use ($datos, $id, $acepta) {
                Sp::ejecutar('sp_cliente_actualizar', $datos);
                Sp::ejecutar('sp_cliente_consentimiento', ['id_cliente' => (int) $id, 'acepta' => $acepta]);
            },
            'Cliente actualizado correctamente.',
            'admin.clientes.index'
        );
    }

    public function destroy($id)
    {
        return $this->intentar(
            fn () => Sp::ejecutar('sp_cliente_eliminar', ['id_cliente' => (int) $id]),
            'Cliente eliminado correctamente.',
            'admin.clientes.index'
        );
    }

    /** Derecho de acceso (Ley 8968): todos los datos del cliente y sus compras en un archivo JSON. */
    public function exportar($id)
    {
        $cliente = $this->clientes()->where('id_cliente', (int) $id)->first() ?? abort(404);

        $compras = DB::connection()->table('FACTURA')
            ->where('id_cliente', (int) $id)
            ->orderBy('fecha_hora')
            ->get(['numero_factura', 'fecha_hora', 'subtotal', 'descuento', 'impuesto_ventas', 'servicio', 'total', 'estado']);

        $documento = [
            'generado' => now()->toIso8601String(),
            'responsable' => \App\Support\Empresa::datos()->razon_social ?: config('app.name'),
            'cliente' => [
                'cedula' => $cliente->cedula,
                'nombre' => $cliente->nombre,
                'apellido' => $cliente->apellido,
                'telefono' => $cliente->telefono,
                'correo' => $cliente->correo,
                'consentimiento' => $cliente->fecha_consentimiento ?? null,
                'anonimizado' => $cliente->fecha_anonimizacion ?? null,
            ],
            'finalidad' => 'Emisión de comprobantes de compra y atención de reclamos.',
            'compras' => $compras,
        ];

        \App\Models\BitacoraEvento::registrar('CLIENTE_EXPORTADO', 'Datos del cliente #' . (int) $id . ' exportados (derecho de acceso).', (int) auth()->id());

        return response()->json($documento, 200, [
            'Content-Disposition' => 'attachment; filename="cliente-' . (int) $id . '-datos.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Derecho de supresión: borra los datos personales y conserva las facturas. */
    public function anonimizar($id)
    {
        return $this->intentar(
            fn () => Sp::ejecutar('sp_cliente_anonimizar', ['id_cliente' => (int) $id]),
            'Cliente anonimizado: sus datos personales se borraron y sus facturas se conservan.',
            'admin.clientes.index'
        );
    }

    private function clientes()
    {
        return DB::connection()->table('vw_cliente');
    }

    private function validar(Request $request, $id = null): array
    {
        return $request->validate([
            'cedula'   => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z -]+$/'],
            'nombre'   => ['required', 'string', 'max:50'],
            'apellido' => ['required', 'string', 'max:50'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'correo'   => ['nullable', 'email', 'max:100'],
        ]);
    }
}
