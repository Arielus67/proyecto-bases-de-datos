{{-- Pie de las páginas comerciales: enlaces internos a todas las páginas públicas --}}
@php
    $marcaPie = \App\Support\Comercial::marca();
    $waPie = \App\Support\Comercial::enlaceWhatsapp(__("¡Hola, equipo de :marca! 👋\nQuiero información del sistema para mi restaurante.", ['marca' => $marcaPie]));
    $correoPie = \App\Support\Comercial::correo();
@endphp
<footer class="pie">
    <div class="contenedor pie__rejilla pie__rejilla--cinco">
        <div class="pie__marca">
            <img class="pie__logo" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="{{ $marcaPie }}" width="131" height="40" loading="lazy">
            <p>{{ __('Software para restaurantes, sodas y cafeterías, hecho en Costa Rica.') }}</p>
        </div>

        <nav class="pie__columna" aria-label="{{ __('Producto') }}">
            <h2>{{ __('Producto') }}</h2>
            <ul>
                <li><a href="{{ route('inicio') }}#sistema">{{ __('El sistema') }}</a></li>
                <li><a href="{{ route('inicio') }}#funciones">{{ __('Funciones') }}</a></li>
                <li><a href="{{ route('inicio') }}#planes">{{ __('Planes y precios') }}</a></li>
                <li><a href="{{ route('inicio') }}#preguntas">{{ __('Preguntas frecuentes') }}</a></li>
                <li><a href="{{ route('blog.indice') }}">{{ __('Blog') }}</a></li>
            </ul>
        </nav>

        <nav class="pie__columna" aria-label="{{ __('Soluciones') }}">
            <h2>{{ __('Soluciones') }}</h2>
            <ul>
                @foreach (config('soluciones.paginas') as $claveSolucion => $solucion)
                    <li><a href="{{ route('soluciones.' . $claveSolucion) }}">{{ __($solucion['menu']) }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="pie__columna pie__columna--contacto">
            <h2>{{ __('Contacto') }}</h2>
            <ul>
                <li><a href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="pie">{{ __('Pedir una demostración') }}</a></li>
                @if ($waPie)<li><a href="{{ $waPie }}" target="_blank" rel="noopener" data-ubicacion="pie">WhatsApp <span class="cifra">{{ \App\Support\Comercial::whatsappVisible() }}</span><span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span></a></li>@endif
                @if ($correoPie)<li><a href="mailto:{{ $correoPie }}" data-ubicacion="pie">{{ $correoPie }}</a></li>@endif
                <li>Costa Rica</li>
            </ul>
        </div>

        <nav class="pie__columna" aria-label="{{ __('Cuenta y legal') }}">
            <h2>{{ __('Cuenta') }}</h2>
            <ul>
                <li><a href="{{ route('login') }}">{{ __('Ingresar') }}</a></li>
                @if ($cliente ?? null)<li><a href="{{ route('mi-plan') }}">{{ __('Mi plan') }}</a></li>@endif
                <li><a href="{{ route('legal.contratacion') }}">{{ __('Condiciones de contratación') }}</a></li>
                <li><a href="{{ route('legal.sitio') }}">{{ __('Aviso de privacidad') }}</a></li>
                @if (\App\Support\Seo::ga4())
                    <li><button type="button" class="pie__enlace-boton" data-preferencias-cookies>{{ __('Preferencias de cookies') }}</button></li>
                @endif
            </ul>
        </nav>
    </div>
    <div class="contenedor pie__base">
        <p>© {{ now()->year }} {{ $marcaPie }}. {{ __('Precios en :moneda más IVA.', ['moneda' => \App\Support\Preferencias::nombreMoneda()]) }}</p>
    </div>
</footer>
