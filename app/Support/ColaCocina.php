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

        $pedidos = $bd->table('PEDIDO')
            ->whereIn('estado', self::ESTADOS_COCINA)
            ->orderBy('fecha_hora')
            ->orderBy('id_pedido')
            ->get(['id_pedido', 'id_mesa', 'estado', 'fecha_hora']);

        if ($pedidos->isEmpty()) {
            return collect();
        }

        $lineas = $bd->table('DETALLE_PEDIDO')
            ->whereIn('id_pedido', $pedidos->pluck('id_pedido'))
            ->whereIn('estado_cocina', self::LINEAS_PENDIENTES)
            ->orderBy('ronda')
            ->orderBy('num_linea')
            ->get(['id_pedido', 'num_linea', 'id_producto', 'cantidad', 'notas', 'ronda', 'fecha_envio'])
            ->groupBy('id_pedido');

        return $pedidos
            ->filter(fn ($p) => isset($lineas[$p->id_pedido]))
            ->map(function ($p) use ($lineas) {
                $suyas = $lineas[$p->id_pedido];

                return (object) [
                    'id'         => (int) $p->id_pedido,
                    'id_pedido'  => (int) $p->id_pedido,
                    'id_mesa'    => (int) $p->id_mesa,
                    'estado'     => $p->estado,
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
}
