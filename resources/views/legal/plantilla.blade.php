<!DOCTYPE html>
<html lang="{{ \App\Support\Preferencias::ingles() ? 'en' : 'es' }}">

<head>
    @include('layouts.partials.head')
    <link rel="stylesheet" href="{{ asset('css/paginas/legal.css') }}?v={{ @filemtime(public_path('css/paginas/legal.css')) }}">
</head>

<body>
    <main class="legal">
        @can('empresa.configurar')
            <p class="legal__borrador" role="note">
                <strong>{{ __('Solo lo ven los administradores:') }}</strong> {{ __('este texto es una plantilla. Complete los datos en') }}
                <a href="{{ route('admin.empresa.edit') }}">{{ __('Administración → Empresa') }}</a> {{ __('y revíselo con un abogado antes de publicarlo.') }}
            </p>
        @endcan

        @yield('contenido')

        <a class="legal__volver" href="@yield('volver', route('login'))">← {{ __('Volver') }}</a>
        <p><x-marca-sistema /></p>
    </main>
</body>

</html>
