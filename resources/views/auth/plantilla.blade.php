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
        <div class="acceso__tarjeta">
            <section class="acceso__panel" aria-labelledby="titulo-acceso">
                <header class="marca" aria-label="{{ config('app.name') }}">
                    <img class="marca__sello" src="{{ $logoEmpresa ?? asset('img/marca/emblema.svg') }}" alt="" width="54" height="54">
                    <span class="marca__texto" aria-hidden="true">
                        @if ($previo !== '')<span class="marca__previo">{{ $previo }}</span>@endif
                        <strong>{{ $destacada }}</strong>
                    </span>
                </header>

                <div class="acceso__contenido">
                    @if ($errors->any())
                        <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle"></i><span>{{ $errors->first() }}</span></div>
                    @elseif (session('error'))
                        <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle"></i><span>{{ session('error') }}</span></div>
                    @endif
                    @if (session('success'))
                        <div class="mensaje mensaje--exito" role="status"><i class="ti ti-circle-check"></i><span>{{ session('success') }}</span></div>
                    @endif

                    @yield('contenido')

                    @hasSection('volver')
                        @yield('volver')
                    @else
                        <a class="enlace acceso__volver" href="{{ route('login') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('Volver a iniciar sesión') }}</a>
                    @endif
                    <x-marca-sistema class="acceso__firma" />
                </div>
            </section>

            <aside class="acceso__foto" aria-hidden="true">
                <img src="{{ asset('img/acceso/platillo.jpg') }}" alt="" width="1400" height="934">
            </aside>
        </div>
    </main>

    <script src="{{ asset('js/sistema/validacion.js') }}?v={{ @filemtime(public_path('js/sistema/validacion.js')) }}"></script>
</body>

</html>
