@extends('auth.plantilla')

@section('titulo', 'Recuperar contraseña')

@section('contenido')
    <h1 class="acceso__titulo" id="titulo-acceso">Recuperar contraseña</h1>
    <p class="acceso__subtitulo">Escribe el correo de tu cuenta y te enviaremos un enlace para crear una contraseña nueva.</p>

    <form method="POST" action="{{ route('contrasena.enviar') }}" class="ingreso">
        @csrf
        <div class="dato">
            <label for="correo">Correo electrónico</label>
            <div class="dato__control">
                <i class="ti ti-mail" aria-hidden="true"></i>
                <input id="correo" name="correo" type="email" value="{{ old('correo') }}" required autofocus autocomplete="username" maxlength="100">
            </div>
        </div>

        <button type="submit" class="boton boton--primario">
            <span>Enviar enlace</span>
            <i class="ti ti-send" aria-hidden="true"></i>
        </button>
    </form>
@endsection
