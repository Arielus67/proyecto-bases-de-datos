<!DOCTYPE html>
<html lang="es">

<head>
    @include('layouts.partials.head')
    <link rel="stylesheet" href="{{ asset('css/paginas/legal.css') }}?v={{ @filemtime(public_path('css/paginas/legal.css')) }}">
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

        <a class="legal__volver" href="@yield('volver', route('login'))">← Volver</a>
        <p><x-marca-sistema /></p>
    </main>
</body>

</html>
