<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#FFFFFF">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · {{ $marca }}</title>
    <link rel="icon" href="{{ asset('img/marca/arqenta-favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('vendor/fuentes/schibsted-grotesk-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}?v={{ @filemtime(public_path('vendor/fuentes/fuentes.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/paginas/inicio.css') }}?v={{ @filemtime(public_path('css/paginas/inicio.css')) }}">
    <script src="{{ asset('js/paginas/pago.js') }}?v={{ @filemtime(public_path('js/paginas/pago.js')) }}" defer></script>
    @stack('scripts')
</head>

<body class="comercial comercial--tramite">
    <a class="saltar" href="#contenido">{{ __('Saltar al contenido') }}</a>

    <header class="encabezado encabezado--tramite">
        <div class="contenedor encabezado__fila">
            <a class="logo" href="{{ route('inicio') }}" aria-label="{{ __(':marca, inicio', ['marca' => $marca]) }}">
                <img class="logo__imagen" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="" width="157" height="48">
            </a>
            @hasSection('volver')
                @yield('volver')
            @else
                <a class="enlace-volver" href="{{ route('inicio', ['planes' => 1]) }}#planes">{{ __('Volver a los planes') }}</a>
            @endif
        </div>
    </header>

    <main id="contenido" class="tramite">
        @yield('contenido')
    </main>

    <footer class="pie pie--tramite">
        <div class="contenedor pie__fila">
            <p>© {{ now()->year }} {{ $marca }}</p>
            <nav aria-label="{{ __('Legal') }}">
                <a href="{{ route('legal.contratacion') }}">{{ __('Condiciones de contratación') }}</a>
                <a href="{{ route('legal.privacidad') }}">{{ __('Privacidad') }}</a>
            </nav>
        </div>
    </footer>
</body>

</html>
