<?php

namespace App\Http\Controllers;

use App\Models\Mesa;
use App\Models\Producto;
use App\Support\ColaCocina;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ControllerCocina extends Controller
{
    public function index(Request $request)
    {
        $comandas = ColaCocina::comandas();

        $idsProductos = $comandas
            ->flatMap(fn ($c) => $c->lineas->pluck('id_producto'))
            ->unique()
            ->values()
            ->all();

        $nombresProductos = empty($idsProductos) ? [] : Producto::whereIn('id_producto', $idsProductos)
            ->pluck('nombre_producto', 'id_producto')
            ->toArray();

        $numerosMesa = Mesa::whereIn('id_mesa', $comandas->pluck('id_mesa')->filter()->unique()->values()->all())
            ->pluck('numero_mesa', 'id_mesa')
            ->toArray();

        $vista = $request->ajax() ? 'cocina.comandas.partials.grid' : 'cocina.comandas.index';

        return view($vista, compact('comandas', 'nombresProductos', 'numerosMesa'));
    }

    /**
     * Avanza el pedido en cocina (ABIERTO -> EN_PREPARACION -> LISTO), refleja el cambio en
     * sus líneas pendientes y guarda el tiempo de espera en TIEMPO_COCINA. Todo en una
     * transacción con el pedido bloqueado (FOR UPDATE): dos cocineros no lo avanzan dos veces.
     */
    public function update(Request $request, string $id)
    {
        $nuevoEstado = $request->input('estado') ?? $request->input('estado_cocina');
        $idPedido = (int) $id;

        // Estados desde los que se permite avanzar a cada estado nuevo
        $origenesPermitidos = [
            'EN_PREPARACION' => ['ABIERTO'],
            'LISTO'          => ['ABIERTO', 'EN_PREPARACION'],
        ];

        if (! isset($origenesPermitidos[$nuevoEstado])) {
            return response()->json(['success' => false, 'message' => 'Estado no válido.'], 422);
        }

        // Estado que se refleja en las líneas del pedido (DETALLE_PEDIDO.estado_cocina)
        $estadoLinea  = $nuevoEstado === 'LISTO' ? 'LISTO' : 'PREPARANDO';
        $lineasOrigen = $nuevoEstado === 'LISTO' ? ColaCocina::LINEAS_PENDIENTES : ['PENDIENTE'];
        $sql = DB::connection();

        try {
            $sql->transaction(function () use ($sql, $idPedido, $nuevoEstado, $origenesPermitidos, $estadoLinea, $lineasOrigen) {
                $pedido = $sql->table('PEDIDO')
                    ->where('id_pedido', $idPedido)
                    ->lockForUpdate()
                    ->first(['estado', 'tipo_servicio']);

                $actual = $pedido?->estado;

                // Venta de mostrador: ya está cobrada; la cocina solo avanza sus líneas
                $mostrador = $pedido && ($pedido->tipo_servicio ?? 'MESA') === 'MOSTRADOR' && $actual === 'FACTURADO';

                if ($mostrador) {
                    $pendientes = $sql->table('DETALLE_PEDIDO')
                        ->where('id_pedido', $idPedido)
                        ->whereIn('estado_cocina', ColaCocina::LINEAS_PENDIENTES)
                        ->get(['estado_cocina']);

                    $actual = $pendientes->isEmpty() ? 'LISTO' : ColaCocina::estadoMostrador($pendientes);
                }

                if (! in_array($actual, $origenesPermitidos[$nuevoEstado], true)) {
                    throw new \DomainException($actual
                        ? 'Este pedido ya está en estado ' . str_replace('_', ' ', $actual) . '. La pantalla se actualizará.'
                        : 'El pedido de esta comanda no existe.');
                }

                $lineas = $sql->table('DETALLE_PEDIDO')
                    ->where('id_pedido', $idPedido)
                    ->whereIn('estado_cocina', $lineasOrigen);

                $envio = (clone $lineas)->min('fecha_envio');
                $ronda = (int) ((clone $lineas)->max('ronda') ?? 1);
                $ahora = now();

                if (! $mostrador) {
                    $sql->table('PEDIDO')
                        ->where('id_pedido', $idPedido)
                        ->update(['estado' => $nuevoEstado]);
                }

                $lineas->update([
                    'estado_cocina'       => $estadoLinea,
                    'fecha_actualizacion' => $ahora->toDateTimeString(),
                ]);

                // Rendimiento de cocina: minutos desde que se envió la ronda pendiente más antigua
                $sql->table('TIEMPO_COCINA')->insert([
                    'id_pedido'      => $idPedido,
                    'ronda'          => max(1, $ronda),
                    'etapa'          => $nuevoEstado,
                    'minutos_espera' => $envio ? max(0, (int) Carbon::parse($envio)->diffInMinutes($ahora)) : 0,
                    'id_empleado'    => auth()->id(),
                    'fecha_hora'     => $ahora->toDateTimeString(),
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        } catch (\Throwable $e) {
            report($e);
            Log::error('Error al actualizar cocina', ['pedido' => $idPedido, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $this->mensajeSql($e)], 500);
        }

        return response()->json(['success' => true, 'message' => 'Estado de cocina actualizado correctamente']);
    }
}
