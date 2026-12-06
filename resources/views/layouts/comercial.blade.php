{{-- Plantilla de las páginas comerciales públicas (página inicial, soluciones, blog, demostración).
     Cada vista define $seo (ver comercial/partials/seo) y las secciones «contenido» y, si hace
     falta, «precargas», «scripts» y «despues» (lo que va al final del <body>). --}}
<!DOCTYPE html>
<html lang="{{ \App\Support\Preferencias::ingles() ? 'en' : 'es-CR' }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#FFFFFF">
    @include('comercial.partials.seo')
    <link rel="icon" href="{{ asset('img/marca/arqenta-favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('vendor/fuentes/schibsted-grotesk-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    @yield('precargas')
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}?v={{ @filemtime(public_path('vendor/fuentes/fuentes.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/paginas/inicio.css') }}?v={{ @filemtime(public_path('css/paginas/inicio.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/paginas/comercial.css') }}?v={{ @filemtime(public_path('css/paginas/comercial.css')) }}">
    <script src="{{ asset('js/paginas/inicio.js') }}?v={{ @filemtime(public_path('js/paginas/inicio.js')) }}" defer></script>
    <script src="{{ asset('js/paginas/analitica.js') }}?v={{ @filemtime(public_path('js/paginas/analitica.js')) }}" defer></script>
    @yield('scripts')
</head>

<body class="comercial @yield('clase-cuerpo')">
    <a class="saltar" href="#contenido">{{ __('Saltar al contenido') }}</a>

    @include('comercial.partials.encabezado')

    <main id="contenido">
        @yield('contenido')
    </main>

    @include('comercial.partials.pie')

    @yield('despues')

    @include('comercial.partials.consentimiento')
</body>

</html>
