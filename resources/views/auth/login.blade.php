@php
    // La marca sale de Administración → Empresa: la última palabra va destacada
    $palabras = preg_split('/\s+/', trim(config('app.name')));
    $destacada = array_pop($palabras);
    $previo = implode(' ', $palabras);
    $logoEmpresa = \App\Support\Empresa::logoUrl();
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    @section('titulo', 'Iniciar sesión')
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
                        <small>Restaurante</small>
                    </span>
                </header>

                <div class="acceso__contenido">
                    <h1 class="acceso__titulo" id="titulo-acceso">¡Bienvenido de nuevo!</h1>
                    <p class="acceso__subtitulo">Inicia sesión para disfrutar de una experiencia gastronómica única.</p>

                    @if (session('success'))
                        <div class="mensaje mensaje--exito" role="status"><i class="ti ti-circle-check"></i><span>{{ session('success') }}</span></div>
                    @endif

                    @if (session('error'))
                        <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle"></i><span>{{ session('error') }}</span></div>
                    @endif

                    @if ($errors->any())
                        <div class="mensaje mensaje--error" role="alert"><i class="ti ti-alert-circle"></i><span>{{ $errors->first() }}</span></div>
                    @endif

                    <form method="POST" action="{{ route('login.store') }}" class="ingreso" id="formulario-acceso" novalidate>
                        @csrf

                        <div class="dato">
                            <label for="correo">Correo electrónico</label>
                            <div class="dato__control">
                                <i class="ti ti-mail" aria-hidden="true"></i>
                                <input id="correo" name="correo" type="email" value="{{ old('correo') }}" required autofocus
                                    autocomplete="username" maxlength="100" placeholder="nombre@restaurante.cr">
                            </div>
                        </div>

                        <div class="dato">
                            <label for="contrasena">Contraseña</label>
                            <div class="dato__control">
                                <i class="ti ti-lock" aria-hidden="true"></i>
                                <input id="contrasena" name="contrasena" type="password" required autocomplete="current-password"
                                    maxlength="100" placeholder="Tu contraseña">
                                <button type="button" class="dato__ver" id="ver-contrasena" aria-label="Mostrar contraseña" aria-pressed="false">
                                    <i class="ti ti-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="ingreso__fila">
                            <label class="recordar" title="Guarda tu correo en este dispositivo">
                                <input type="checkbox" id="recordarme">
                                <span class="recordar__marca" aria-hidden="true"><i class="ti ti-check"></i></span>
                                Recordarme
                            </label>
                            <a class="enlace" href="{{ route('contrasena.solicitar') }}">¿Olvidaste tu contraseña?</a>
                        </div>

                        <button type="submit" class="boton boton--primario" id="boton-acceso">
                            <span>Iniciar sesión</span>
                            <i class="ti ti-arrow-right" aria-hidden="true"></i>
                        </button>
                    </form>

                    <div class="aviso" id="aviso-acceso" role="status" aria-live="polite" hidden>
                        <i class="ti ti-info-circle" aria-hidden="true"></i>
                        <p id="aviso-texto"></p>
                        <button type="button" class="aviso__cerrar" id="aviso-cerrar" aria-label="Cerrar aviso"><i class="ti ti-x"></i></button>
                    </div>
                </div>

                <div class="instalar-app">
                    <button type="button" class="instalar-app__boton" data-instalar-app hidden>
                        <i class="ti ti-device-mobile-down" aria-hidden="true"></i>
                        Instalar la aplicación en este dispositivo
                    </button>
                    <p class="instalar-app__ios" data-instalar-ios hidden>
                        <i class="ti ti-share-2" aria-hidden="true"></i>
                        <span>Para instalarla en este iPhone o iPad, toque <strong>Compartir</strong> en Safari y luego <strong>Agregar a pantalla de inicio</strong>.</span>
                    </p>
                </div>

                <p class="acceso__legal">
                    Al iniciar sesión aceptas los <a href="{{ route('legal.terminos') }}">Términos de uso</a> y la <a href="{{ route('legal.privacidad') }}">Política de privacidad</a> de {{ config('app.name') }}.
                    Por seguridad, tras 5 intentos fallidos el acceso se bloquea un minuto.
                </p>
                <x-marca-sistema class="acceso__firma" />
            </section>

            <aside class="acceso__foto" aria-label="Platillo de la casa">
                <img src="{{ asset('img/acceso/platillo.jpg') }}" alt="Pasta artesanal con pesto, tomates cherry y hojas verdes frescas en un plato de cerámica blanca" width="1400" height="934">
                <div class="foto__leyenda">
                    <span class="foto__antetitulo">Hecho en casa</span>
                    <p class="foto__frase">Ingredientes frescos, recetas con calma y cada plato servido <em>en su punto.</em></p>
                </div>
            </aside>
        </div>
    </main>

    <script src="{{ asset('js/sistema/validacion.js') }}?v={{ @filemtime(public_path('js/sistema/validacion.js')) }}"></script>
    <script src="{{ asset('js/sistema/app.js') }}"></script>
    <script src="{{ asset('js/modulos/login.js') }}"></script>
</body>

</html>
