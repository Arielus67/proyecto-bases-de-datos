{{-- Páginas de error propias: nunca muestran trazas, rutas ni datos internos --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}">
    <link rel="stylesheet" href="{{ asset('css/paginas/error.css') }}?v={{ @filemtime(public_path('css/paginas/error.css')) }}">
</head>
<body>
    <main>
        <p class="codigo">Error @yield('codigo')</p>
        <h1>@yield('titulo')</h1>
        <p>@yield('mensaje')</p>
        <a href="{{ url('/') }}">Volver al inicio</a>
        @if (config('restaurante.marca.nombre'))<p class="firma">{{ config('restaurante.marca.nombre') }}</p>@endif
    </main>
</body>
</html>
