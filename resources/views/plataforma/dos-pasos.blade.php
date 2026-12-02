@extends('plataforma.marco')

@section('titulo', $modo === 'configurar' ? 'Configurar verificación en dos pasos' : 'Código de verificación')
@section('clase_main', 'acceso')

@section('contenido')
    <section class="acceso__tarjeta" aria-labelledby="dos-pasos-titulo">
        <img src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="{{ config('restaurante.marca.nombre') ?: 'Arqenta System' }}" width="157" height="48">

        @if ($modo === 'configurar')
            <h1 id="dos-pasos-titulo">Proteja la consola con un segundo paso</h1>
            <p>La consola administra todos los restaurantes, así que además de la contraseña pide un código de su teléfono. Hágalo una sola vez:</p>

            <ol class="pasos">
                <li>Abra Google Authenticator, Microsoft Authenticator u otra aplicación de códigos.</li>
                <li>Escanee este código QR.</li>
                <li>Escriba los 6 dígitos que muestra la aplicación.</li>
            </ol>

            <img class="qr" src="{{ $qr }}" alt="Código QR para la aplicación de autenticación" width="200" height="200">
            <details class="clave-manual">
                <summary>¿No puede escanear? Escriba la clave a mano</summary>
                <p class="cifra">{{ $secreto }}</p>
            </details>
        @else
            <h1 id="dos-pasos-titulo">Código de verificación</h1>
            <p>Escriba los 6 dígitos que muestra ahora su aplicación de autenticación.</p>
        @endif

        @if ($errors->any())
            <p class="aviso aviso--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ $errors->first() }}</span></p>
        @endif

        <form method="POST" action="{{ $modo === 'configurar' ? route('plataforma.dos-pasos.activar') : route('plataforma.dos-pasos.verificar') }}" class="formulario formulario--una" data-envio-lento="Comprobando…">
            @csrf
            <div class="campo">
                <label for="codigo">Código de 6 dígitos</label>
                <input id="codigo" name="codigo" type="text" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus autocomplete="one-time-code" class="campo-codigo" @error('codigo') aria-invalid="true" @enderror>
            </div>
            <button type="submit" class="boton boton--accion"><span>{{ $modo === 'configurar' ? 'Activar y entrar' : 'Entrar' }}</span></button>
        </form>

        @if ($modo === 'configurar')
            <form method="POST" action="{{ route('plataforma.salir') }}" class="acceso__salir">
                @csrf
                <button type="submit" class="boton-texto">Salir sin configurar</button>
            </form>
        @else
            <p class="acceso__nota">¿Perdió el teléfono? Otro operador o quien tenga acceso al servidor puede ejecutar <code>php artisan plataforma:operador su@correo --reiniciar-dos-pasos</code>.</p>
        @endif
    </section>
@endsection
