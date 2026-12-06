{{-- Moneda de los precios de los planes: colones (pago con tarjeta) o dólares (pago con PayPal) --}}
@php($monedaActual = \App\Support\Preferencias::moneda())
<nav class="moneda-selector" aria-label="{{ __('Moneda de los precios') }}">
    @foreach (['CRC' => __('₡ Colones'), 'USD' => __('$ Dólares')] as $codigo => $etiqueta)
        <a href="{{ \App\Support\Preferencias::enlace(['moneda' => $codigo]) }}#planes" @if ($codigo === $monedaActual) aria-current="true" @endif data-evento="cambiar_moneda">{{ $etiqueta }}</a>
    @endforeach
</nav>
