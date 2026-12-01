<!DOCTYPE html>
<html lang="es">

<head>
    @include('layouts.partials.head')
    <style>
        body { margin: 0; background: #f7f4ee; color: #1f2933; font-family: 'DM Sans', system-ui, sans-serif; line-height: 1.65; }
        .legal { max-width: 46rem; margin: 0 auto; padding: 2.5rem 1.25rem 4rem; }
        .legal h1 { font-size: 1.75rem; line-height: 1.25; margin: 0 0 .25rem; color: #1f3d2b; }
        .legal h2 { font-size: 1.1rem; margin: 2rem 0 .5rem; color: #1f3d2b; }
        .legal .legal__fecha { color: #6b7280; font-size: .875rem; margin: 0 0 1.5rem; }
        .legal .legal__borrador { padding: .75rem 1rem; border: 1px solid #f0c36d; border-radius: .5rem; background: #fff8e6; color: #7a4f00; font-size: .875rem; }
        .legal a { color: #1f5130; }
        .legal__volver { display: inline-block; margin-top: 2rem; }
    </style>
</head>

<body>
    <main class="legal">
        @can('empresa.configurar')
            <p class="legal__borrador" role="note">
                <strong>Solo lo ven los administradores:</strong> este texto es una plantilla. Complete los datos en
                <a href="{{ route('admin.empresa.edit') }}">Administración → Empresa</a> y revíselo con un abogado antes de publicarlo.
            </p>
        @endcan

        @yield('contenido')

        <a class="legal__volver" href="{{ route('login') }}">← Volver</a>
        <p><x-marca-sistema /></p>
    </main>
</body>

</html>
