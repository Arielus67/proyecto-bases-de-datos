{{-- Pasos numerados: $pasos = [[título, texto], ...] (mismo estilo que «Le ayudamos a arrancar») --}}
<ol class="pasos">
    @foreach ($pasos as $i => [$tituloPaso, $textoPaso])
        <li class="paso">
            <span class="paso__numero cifra" aria-hidden="true">{{ $i + 1 }}</span>
            <div>
                <h3>{{ __($tituloPaso) }}</h3>
                <p>{{ __($textoPaso) }}</p>
            </div>
        </li>
    @endforeach
</ol>
