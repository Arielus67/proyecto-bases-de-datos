<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Support\Fe\Emisor;
use App\Support\Sp;
use App\Models\MetodoPago;
use App\Support\TurnoAutomatico;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ControllerCaja extends Controller
{
    public function index(Request $request)
    {
        $sql = DB::connection();
        $empleado = $request->user();

        $pedidos = $sql->table('PEDIDO as p')
            ->leftJoin('MESA as m', 'm.id_mesa', '=', 'p.id_mesa')
            ->whereIn('p.estado', \App\Support\Modalidad::estadosCobrables())
            ->orderBy('p.fecha_hora')
            ->select('p.id_pedido', 'p.estado', 'p.subtotal', 'p.fecha_hora', 'm.numero_mesa', 'm.zona', 'p.tipo_servicio', 'p.nombre_cliente')
            ->get();

        $detalles = $pedidos->isEmpty() ? collect() : $sql->table('DETALLE_PEDIDO as d')
            ->join('PRODUCTO as pr', 'pr.id_producto', '=', 'd.id_producto')
            ->whereIn('d.id_pedido', $pedidos->pluck('id_pedido'))
            ->orderBy('d.id_pedido')->orderBy('d.num_linea')
            ->select('d.id_pedido', 'pr.nombre_producto', 'd.cantidad', 'd.precio_unitario', 'd.notas')
            ->get()
            ->groupBy('id_pedido');

        $pedidosJs = [];
        foreach ($pedidos as $p) {
            $pedidosJs[$p->id_pedido] = [
                'id'       => (int) $p->id_pedido,
                'mesa'     => $p->numero_mesa !== null ? (int) $p->numero_mesa : null,
                'lugar'    => \App\Support\Modalidad::lugar($p->numero_mesa !== null ? (int) $p->numero_mesa : null, $p->tipo_servicio ?? null, $p->nombre_cliente ?? null),
                // Mostrador no lleva impuesto de servicio (sp_cobrar_cuenta)
                'servicio' => ($p->tipo_servicio ?? 'MESA') !== 'MOSTRADOR',
                'estado'   => $p->estado,
                'subtotal' => (float) $p->subtotal,
                'items'    => ($detalles[$p->id_pedido] ?? collect())->map(fn ($d) => [
                    'nombre'   => $d->nombre_producto,
                    'cantidad' => (int) $d->cantidad,
                    'precio'   => (float) $d->precio_unitario,
                    'notas'    => $d->notas,
                ])->values(),
            ];
        }

        if ($request->ajax()) {
            return view('cajero.facturas.partials.pedidos', compact('pedidos', 'pedidosJs'));
        }

        $cajeros = $sql->table('TURNO_CAJA as t')
            ->join('EMPLEADO as e', 'e.id_empleado', '=', 't.id_empleado')
            ->whereNull('t.fecha_cierre')
            ->when(! $empleado->can('caja.supervisar'), fn ($q) => $q->where('t.id_empleado', $empleado->id_empleado))
            ->select('t.id_turno', 'e.id_empleado', 'e.nombre', 'e.apellido')
            ->get()
            ->map(fn ($c) => (object) ['id_turno' => $c->id_turno, 'id_empleado' => $c->id_empleado, 'nombre' => trim($c->nombre . ' ' . $c->apellido)]);

        $metodos = MetodoPago::orderBy('nombre_metodo')->get(['id_metodo_pago', 'nombre_metodo'])
            // SINPE Móvil es de Costa Rica: en otro país no se ofrece (se conserva solo por el historial)
            ->reject(fn ($m) => ! \App\Support\Pais::esCostaRica() && \App\Support\Pais::esSinpe($m->nombre_metodo))->values();

        $supervisaCajas = $empleado->can('caja.supervisar');

        return view('cajero.facturas.index', compact('pedidos', 'pedidosJs', 'cajeros', 'metodos', 'supervisaCajas'));
    }

    /** El cajero abre su propio turno (por ejemplo, después de cerrar el anterior) sin pedírselo al administrador. */
    public function abrirTurno(Request $request)
    {
        try {
            $idTurno = TurnoAutomatico::abrirSiFalta($request->user());
        } catch (\Throwable $e) {
            Log::error('Error al abrir turno de caja', ['empleado' => $request->user()->id_empleado, 'error' => $e->getMessage()]);

            return back()->with('error', 'No se pudo abrir el turno: ' . $this->mensajeSql($e));
        }

        if (! $idTurno) {
            return back()->with('error', 'Solo un empleado registrado como cajero puede abrir un turno de caja.');
        }

        return redirect()->route('caja.index')->with('success', 'Turno #' . $idTurno . ' abierto.');
    }

    public function facturas(Request $request)
    {
        $empleado = $request->user();
        $termino = \App\Support\Busqueda::termino($request);

        $facturas = DB::connection()->table('FACTURA as f')
            ->join('PEDIDO as p', 'p.id_pedido', '=', 'f.id_pedido')
            ->leftJoin('MESA as m', 'm.id_mesa', '=', 'p.id_mesa')
            ->when(! $empleado->can('caja.supervisar'), fn ($q) => $q->where('f.id_empleado', $empleado->id_empleado))
            // Al buscar se revisan los últimos 90 días, para reimprimir un ticket más viejo
            ->whereDate('f.fecha_hora', '>=', now()->subDays($termino === null ? 7 : 90)->toDateString())
            ->tap(fn ($q) => \App\Support\Busqueda::aplicar($q, $termino, ['f.numero_factura', 'm.numero_mesa', 'f.estado']))
            ->orderByDesc('f.fecha_hora')
            ->limit(100)
            ->select('f.numero_factura', 'f.fecha_hora', 'f.total', 'f.estado', 'f.id_turno', 'm.numero_mesa', 'p.tipo_servicio', 'p.nombre_cliente')
            ->get();

        return view('cajero.facturas.emitidas', compact('facturas', 'termino'));
    }

    private function puedeOperarTurno(Request $request, int $idTurno): bool
    {
        $empleado = $request->user();

        if ($empleado->can('caja.supervisar')) {
            return true;
        }

        return DB::connection()->table('TURNO_CAJA')
            ->where('id_turno', $idTurno)
            ->where('id_empleado', $empleado->id_empleado)
            ->exists();
    }

    public function cobrar(Request $request, string $id)
    {
        if (! $request->user()->can('caja.supervisar')) {
            $request->merge(['id_cajero' => (int) $request->user()->id_empleado]);
        }

        $datos = $request->validate([
            'id_cajero'                  => ['required', 'integer', 'exists:CAJERO,id_empleado'],
            'id_cliente'                 => ['nullable', 'integer', 'exists:CLIENTE,id_cliente'],
            'descuento'                  => ['nullable', 'numeric', 'between:0,100'],
            'pagos'                      => ['required', 'array', 'min:1'],
            'pagos.*.id_metodo_pago'     => ['required', 'integer', 'exists:METODO_PAGO,id_metodo_pago'],
            'pagos.*.monto'              => ['required', 'numeric', 'decimal:0,2', 'max:99999999.99', 'gt:0'],
            'pagos.*.referencia'         => ['nullable', 'string', 'max:100'],
            'pagos.*.dolares'            => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999.99'],
        ]);

        // Solo quien tiene el permiso puede dar descuento (auditoría AUD-05)
        if ((float) ($datos['descuento'] ?? 0) > 0 && ! $request->user()->can('caja.descuento')) {
            return response()->json(['success' => false, 'error' => 'Su rol no permite aplicar descuentos.'], 403);
        }

        $idPedido = (int) $id;

        $estado = DB::connection()->table('PEDIDO')->where('id_pedido', $idPedido)->value('estado');

        if (! in_array($estado, \App\Support\Modalidad::estadosCobrables(), true)) {
            return response()->json([
                'success' => false,
                'error'   => $estado ? 'El pedido está en estado ' . str_replace('_', ' ', $estado) . ' y no se puede cobrar.' : 'El pedido no existe.',
            ], 409);
        }

        // Con factura electrónica activa, cada producto debe tener su código CABYS
        if ($error = Emisor::validarPedido($idPedido)) {
            return response()->json(['success' => false, 'error' => $error], 422);
        }

        // Lo recibido en dólares se pasa a moneda local con el tipo de cambio del servidor
        $pagos = collect(\App\Support\TipoCambio::convertirPagos(collect($datos['pagos'])->map(fn ($p) => [
            'id_metodo_pago' => (int) $p['id_metodo_pago'],
            'monto'          => (float) $p['monto'],
            'referencia'     => $p['referencia'] ?? null,
            'dolares'        => $p['dolares'] ?? null,
        ])->all()))->values();

        try {
            $numeroFactura = Sp::salida('sp_cobrar_cuenta', [
                'id_pedido'  => $idPedido,
                'id_cliente' => $datos['id_cliente'] ?? null,
                'id_cajero'  => (int) $datos['id_cajero'],
                'descuento'  => $datos['descuento'] ?? 0,
                'json_pagos' => $pagos->toJson(),
            ], 'numero_factura_out');

            if (! $numeroFactura) {
                throw new \RuntimeException('No se pudo obtener el número de factura.');
            }
        } catch (\Throwable $e) {
            Log::error('Error al cobrar pedido', ['pedido' => $idPedido, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => $this->mensajeSql($e)], 422);
        }

        BitacoraEvento::registrar('PEDIDO_FACTURADO', 'Pedido #' . $idPedido . ' cobrado. Factura ' . $numeroFactura);

        $this->emitirComprobante($numeroFactura);

        return response()->json([
            'success'        => true,
            'numero_factura' => $numeroFactura,
            'ticket_url'     => route('caja.ticket', $numeroFactura),
        ]);
    }

    /**
     * Comprobante electrónico de la factura recién cobrada. El cobro ya quedó hecho: un fallo
     * aquí solo deja el comprobante en ERROR para reprocesarlo desde el panel. El envío a
     * Hacienda va después de responder a la caja (y, si falla, lo reintenta fe:procesar).
     */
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

    public function ticket(Request $request, string $numero)
    {
        $sql = DB::connection();

        $factura = $sql->table('vw_factura_ticket')->where('numero_factura', $numero)->first();
        abort_if(!$factura, 404);

        $empleado = $request->user();

        abort_if(
            ! $empleado->can('caja.supervisar')
                && ! $sql->table('FACTURA')->where('numero_factura', $numero)->where('id_empleado', $empleado->id_empleado)->exists(),
            403,
            'Solo puedes consultar las facturas que emitiste.'
        );

        $items = $sql->table('FACTURA as f')
            ->join('DETALLE_PEDIDO as d', 'd.id_pedido', '=', 'f.id_pedido')
            ->join('PRODUCTO as p', 'p.id_producto', '=', 'd.id_producto')
            ->where('f.numero_factura', $numero)
            ->orderBy('d.num_linea')
            ->select('p.nombre_producto', 'd.cantidad', 'd.precio_unitario', 'd.notas')
            ->get();

        $pagos = $sql->table('FACTURA as f')
            ->join('PAGO as pg', 'pg.id_factura', '=', 'f.id_factura')
            ->join('METODO_PAGO as mp', 'mp.id_metodo_pago', '=', 'pg.id_metodo_pago')
            ->where('f.numero_factura', $numero)
            ->select('mp.nombre_metodo', 'pg.monto', 'pg.referencia')
            ->get();

        $comprobante = $this->comprobanteDeVenta($numero);

        return view('cajero.facturas.ticket', compact('factura', 'items', 'pagos', 'comprobante'));
    }

    /** Comprobante electrónico de venta de la factura (si se emitió y no quedó en ERROR). */
    private function comprobanteDeVenta(string $numeroFactura): ?object
    {
        try {
            return DB::connection()->table('COMPROBANTE_ELECTRONICO as c')
                ->join('FACTURA as f', 'f.id_factura', '=', 'c.id_factura')
                ->where('f.numero_factura', $numeroFactura)
                ->whereIn('c.tipo', ['01', '04'])
                ->where('c.estado', '<>', 'ERROR')
                ->select('c.tipo', 'c.clave', 'c.consecutivo', 'c.estado', 'c.receptor_nombre', 'c.ambiente')
                ->first();
        } catch (\Throwable) {
            // Base sin la actualización 006
            return null;
        }
    }

    // ------------------------------------------------------------------
    // CIERRE DE TURNO
    // ------------------------------------------------------------------

    public function resumenTurno(Request $request, string $id)
    {
        if (! $this->puedeOperarTurno($request, (int) $id)) {
            return response()->json(['success' => false, 'error' => 'Solo puedes consultar tu propio turno.'], 403);
        }

        $datos = $this->datosTurno((int) $id);

        if (!$datos) {
            return response()->json(['success' => false, 'error' => 'Turno no encontrado.'], 404);
        }

        return response()->json(['success' => true] + $datos);
    }

    public function cerrarTurno(Request $request, string $id)
    {
        $request->validate([
            'monto_final' => ['required', 'numeric', 'decimal:0,2', 'max:99999999.99', 'min:0'],
        ]);

        $idTurno = (int) $id;

        if (! $this->puedeOperarTurno($request, $idTurno)) {
            return response()->json(['success' => false, 'error' => 'Solo puedes cerrar tu propio turno.'], 403);
        }

        $datos = $this->datosTurno($idTurno);

        if (!$datos) {
            return response()->json(['success' => false, 'error' => 'Turno no encontrado.'], 404);
        }

        if ($datos['cerrado']) {
            return response()->json(['success' => false, 'error' => 'Este turno ya está cerrado.'], 409);
        }

        $montoFinal = round((float) $request->input('monto_final'), 2);

        try {
            $sql = DB::connection();

            $cerrado = $sql->transaction(function () use ($sql, $idTurno, $montoFinal) {
                $abierto = $sql->table('TURNO_CAJA')
                    ->where('id_turno', $idTurno)
                    ->whereNull('fecha_cierre')
                    ->lockForUpdate()
                    ->exists();

                if (! $abierto) {
                    return false;
                }

                $sql->table('TURNO_CAJA')
                    ->where('id_turno', $idTurno)
                    ->update([
                        'fecha_cierre' => now()->toDateTimeString(),
                        'monto_final'  => $montoFinal,
                    ]);

                return true;
            });

            if (! $cerrado) {
                return response()->json(['success' => false, 'error' => 'Este turno ya está cerrado.'], 409);
            }
        } catch (\Throwable $e) {
            Log::error('Error al cerrar turno', ['turno' => $idTurno, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => $this->mensajeSql($e)], 422);
        }

        $diferencia = round($montoFinal - $datos['esperado'], 2);

        BitacoraEvento::registrar('TURNO_CERRADO', 'Turno #' . $idTurno . ' de ' . $datos['cajero'] .
                    ' cerrado. Esperado: ' . $datos['esperado'] .
                    ', contado: ' . $montoFinal . ', diferencia: ' . $diferencia);

        return response()->json([
            'success'    => true,
            'esperado'   => $datos['esperado'],
            'contado'    => $montoFinal,
            'diferencia' => $diferencia,
        ]);
    }

    /** Totales de un turno: ventas, cobros por método y efectivo esperado en caja. */
    private function datosTurno(int $idTurno): ?array
    {
        $sql = DB::connection();

        $turno = $sql->table('TURNO_CAJA as t')
            ->join('EMPLEADO as e', 'e.id_empleado', '=', 't.id_empleado')
            ->where('t.id_turno', $idTurno)
            ->select('t.id_turno', 't.fecha_apertura', 't.fecha_cierre', 't.monto_inicial', 'e.nombre', 'e.apellido')
            ->first();

        if (!$turno) {
            return null;
        }

        $turno->cajero = trim($turno->nombre . ' ' . $turno->apellido);

        $totales = $sql->table('FACTURA')
            ->where('id_turno', $idTurno)
            ->where('estado', 'COBRADA')
            ->selectRaw('COUNT(*) as facturas, COALESCE(SUM(total), 0) as ventas, COALESCE(SUM(vuelto), 0) as vuelto')
            ->first();

        $metodos = $sql->table('PAGO as pg')
            ->join('FACTURA as f', 'f.id_factura', '=', 'pg.id_factura')
            ->join('METODO_PAGO as mp', 'mp.id_metodo_pago', '=', 'pg.id_metodo_pago')
            ->where('f.id_turno', $idTurno)
            ->where('f.estado', 'COBRADA')
            ->groupBy('mp.nombre_metodo')
            ->select('mp.nombre_metodo as nombre', DB::raw('SUM(pg.monto) as total'))
            ->get()
            ->map(fn ($m) => ['nombre' => $m->nombre, 'total' => round((float) $m->total, 2)])
            ->values();

        // Efectivo: métodos cuyo nombre contiene "efectivo"
        $efectivo = round((float) $metodos
            ->filter(fn ($m) => stripos($m['nombre'], 'efectivo') !== false)
            ->sum('total'), 2);

        $vuelto  = round((float) $totales->vuelto, 2);
        $inicial = round((float) $turno->monto_inicial, 2);

        return [
            'id_turno'       => (int) $turno->id_turno,
            'cajero'         => $turno->cajero,
            'apertura'       => Carbon::parse($turno->fecha_apertura)->format('d/m/Y H:i'),
            'cerrado'        => $turno->fecha_cierre !== null,
            'monto_inicial'  => $inicial,
            'facturas'       => (int) $totales->facturas,
            'ventas'         => round((float) $totales->ventas, 2),
            'metodos'        => $metodos,
            'efectivo'       => $efectivo,
            'vuelto'         => $vuelto,
            'esperado'       => round($inicial + $efectivo - $vuelto, 2),
        ];
    }
}
