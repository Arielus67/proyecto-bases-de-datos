<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cola de la pantalla de cocina. Antes eran documentos "comanda" en MongoDB; ahora se
 * arma directamente desde MySQL, la única fuente de verdad: cada pedido ABIERTO o
 * EN_PREPARACION con líneas que cocina aún no terminó (PENDIENTE / PREPARANDO) es una
 * comanda. Así ya no pueden existir comandas fantasma ni pedidos sin comanda.
 */
final class ColaCocina
{
    public const ESTADOS_COCINA = ['ABIERTO', 'EN_PREPARACION'];

    public const LINEAS_PENDIENTES = ['PENDIENTE', 'PREPARANDO'];

    /**
     * @return Collection<int, object{id: int, id_pedido: int, id_mesa: int, estado: string,
     *         created_at: Carbon, ronda_at: Carbon, lineas: Collection}>
     */
    public static function comandas(): Collection
    {
        $bd = DB::connection();

        // Las ventas de mostrador ya están cobradas (FACTURADO) cuando llegan a la cocina
        $pedidos = $bd->table('PEDIDO')
            ->where(fn ($q) => $q->whereIn('estado', self::ESTADOS_COCINA)
                ->orWhere(fn ($m) => $m->where('tipo_servicio', 'MOSTRADOR')
                    ->where('estado', 'FACTURADO')
                    ->where('fecha_hora', '>=', now()->subHours(12)->toDateTimeString())))
            ->orderBy('fecha_hora')
            ->orderBy('id_pedido')
            ->get(['id_pedido', 'id_mesa', 'estado', 'fecha_hora', 'tipo_servicio', 'nombre_cliente']);

        if ($pedidos->isEmpty()) {
            return collect();
        }

        $lineas = $bd->table('DETALLE_PEDIDO')
            ->whereIn('id_pedido', $pedidos->pluck('id_pedido'))
            ->whereIn('estado_cocina', self::LINEAS_PENDIENTES)
            ->orderBy('ronda')
            ->orderBy('num_linea')
            ->get(['id_pedido', 'num_linea', 'id_producto', 'cantidad', 'notas', 'ronda', 'fecha_envio', 'estado_cocina'])
            ->groupBy('id_pedido');

        return $pedidos
            ->filter(fn ($p) => isset($lineas[$p->id_pedido]))
            ->map(function ($p) use ($lineas) {
                $suyas = $lineas[$p->id_pedido];

                $mostrador = ($p->tipo_servicio ?? 'MESA') === 'MOSTRADOR';

                return (object) [
                    'id'         => (int) $p->id_pedido,
                    'id_pedido'  => (int) $p->id_pedido,
                    'id_mesa'    => $p->id_mesa !== null ? (int) $p->id_mesa : null,
                    'mostrador'  => $mostrador,
                    'cliente'    => $p->nombre_cliente ?? null,
                    // Un pedido de mostrador no cambia de estado en cocina: el estado sale de sus líneas
                    'estado'     => $mostrador ? self::estadoMostrador($suyas) : $p->estado,
                    'created_at' => Carbon::parse($p->fecha_hora),
                    // Hora en que se envió la ronda pendiente más antigua (el tiempo de espera es real)
                    'ronda_at'   => Carbon::parse($suyas->min('fecha_envio') ?? $p->fecha_hora),
                    'lineas'     => $suyas->map(fn ($d) => [
                        'num_linea'   => (int) $d->num_linea,
                        'id_producto' => (int) $d->id_producto,
                        'cantidad'    => (int) $d->cantidad,
                        'notas'       => $d->notas ?? '',
                        'ronda'       => (int) $d->ronda,
                    ])->values(),
                ];
            })
            ->values();
    }

    /** ABIERTO si la cocina no ha empezado ninguna línea; EN_PREPARACION si ya empezó. */
    public static function estadoMostrador(Collection $lineas): string
    {
        return $lineas->contains(fn ($l) => ($l->estado_cocina ?? 'PENDIENTE') === 'PREPARANDO') ? 'EN_PREPARACION' : 'ABIERTO';
    }
}
