@forelse ($pedidos as $p)
    <button type="button" class="pedido-card" data-id="{{ $p->id_pedido }}">
        <div class="pedido-top">
            <i class="ti ti-receipt-2"></i>
            <span class="pedido-estado">{{ str_replace('_', ' ', $p->estado) }}</span>
        </div>
        <h3 class="pedido-mesa">{{ \App\Support\Modalidad::lugar($p->numero_mesa !== null ? (int) $p->numero_mesa : null, $p->tipo_servicio ?? null, $p->nombre_cliente ?? null) }}</h3>
        <p class="pedido-info">{{ $p->zona ?? 'Para llevar' }} · Pedido #{{ $p->id_pedido }}</p>
        <p class="pedido-total num">@colones((float) $p->subtotal)</p>
    </button>
@empty
    <div class="caja-vacio">
        <i class="ti ti-cash-off"></i>
        <p class="caja-vacio-titulo">No hay pedidos pendientes de cobro</p>
        <p>{{ \App\Support\Modalidad::conPantalla() ? 'Los pedidos aparecen aquí cuando cocina los marca como listos.' : 'Los pedidos de las mesas aparecen aquí en cuanto el mesero los envía.' }}</p>
    </div>
@endforelse

<script type="application/json" id="caja-datos">@json((object) $pedidosJs)</script>
