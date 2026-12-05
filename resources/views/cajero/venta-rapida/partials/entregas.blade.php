{{-- Ventas de mostrador que la cocina prepara o ya dejó listas (se actualiza por sondeo) --}}
@if (count($entregas) > 0)
    <h2 class="vr-entregas__titulo"><i class="ti ti-bell-ringing" aria-hidden="true"></i> Pedidos para llevar</h2>
    <ul class="vr-entregas__lista">
        @foreach ($entregas as $e)
            <li class="vr-entrega {{ $e->listo ? 'vr-entrega--lista' : '' }}">
                <div class="vr-entrega__cabeza">
                    <strong class="num">#{{ $e->orden }}</strong>
                    @if ($e->nombre)<span>{{ $e->nombre }}</span>@endif
                    <span class="vr-entrega__estado">{{ $e->listo ? 'Listo' : 'En cocina' }}</span>
                </div>
                <p class="vr-entrega__detalle">{{ $e->lineas->map(fn ($l) => $l->cantidad . ' × ' . $l->nombre_producto)->implode(', ') }}</p>
                <button type="button" class="vr-entrega__boton" data-entregar="{{ $e->id_pedido }}">
                    <i class="ti ti-check" aria-hidden="true"></i> Entregado
                </button>
            </li>
        @endforeach
    </ul>
@endif
