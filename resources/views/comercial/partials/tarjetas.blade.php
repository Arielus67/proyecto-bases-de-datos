{{-- Rejilla de beneficios: $tarjetas = [[icono, título, texto], ...] (íconos de inicio/icono) --}}
<ul class="tarjetas">
    @foreach ($tarjetas as [$iconoTarjeta, $tituloTarjeta, $textoTarjeta])
        <li class="tarjeta">
            <span class="tarjeta__icono">@include('inicio.icono', ['n' => $iconoTarjeta])</span>
            <h3>{{ __($tituloTarjeta) }}</h3>
            <p>{{ __($textoTarjeta) }}</p>
        </li>
    @endforeach
</ul>
