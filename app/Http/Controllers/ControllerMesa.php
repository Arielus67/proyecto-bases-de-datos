<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use App\Models\Mesa;
use App\Models\Producto;
use App\Models\BitacoraEvento;
use App\Support\Modalidad;
use App\Support\Sp;
use Illuminate\Support\Facades\Log;

class ControllerMesa extends Controller
{
    /** Estados de pedido que siguen abiertos (la mesa puede pedir más productos). */
    private const ESTADOS_ABIERTOS = ['ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO'];

    public function index(Request $request)
    {
        $mesas = Mesa::orderBy('numero_mesa')->get();

        $sql = DB::connection();

        // Pedido abierto de cada mesa: [id_mesa => id_pedido] (para agregarle más productos)
        $pedidosActivos = $sql->table('PEDIDO')
            ->whereIn('estado', self::ESTADOS_ABIERTOS)
            ->pluck('id_pedido', 'id_mesa');

        // Pedidos que esperan que el mesero los lleve. Con pantalla de cocina, los que cocina dejó
        // listos; con comandera o sin cocina nadie los marca listos: todos los que no se han entregado.
        $conPantalla = Modalidad::conPantalla();
        $lineasPorEntregar = $conPantalla ? ['LISTO'] : ['PENDIENTE', 'PREPARANDO', 'LISTO'];

        $listos = $sql->table('PEDIDO as p')
            ->join('MESA as m', 'm.id_mesa', '=', 'p.id_mesa')
            ->whereIn('p.estado', Modalidad::estadosEntregables())
            ->when(! $conPantalla, fn ($q) => $q->whereExists(fn ($e) => $e->from('DETALLE_PEDIDO as dx')
                ->whereColumn('dx.id_pedido', 'p.id_pedido')
                ->whereIn('dx.estado_cocina', $lineasPorEntregar)))
            ->orderBy('p.fecha_hora')
            ->select('p.id_pedido', 'm.numero_mesa', 'm.zona')
            ->get();

        $detallesListos = $listos->isEmpty() ? collect() : $sql->table('DETALLE_PEDIDO as d')
            ->join('PRODUCTO as pr', 'pr.id_producto', '=', 'd.id_producto')
            ->whereIn('d.id_pedido', $listos->pluck('id_pedido'))
            ->whereIn('d.estado_cocina', $lineasPorEntregar)
            ->orderBy('d.id_pedido')->orderBy('d.num_linea')
            ->select('d.id_pedido', 'pr.nombre_producto', 'd.cantidad')
            ->get()
            ->groupBy('id_pedido');

        $vista = $request->ajax() ? 'mesero.mesas.partials.estado' : 'mesero.mesas.index';

        return view($vista, compact('mesas', 'pedidosActivos', 'listos', 'detallesListos', 'conPantalla'));
    }

    public function productosMesa($id)
    {
        $mesa = Mesa::where('id_mesa', $id)->firstOrFail();

        $productos = Producto::with('categoria')
            ->where('activo', 1)
            ->orderBy('nombre_producto')
            ->get();

        $categorias = $productos
            ->groupBy('id_categoria')
            ->map(fn ($grupo) => [
                'id' => (int) $grupo->first()->id_categoria,
                'nombre' => $grupo->first()->categoria->nombre_categoria ?? 'Sin categoría',
                'productos' => $grupo->values(),
            ])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return view(
            'mesero.menu.productos',
            compact('mesa', 'categorias')
        );
    }

    /**
     * Registra el pedido con sp_registrar_pedido. La pantalla de cocina lo ve en cuanto
     * se confirma (lee las líneas pendientes de DETALLE_PEDIDO).
     */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'token_idempotencia' => ['required', 'string', 'max:100'],
            'id_mesa' => ['required', 'integer'],
            'observaciones' => ['nullable', 'string', 'max:255'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.num_linea' => ['required', 'integer', 'min:1'],
            'detalles.*.id_producto' => ['required', 'integer'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            'detalles.*.notas' => ['nullable', 'string', 'max:200'],
        ]);

        $datos['id_empleado'] = (int) $request->user()->id_empleado;

        $sql = DB::connection();

        // Reintento del mismo envío (doble clic, red lenta): el procedimiento devuelve el pedido ya creado
        $yaExistia = $sql->table('PEDIDO')->where('token_idempotencia', $datos['token_idempotencia'])->exists();

        try {
            $nuevoIdPedido = (int) Sp::salida('sp_registrar_pedido', [
                'token_idempotencia' => $datos['token_idempotencia'],
                'id_mesa'            => (int) $datos['id_mesa'],
                'id_empleado'        => $datos['id_empleado'],
                'observaciones'      => $datos['observaciones'] ?? null,
                'json_lineas'        => json_encode($datos['detalles'], JSON_THROW_ON_ERROR),
            ], 'nuevo_id_pedido');

            if ($nuevoIdPedido <= 0) {
                throw new \RuntimeException('No se encontró el pedido registrado.');
            }
        } catch (\Throwable $ex) {
            // 50007: la mesa ya tiene otro pedido abierto (índice único de PEDIDO.mesa_activa)
            $mesaOcupada = $ex instanceof QueryException && (int) ($ex->errorInfo[1] ?? 0) === 50007;

            if (! $mesaOcupada && ! $this->esDuplicado($ex)) {
                Log::error('Error al registrar pedido', ['error' => $ex->getMessage()]);

                return response()->json([
                    'success' => false,
                    'error' => $this->mensajeSql($ex),
                ], 422);
            }

            $abierto = $sql->table('PEDIDO')
                ->where('id_mesa', $datos['id_mesa'])
                ->whereIn('estado', self::ESTADOS_ABIERTOS)
                ->value('id_pedido');

            return response()->json([
                'success' => false,
                'error' => 'La mesa ya tiene un pedido abierto' . ($abierto ? ' (#' . $abierto . ')' : '') . '. Agrega los productos a ese pedido.',
                'id_pedido_abierto' => $abierto ? (int) $abierto : null,
            ], 409);
        }

        if ($yaExistia) {
            return response()->json([
                'success' => true,
                'message' => 'El pedido ya estaba registrado.',
                'id_pedido' => $nuevoIdPedido,
            ]);
        }

        BitacoraEvento::registrar('PEDIDO_CREADO', 'Pedido #' . $nuevoIdPedido . ' creado desde la mesa ' . $datos['id_mesa']);

        return response()->json([
            'success' => true,
            'message' => '¡Pedido registrado con éxito!',
            'id_pedido' => $nuevoIdPedido,
        ]);
    }

    /**
     * Agregar productos a un pedido que sigue abierto (nueva ronda en la misma mesa).
     */
    public function agregar(Request $request, string $id)
    {
        $datos = $request->validate([
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.id_producto' => ['required', 'integer'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            'detalles.*.notas' => ['nullable', 'string', 'max:200'],
        ]);

        $idPedido = (int) $id;

        $lineas = collect($datos['detalles'])->map(fn ($d) => [
            'id_producto' => (int) $d['id_producto'],
            'cantidad'    => (int) $d['cantidad'],
            'notas'       => $d['notas'] ?? '',
        ])->values()->all();

        try {
            // sp_agregar_items_pedido: nueva ronda de líneas, inventario, subtotal y pedido otra vez ABIERTO
            Sp::ejecutar('sp_agregar_items_pedido', [
                'id_pedido'   => $idPedido,
                'json_lineas' => json_encode($lineas, JSON_THROW_ON_ERROR),
            ]);
        } catch (\Throwable $ex) {
            Log::error('Error al agregar productos al pedido', ['pedido' => $idPedido, 'error' => $ex->getMessage()]);

            return response()->json(['success' => false, 'error' => $this->mensajeSql($ex)], 422);
        }

        $ronda = (int) DB::table('DETALLE_PEDIDO')->where('id_pedido', $idPedido)->max('ronda');

        BitacoraEvento::registrar('PEDIDO_AMPLIADO', 'Pedido #' . $idPedido . ': ronda ' . $ronda . ' enviada a cocina');

        return response()->json(['success' => true, 'id_pedido' => $idPedido]);
    }

    /**
     * El mesero lleva el pedido a la mesa: LISTO -> ENTREGADO.
     */
    public function entregar(string $id)
    {
        $idPedido = (int) $id;
        $sql = DB::connection();

        try {
            $sql->transaction(function () use ($sql, $idPedido) {
                $actual = $sql->table('PEDIDO')
                    ->where('id_pedido', $idPedido)
                    ->lockForUpdate()
                    ->value('estado');

                if (! in_array($actual, Modalidad::estadosEntregables(), true)) {
                    throw new \DomainException($actual === 'ENTREGADO' ? 'El pedido ya se entregó.' : 'El pedido no está listo para entregar.');
                }

                $sql->table('PEDIDO')
                    ->where('id_pedido', $idPedido)
                    ->update(['estado' => 'ENTREGADO']);

                $sql->table('DETALLE_PEDIDO')
                    ->where('id_pedido', $idPedido)
                    ->whereIn('estado_cocina', Modalidad::conPantalla() ? ['LISTO'] : ['PENDIENTE', 'PREPARANDO', 'LISTO'])
                    ->update([
                        'estado_cocina'       => 'ENTREGADO',
                        'fecha_actualizacion' => now()->toDateTimeString(),
                    ]);
            });
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 409);
        } catch (\Throwable $e) {
            Log::error('Error al entregar pedido', ['pedido' => $idPedido, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => $this->mensajeSql($e)], 422);
        }

        BitacoraEvento::registrar('PEDIDO_ENTREGADO', 'Pedido #' . $idPedido . ' entregado en mesa');

        return response()->json(['success' => true]);
    }
}
