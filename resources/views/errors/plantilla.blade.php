{{-- Páginas de error propias: nunca muestran trazas, rutas ni datos internos --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f7f4ee; color: #1f2933; font-family: 'DM Sans', system-ui, sans-serif; }
        main { max-width: 32rem; padding: 2rem 1.5rem; text-align: center; }
        .codigo { font-size: .875rem; font-weight: 600; letter-spacing: .08em; color: #8a6d1d; text-transform: uppercase; }
        h1 { margin: .5rem 0; font-size: 1.75rem; color: #1f3d2b; }
        p { line-height: 1.6; color: #4b5563; }
        a { display: inline-block; margin-top: 1rem; padding: .625rem 1.25rem; border-radius: .5rem; background: #1f3d2b; color: #fff; text-decoration: none; font-weight: 600; }
        a:focus-visible { outline: 3px solid #c9a227; outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <p class="codigo">Error @yield('codigo')</p>
        <h1>@yield('titulo')</h1>
        <p>@yield('mensaje')</p>
        <a href="{{ url('/') }}">Volver al inicio</a>
        @if (config('restaurante.marca.nombre'))<p style="margin-top:2rem;font-size:.75rem;color:#9ca3af;">{{ config('restaurante.marca.nombre') }}</p>@endif
    </main>
</body>
</html>
