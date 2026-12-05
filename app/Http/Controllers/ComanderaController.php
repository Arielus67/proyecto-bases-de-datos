<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Support\Modalidad;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Comandera: para cocinas y bares sin pantalla táctil. Esta página queda abierta en el equipo
 * que tiene la impresora de tickets y cada pedido nuevo sale impreso solo: una comanda por
 * pedido, ronda y estación (la cola COMANDA_IMPRESION la llena un trigger de DETALLE_PEDIDO).
 *
 * Al imprimir por primera vez, las líneas de esa comanda pasan a PREPARANDO y el pedido a
 * EN_PREPARACION; el mesero lo marca entregado y la caja lo cobra cuando el cliente pida la cuenta.
 */
class ComanderaController extends Controller
{
    /** Comandas más viejas que esto no se imprimen solas (la impresora estuvo apagada): se piden a mano. */
    private const MINUTOS_AUTOMATICA = 60;

    public function index(Request $request)
    {
        $activa = Modalidad::conComandera();

        if ($request->ajax()) {
            return response()->json([
                'activa' => $activa,
                'pendientes' => $activa ? $this->comandas(pendientes: true) : [],
                'recientes' => $this->comandas(pendientes: false),
                'hora' => now()->format('H:i:s'),
            ])->header('Cache-Control', 'no-store');
        }

        return view('cocina.comandera.index', [
            'activa' => $activa,
            'estaciones' => DB::connection()->table('ESTACION')->orderBy('nombre_estacion')->get(['id_estacion', 'nombre_estacion']),
        ]);
    }

    /** La comanda salió por la impresora (o se reimprimió). */
    public function impresa(string $id)
    {
        $idComanda = (int) $id;
        $sql = DB::connection();

        try {
            $primera = $sql->transaction(function () use ($sql, $idComanda) {
                $comanda = $sql->table('COMANDA_IMPRESION')->where('id_comanda', $idComanda)->lockForUpdate()->first();

                if (! $comanda) {
                    throw new \DomainException('Esa comanda no existe.');
                }

                $ahora = now()->toDateTimeString();
                $primera = $comanda->fecha_impresion === null;

                $sql->table('COMANDA_IMPRESION')->where('id_comanda', $idComanda)->update([
                    'fecha_impresion' => $comanda->fecha_impresion ?? $ahora,
                    'impresiones' => (int) $comanda->impresiones + 1,
                ]);

                if (! $primera) {
                    return false;
                }

                // La cocina ya tiene el papel: esas líneas están en preparación
                $lineas = $this->lineasDe($comanda)->where('estado_cocina', 'PENDIENTE')->pluck('num_linea')->all();

                if ($lineas !== []) {
                    $sql->table('DETALLE_PEDIDO')
                        ->where('id_pedido', $comanda->id_pedido)
                        ->whereIn('num_linea', $lineas)
                        ->update(['estado_cocina' => 'PREPARANDO', 'fecha_actualizacion' => $ahora]);

                    $sql->table('PEDIDO')
                        ->where('id_pedido', $comanda->id_pedido)
                        ->where('estado', 'ABIERTO')
                        ->update(['estado' => 'EN_PREPARACION']);
                }

                return true;
            });
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 404);
        } catch (\Throwable $e) {
            Log::error('Comandera: no se pudo marcar la comanda', ['comanda' => $idComanda, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => $this->mensajeSql($e)], 422);
        }

        if (! $primera) {
            BitacoraEvento::registrar('COMANDA_REIMPRESA', 'Comanda #' . $idComanda . ' reimpresa');
        }

        return response()->json(['success' => true]);
    }

    /**
     * Comandas listas para imprimir (pendientes) o impresas en las últimas 3 horas (para reimprimir),
     * con todo lo que lleva el papel.
     */
    private function comandas(bool $pendientes): array
    {
        $sql = DB::connection();

        $filas = $sql->table('COMANDA_IMPRESION as c')
            ->join('PEDIDO as p', 'p.id_pedido', '=', 'c.id_pedido')
            ->join('ESTACION as e', 'e.id_estacion', '=', 'c.id_estacion')
            ->leftJoin('MESA as m', 'm.id_mesa', '=', 'p.id_mesa')
            ->leftJoin('EMPLEADO as emp', 'emp.id_empleado', '=', 'p.id_empleado')
            ->where('p.estado', '<>', 'ANULADO')
            ->when($pendientes,
                fn ($q) => $q->whereNull('c.fecha_impresion')->where('c.fecha_creacion', '>=', now()->subDay()->toDateTimeString())->orderBy('c.fecha_creacion')->orderBy('c.id_comanda'),
                fn ($q) => $q->whereNotNull('c.fecha_impresion')->where('c.fecha_impresion', '>=', now()->subHours(3)->toDateTimeString())->orderByDesc('c.fecha_impresion')->limit(30))
            ->get([
                'c.id_comanda', 'c.id_pedido', 'c.ronda', 'c.id_estacion', 'c.fecha_creacion', 'c.fecha_impresion', 'c.impresiones',
                'e.nombre_estacion', 'm.numero_mesa', 'p.tipo_servicio', 'p.nombre_cliente', 'p.observaciones',
                'emp.nombre as empleado_nombre', 'emp.apellido as empleado_apellido',
            ]);

        return $filas->map(function ($c) {
            $creada = Carbon::parse($c->fecha_creacion);
            $mostrador = $c->tipo_servicio === 'MOSTRADOR';

            return [
                'id' => (int) $c->id_comanda,
                'pedido' => (int) $c->id_pedido,
                'ronda' => (int) $c->ronda,
                'estacion' => (int) $c->id_estacion,
                'nombre_estacion' => $c->nombre_estacion,
                'lugar' => $mostrador ? 'PARA LLEVAR' : 'MESA ' . $c->numero_mesa,
                'orden' => $mostrador ? VentaRapidaController::numeroOrden((int) $c->id_pedido) : null,
                'cliente' => $c->nombre_cliente,
                'atiende' => trim(($c->empleado_nombre ?? '') . ' ' . ($c->empleado_apellido ?? '')),
                'observaciones' => $c->observaciones,
                'hora' => $creada->format('H:i'),
                'impresa' => $c->fecha_impresion ? Carbon::parse($c->fecha_impresion)->format('H:i') : null,
                'impresiones' => (int) $c->impresiones,
                'antigua' => $creada->diffInMinutes(now()) > self::MINUTOS_AUTOMATICA,
                'lineas' => $this->lineasDe($c)
                    ->where('estado_cocina', '<>', 'CANCELADO')
                    ->map(fn ($l) => ['cantidad' => (int) $l->cantidad, 'nombre' => $l->nombre_producto, 'nota' => $l->notas])
                    ->values()
                    ->all(),
            ];
        })->filter(fn ($c) => $c['lineas'] !== [])->values()->all();
    }

    /** Líneas del pedido que pertenecen a la ronda y la estación de la comanda. */
    private function lineasDe(object $comanda): Collection
    {
        return DB::connection()->table('DETALLE_PEDIDO as d')
            ->join('PRODUCTO as pr', 'pr.id_producto', '=', 'd.id_producto')
            ->where('d.id_pedido', $comanda->id_pedido)
            ->where('d.ronda', $comanda->ronda)
            ->where('pr.id_estacion', $comanda->id_estacion)
            ->orderBy('d.num_linea')
            ->get(['d.num_linea', 'd.cantidad', 'd.notas', 'd.estado_cocina', 'pr.nombre_producto']);
    }
}
