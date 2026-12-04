{{-- Pie de las páginas comerciales: enlaces internos a todas las páginas públicas --}}
@php
    $marcaPie = \App\Support\Comercial::marca();
    $waPie = \App\Support\Comercial::enlaceWhatsapp("¡Hola, equipo de {$marcaPie}! 👋\nQuiero información del sistema para mi restaurante.");
    $correoPie = \App\Support\Comercial::correo();
@endphp
<footer class="pie">
    <div class="contenedor pie__rejilla pie__rejilla--cinco">
        <div class="pie__marca">
            <img class="pie__logo" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="{{ $marcaPie }}" width="131" height="40" loading="lazy">
            <p>Software para restaurantes, sodas y cafeterías, hecho en Costa Rica.</p>
        </div>

        <nav class="pie__columna" aria-label="Producto">
            <h2>Producto</h2>
            <ul>
                <li><a href="{{ route('inicio') }}#sistema">El sistema</a></li>
                <li><a href="{{ route('inicio') }}#funciones">Funciones</a></li>
                <li><a href="{{ route('inicio') }}#planes">Planes y precios</a></li>
                <li><a href="{{ route('inicio') }}#preguntas">Preguntas frecuentes</a></li>
                <li><a href="{{ route('blog.indice') }}">Blog</a></li>
            </ul>
        </nav>

        <nav class="pie__columna" aria-label="Soluciones">
            <h2>Soluciones</h2>
            <ul>
                @foreach (config('soluciones.paginas') as $claveSolucion => $solucion)
                    <li><a href="{{ route('soluciones.' . $claveSolucion) }}">{{ $solucion['menu'] }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="pie__columna pie__columna--contacto">
            <h2>Contacto</h2>
            <ul>
                <li><a href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="pie">Pedir una demostración</a></li>
                @if ($waPie)<li><a href="{{ $waPie }}" target="_blank" rel="noopener" data-ubicacion="pie">WhatsApp <span class="cifra">{{ \App\Support\Comercial::whatsappVisible() }}</span><span class="solo-lectores"> (se abre en otra pestaña)</span></a></li>@endif
                @if ($correoPie)<li><a href="mailto:{{ $correoPie }}" data-ubicacion="pie">{{ $correoPie }}</a></li>@endif
                <li>Costa Rica</li>
            </ul>
        </div>

        <nav class="pie__columna" aria-label="Cuenta y legal">
            <h2>Cuenta</h2>
            <ul>
                <li><a href="{{ route('login') }}">Ingresar</a></li>
                @if ($cliente ?? null)<li><a href="{{ route('mi-plan') }}">Mi plan</a></li>@endif
                <li><a href="{{ route('legal.contratacion') }}">Condiciones de contratación</a></li>
                <li><a href="{{ route('legal.sitio') }}">Aviso de privacidad</a></li>
                @if (\App\Support\Seo::ga4())
                    <li><button type="button" class="pie__enlace-boton" data-preferencias-cookies>Preferencias de cookies</button></li>
                @endif
            </ul>
        </nav>
    </div>
    <div class="contenedor pie__base">
        <p>© {{ now()->year }} {{ $marcaPie }}. Precios en {{ \App\Support\Formato::nombreMoneda() }} más IVA.</p>
    </div>
</footer>
