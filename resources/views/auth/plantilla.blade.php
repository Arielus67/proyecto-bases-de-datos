{{-- Plantilla de las pantallas de acceso secundarias (recuperar contraseña, verificación en dos
     pasos, seguridad de la cuenta) con la marca del login --}}
@php
    $palabras = preg_split('/\s+/', trim(config('app.name')));
    $destacada = array_pop($palabras);
    $previo = implode(' ', $palabras);
    $logoEmpresa = \App\Support\Empresa::logoUrl();
@endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Preferencias::ingles() ? 'en' : 'es' }}">

<head>
    @include('layouts.partials.head')
    <link rel="stylesheet" href="{{ asset('css/modulos/login.css') }}">
    @stack('css')
</head>

<body class="acceso">
    <main class="acceso__lienzo">
        <div class="impresora" aria-hidden="true"></div>
        <section class="comanda" aria-labelledby="titulo-acceso">
            <header class="comanda__cabeza" aria-label="{{ config('app.name') }}">
                <img class="comanda__logo" src="{{ $logoEmpresa ?? asset('img/marca/emblema.svg') }}" alt="" width="48" height="48">
                <p class="comanda__casa" aria-hidden="true">
                    @if ($previo !== '')<span>{{ $previo }}</span> @endif<strong>{{ $destacada }}</strong>
                </p>
            </header>

            <div class="comanda__corte" aria-hidden="true"></div>

            @if ($errors->any())
                <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
            @elseif (session('error'))
                <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ session('error') }}</span></div>
            @endif
            @if (session('success'))
                <div class="mensaje mensaje--exito" role="status"><i class="ti ti-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
            @endif

            @yield('contenido')

            <div class="comanda__corte" aria-hidden="true"></div>

            <p class="comanda__pie">
                @hasSection('volver')
                    @yield('volver')
                @else
                    <a class="enlace acceso__volver" href="{{ route('login') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('Volver a iniciar sesión') }}</a>
                @endif
            </p>
        </section>

        <footer class="acceso__pie">
            <x-marca-sistema class="acceso__firma" />
        </footer>
    </main>

    <script src="{{ asset('js/sistema/validacion.js') }}?v={{ @filemtime(public_path('js/sistema/validacion.js')) }}"></script>
</body>

</html>
