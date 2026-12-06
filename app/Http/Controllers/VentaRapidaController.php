<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Support\Empresa;
use App\Support\Fe\Emisor;
use App\Support\Modalidad;
use App\Support\Sp;
use App\Support\TurnoAutomatico;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Venta rápida de mostrador (sodas, cafeterías y para llevar): se marca lo que se vendió, se
 * cobra y sale el ticket, sin mesa ni mesero. Todo lo hace sp_venta_rapida en una transacción.
 *
 * Con pantalla de cocina, los productos de la venta aparecen en la cocina y, cuando están
 * listos, en el tablero «Para entregar» de esta pantalla (se llama al cliente por su nombre).
 */
class VentaRapidaController extends Controller
{
    public function index(Request $request)
    {
        if (! Modalidad::ventaRapida()) {
            return $this->apagada($request);
        }

        if ($request->ajax()) {
            return view('cajero.venta-rapida.partials.entregas', ['entregas' => $this->entregas()]);
        }

        $empleado = $request->user();

        // El cajero abre su turno solo (como al iniciar sesión); el administrador necesita uno propio
        try {
            $idTurno = TurnoAutomatico::abrirSiFalta($empleado);
        } catch (\Throwable $e) {
            Log::error('Venta rápida: no se pudo abrir el turno', ['error' => $e->getMessage()]);
            $idTurno = null;
        }

        $productos = Producto::with('categoria')->where('activo', 1)->orderBy('nombre_producto')->get();

        $categorias = $productos
            ->groupBy('id_categoria')
            ->map(fn ($grupo) => [
                'id' => (int) $grupo->first()->id_categoria,
                'nombre' => $grupo->first()->categoria->nombre_categoria ?? 'Sin categoría',
                'productos' => $grupo->values(),
            ])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $metodos = MetodoPago::orderBy('nombre_metodo')->get(['id_metodo_pago', 'nombre_metodo'])
            // SINPE Móvil es de Costa Rica: en otro país no se ofrece (se conserva solo por el historial)
            ->reject(fn ($m) => ! \App\Support\Pais::esCostaRica() && \App\Support\Pais::esSinpe($m->nombre_metodo))->values();

        return view('cajero.venta-rapida.index', [
            'categorias' => $categorias,
            'metodos' => $metodos,
            'turnoAbierto' => $idTurno !== null,
            'entregas' => $this->entregas(),
            'conPantalla' => Modalidad::conPantalla(),
            'conComandera' => Modalidad::conComandera(),
        ]);
    }

    public function store(Request $request)
    {
        if (! Modalidad::ventaRapida()) {
            return response()->json(['success' => false, 'error' => 'Las ventas de mostrador están apagadas en la modalidad de servicio.'], 409);
        }

        $datos = $request->validate([
            'token_idempotencia' => ['required', 'string', 'max:100'],
            'nombre_cliente' => ['nullable', 'string', 'max:60'],
            'id_cliente' => ['nullable', 'integer', 'exists:CLIENTE,id_cliente'],
            'descuento' => ['nullable', 'numeric', 'between:0,100'],
            'lineas' => ['required', 'array', 'min:1', 'max:100'],
            'lineas.*.id_producto' => ['required', 'integer'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            'lineas.*.notas' => ['nullable', 'string', 'max:200'],
            'pagos' => ['required', 'array', 'min:1', 'max:20'],
            'pagos.*.id_metodo_pago' => ['required', 'integer', 'exists:METODO_PAGO,id_metodo_pago'],
            'pagos.*.monto' => ['required', 'numeric', 'decimal:0,2', 'max:99999999.99', 'gt:0'],
            'pagos.*.referencia' => ['nullable', 'string', 'max:100'],
            'pagos.*.dolares' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999.99'],
        ]);

        if ((float) ($datos['descuento'] ?? 0) > 0 && ! $request->user()->can('caja.descuento')) {
            return response()->json(['success' => false, 'error' => 'Su rol no permite aplicar descuentos.'], 403);
        }

        // Con factura electrónica activa, cada producto debe tener su código CABYS (como en la caja)
        if (\App\Support\Fe\Configuracion::emisionActiva()) {
            $sinCabys = Producto::whereIn('id_producto', collect($datos['lineas'])->pluck('id_producto'))
                ->where(fn ($q) => $q->whereNull('cabys')->orWhere('cabys', ''))
                ->pluck('nombre_producto');

            if ($sinCabys->isNotEmpty()) {
                return response()->json(['success' => false, 'error' => 'No se puede emitir el comprobante electrónico: ' . $sinCabys->implode(', ')
                    . ' no ' . ($sinCabys->count() === 1 ? 'tiene' : 'tienen') . ' código CABYS. Un administrador debe agregarlo en Productos.'], 422);
            }
        }

        $lineas = collect($datos['lineas'])->map(fn ($l) => [
            'id_producto' => (int) $l['id_producto'],
            'cantidad' => (int) $l['cantidad'],
            'notas' => $l['notas'] ?? '',
        ])->values();

        // Lo recibido en dólares se pasa a moneda local con el tipo de cambio del servidor
        $pagos = collect(\App\Support\TipoCambio::convertirPagos(collect($datos['pagos'])->map(fn ($p) => [
            'id_metodo_pago' => (int) $p['id_metodo_pago'],
            'monto' => (float) $p['monto'],
            'referencia' => $p['referencia'] ?? null,
            'dolares' => $p['dolares'] ?? null,
        ])->all()))->values();

        $sql = DB::connection();
        $yaExistia = $sql->table('PEDIDO')->where('token_idempotencia', $datos['token_idempotencia'])->exists();

        try {
            $idPedido = (int) Sp::salida('sp_venta_rapida', [
                'token_idempotencia' => $datos['token_idempotencia'],
                'id_cajero' => (int) $request->user()->id_empleado,
                'nombre_cliente' => $datos['nombre_cliente'] ?? null,
                'id_cliente' => $datos['id_cliente'] ?? null,
                'descuento' => $datos['descuento'] ?? 0,
                'json_lineas' => $lineas->toJson(),
                'json_pagos' => $pagos->toJson(),
            ], 'id_pedido');

            $numeroFactura = $idPedido > 0 ? $sql->table('FACTURA')->where('id_pedido', $idPedido)->value('numero_factura') : null;

            if (! $numeroFactura) {
                throw new \RuntimeException('No se pudo obtener el número de factura.');
            }
        } catch (\Throwable $e) {
            Log::error('Error en venta rápida', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => $this->mensajeSql($e)], 422);
        }

        if (! $yaExistia) {
            BitacoraEvento::registrar('VENTA_MOSTRADOR', 'Venta de mostrador #' . $idPedido . ' cobrada. Factura ' . $numeroFactura);
            $this->emitirComprobante($numeroFactura);
        }

        return response()->json([
            'success' => true,
            'id_pedido' => $idPedido,
            'numero_factura' => $numeroFactura,
            'orden' => self::numeroOrden($idPedido),
            'ticket_url' => route('caja.ticket', $numeroFactura),
        ]);
    }

    /** El cliente recogió su pedido: las líneas que la cocina dejó listas pasan a ENTREGADO. */
    public function entregar(string $id)
    {
        $idPedido = (int) $id;
        $sql = DB::connection();

        $esMostrador = $sql->table('PEDIDO')->where('id_pedido', $idPedido)->where('tipo_servicio', 'MOSTRADOR')->exists();

        if (! $esMostrador) {
            return response()->json(['success' => false, 'error' => 'Ese pedido no es una venta de mostrador.'], 404);
        }

        $cambiadas = $sql->table('DETALLE_PEDIDO')
            ->where('id_pedido', $idPedido)
            ->whereIn('estado_cocina', ['PENDIENTE', 'PREPARANDO', 'LISTO'])
            ->update(['estado_cocina' => 'ENTREGADO', 'fecha_actualizacion' => now()->toDateTimeString()]);

        if ($cambiadas === 0) {
            return response()->json(['success' => false, 'error' => 'Ese pedido ya se había entregado.'], 409);
        }

        BitacoraEvento::registrar('PEDIDO_ENTREGADO', 'Venta de mostrador #' . $idPedido . ' entregada al cliente');

        return response()->json(['success' => true]);
    }

    /**
     * Número corto para llamar al cliente: la cantidad de ventas de mostrador del día hasta esta.
     * Vuelve a empezar en 1 cada día.
     */
    public static function numeroOrden(int $idPedido): int
    {
        try {
            $fecha = DB::connection()->table('PEDIDO')->where('id_pedido', $idPedido)->value('fecha_hora');

            if (! $fecha) {
                return $idPedido;
            }

            return (int) DB::connection()->table('PEDIDO')
                ->where('tipo_servicio', 'MOSTRADOR')
                ->where('fecha_hora', '>=', substr((string) $fecha, 0, 10) . ' 00:00:00')
                ->where('id_pedido', '<=', $idPedido)
                ->count();
        } catch (\Throwable) {
            return $idPedido;
        }
    }

    /** Ventas de mostrador de hoy que la cocina prepara o ya dejó listas (solo con pantalla de cocina). */
    private function entregas(): array
    {
        if (! Modalidad::conPantalla()) {
            return [];
        }

        $sql = DB::connection();

        $pedidos = $sql->table('PEDIDO')
            ->where('tipo_servicio', 'MOSTRADOR')
            ->where('estado', 'FACTURADO')
            ->where('fecha_hora', '>=', now()->subHours(12)->toDateTimeString())
            ->whereExists(fn ($q) => $q->from('DETALLE_PEDIDO as d')
                ->whereColumn('d.id_pedido', 'PEDIDO.id_pedido')
                ->whereIn('d.estado_cocina', ['PENDIENTE', 'PREPARANDO', 'LISTO']))
            ->orderBy('fecha_hora')
            ->limit(40)
            ->get(['id_pedido', 'nombre_cliente', 'fecha_hora']);

        if ($pedidos->isEmpty()) {
            return [];
        }

        $lineas = $sql->table('DETALLE_PEDIDO as d')
            ->join('PRODUCTO as p', 'p.id_producto', '=', 'd.id_producto')
            ->whereIn('d.id_pedido', $pedidos->pluck('id_pedido'))
            ->whereIn('d.estado_cocina', ['PENDIENTE', 'PREPARANDO', 'LISTO'])
            ->orderBy('d.num_linea')
            ->get(['d.id_pedido', 'd.cantidad', 'd.estado_cocina', 'p.nombre_producto'])
            ->groupBy('id_pedido');

        return $pedidos->map(function ($p) use ($lineas) {
            $suyas = $lineas[$p->id_pedido] ?? collect();

            return (object) [
                'id_pedido' => (int) $p->id_pedido,
                'orden' => self::numeroOrden((int) $p->id_pedido),
                'nombre' => $p->nombre_cliente,
                'listo' => $suyas->every(fn ($l) => $l->estado_cocina === 'LISTO'),
                'lineas' => $suyas,
            ];
        })->sortByDesc('listo')->values()->all();
    }

    private function apagada(Request $request)
    {
        $mensaje = 'Las ventas de mostrador están apagadas. Un administrador las activa en Modalidad de servicio.';

        if ($request->ajax()) {
            return response()->json(['success' => false, 'error' => $mensaje], 409);
        }

        return redirect()->to($request->user()->rutaInicio() ?? route('inicio'))->with('error', $mensaje);
    }

    /** Igual que en la caja: el comprobante electrónico no detiene la venta si falla. */
    private function emitirComprobante(string $numeroFactura): void
    {
        try {
            $idFactura = (int) DB::connection()->table('FACTURA')->where('numero_factura', $numeroFactura)->value('id_factura');
            $idComprobante = $idFactura ? Emisor::emitirVenta($idFactura) : null;
        } catch (\Throwable $e) {
            Log::error('Factura electrónica: no se pudo crear el comprobante', ['factura' => $numeroFactura, 'error' => $e->getMessage()]);

            return;
        }

        if ($idComprobante) {
            Emisor::enviarDespues($idComprobante);
        }
    }
}
