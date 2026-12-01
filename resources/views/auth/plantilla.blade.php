{{-- Plantilla de las pantallas de acceso secundarias (recuperar contraseña) con la marca del login --}}
@php
    $palabras = preg_split('/\s+/', trim(config('app.name')));
    $destacada = array_pop($palabras);
    $previo = implode(' ', $palabras);
    $logoEmpresa = \App\Support\Empresa::logoUrl();
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    @include('layouts.partials.head')
    <link rel="stylesheet" href="{{ asset('css/modulos/login.css') }}">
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
                    @endif

                    @yield('contenido')

                    <a class="enlace acceso__volver" href="{{ route('login') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Volver a iniciar sesión</a>
                    <x-marca-sistema class="acceso__firma" />
                </div>
            </section>

            <aside class="acceso__foto" aria-hidden="true">
                <img src="{{ asset('img/acceso/platillo.jpg') }}" alt="" width="1400" height="934">
            </aside>
        </div>
    </main>
</body>

</html>
