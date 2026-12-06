@php
    // La marca sale de Administración → Empresa: la última palabra va destacada
    $palabras = preg_split('/\s+/', trim(config('app.name')));
    $destacada = array_pop($palabras);
    $previo = implode(' ', $palabras);
    $logoEmpresa = \App\Support\Empresa::logoUrl();
@endphp
<!DOCTYPE html>
<html lang="{{ \App\Support\Preferencias::ingles() ? 'en' : 'es' }}">

<head>
    @section('titulo', __('Iniciar sesión'))
    @include('layouts.partials.head')
    <link rel="stylesheet" href="{{ asset('css/modulos/login.css') }}">
</head>

<body class="acceso">
    {{-- La comanda: un tiquete que sale de la ranura de la impresora sobre el verde de la casa --}}
    <main class="acceso__lienzo">
        <div class="impresora" aria-hidden="true"></div>
        <section class="comanda" aria-labelledby="titulo-acceso">
            <header class="comanda__cabeza" aria-label="{{ config('app.name') }}">
                <img class="comanda__logo" src="{{ $logoEmpresa ?? asset('img/marca/emblema.svg') }}" alt="" width="48" height="48">
                <p class="comanda__casa" aria-hidden="true">
                    @if ($previo !== '')<span>{{ $previo }}</span> @endif<strong>{{ $destacada }}</strong>
                </p>
                <p class="comanda__linea">
                    <span>{{ __('Restaurante') }}</span>
                    <time datetime="{{ now()->toIso8601String() }}">{{ now()->locale(app()->getLocale())->translatedFormat(__('d/m/Y · g:i a')) }}</time>
                </p>
            </header>

            <div class="comanda__corte" aria-hidden="true"></div>

            <h1 class="comanda__titulo" id="titulo-acceso">{{ __('Iniciar sesión') }}</h1>
            <p class="comanda__nota">{{ __('Entra con el correo y la contraseña de tu cuenta del restaurante.') }}</p>

            @if (session('success'))
                <div class="mensaje mensaje--exito" role="status"><i class="ti ti-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
            @endif
            @if (session('error'))
                <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ session('error') }}</span></div>
            @endif
            @if ($errors->any())
                <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" class="ingreso" id="formulario-acceso" novalidate>
                @csrf

                <div class="dato">
                    <label for="correo">{{ __('Correo electrónico') }}</label>
                    <div class="dato__control">
                        <input id="correo" name="correo" type="email" value="{{ old('correo') }}" required autofocus
                            autocomplete="username" maxlength="100" placeholder="nombre@restaurante.cr">
                    </div>
                </div>

                <div class="dato">
                    <label for="contrasena">{{ __('Contraseña') }}</label>
                    <div class="dato__control">
                        <input id="contrasena" name="contrasena" type="password" required autocomplete="current-password"
                            maxlength="100" placeholder="{{ __('Tu contraseña') }}">
                        <button type="button" class="dato__ver" id="ver-contrasena" aria-label="{{ __('Mostrar contraseña') }}" aria-pressed="false">
                            <i class="ti ti-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <label class="recordar" title="{{ __('Guarda tu correo en este dispositivo') }}">
                    <input type="checkbox" id="recordarme">
                    <span class="recordar__marca" aria-hidden="true"><i class="ti ti-check"></i></span>
                    {{ __('Recordarme en este dispositivo') }}
                </label>

                <button type="submit" class="boton boton--primario" id="boton-acceso">
                    <span>{{ __('Entrar') }}</span>
                    <i class="ti ti-arrow-right" aria-hidden="true"></i>
                </button>
            </form>

            <div class="aviso" id="aviso-acceso" role="status" aria-live="polite" hidden>
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                <p id="aviso-texto"></p>
                <button type="button" class="aviso__cerrar" id="aviso-cerrar" aria-label="{{ __('Cerrar aviso') }}"><i class="ti ti-x" aria-hidden="true"></i></button>
            </div>

            <div class="comanda__corte" aria-hidden="true"></div>

            <p class="comanda__pie"><a class="enlace" href="{{ route('contrasena.solicitar') }}">{{ __('¿Olvidaste tu contraseña?') }}</a></p>

            <div class="instalar-app">
                <button type="button" class="instalar-app__boton" data-instalar-app hidden>
                    <i class="ti ti-device-mobile-down" aria-hidden="true"></i>
                    {{ __('Instalar la aplicación en este dispositivo') }}
                </button>
                <p class="instalar-app__ios" data-instalar-ios hidden>
                    <i class="ti ti-share-2" aria-hidden="true"></i>
                    <span>{{ __('Para instalarla en este iPhone o iPad, toque') }} <strong>{{ __('Compartir') }}</strong> {{ __('en Safari y luego') }} <strong>{{ __('Agregar a pantalla de inicio') }}</strong>.</span>
                </p>
            </div>
        </section>

        <footer class="acceso__pie">
            <p class="acceso__legal">
                {{ __('Al iniciar sesión aceptas los') }} <a href="{{ route('legal.terminos') }}">{{ __('Términos de uso') }}</a> {{ __('y la') }} <a href="{{ route('legal.privacidad') }}">{{ __('Política de privacidad') }}</a> {{ __('de :marca.', ['marca' => config('app.name')]) }}
                {{ __('Por seguridad, tras 5 intentos fallidos el acceso se bloquea un minuto.') }}
            </p>
            <x-marca-sistema class="acceso__firma" />
        </footer>
    </main>

    <script src="{{ asset('js/sistema/validacion.js') }}?v={{ @filemtime(public_path('js/sistema/validacion.js')) }}"></script>
    <script src="{{ asset('js/sistema/app.js') }}"></script>
    <script src="{{ asset('js/modulos/login.js') }}"></script>
</body>

</html>
