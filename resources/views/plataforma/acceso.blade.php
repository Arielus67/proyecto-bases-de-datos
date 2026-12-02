@extends('plataforma.marco')

@section('titulo', 'Acceso')
@section('clase_main', 'acceso')

@section('contenido')
    <section class="acceso__tarjeta" aria-labelledby="acceso-titulo">
        <img src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="{{ config('restaurante.marca.nombre') ?: 'Arqenta System' }}" width="157" height="48">
        <h1 id="acceso-titulo">Consola de la plataforma</h1>
        <p>Administración de todos los restaurantes. Solo para el equipo de la plataforma.</p>

        @if ($errors->any())
            <p class="aviso aviso--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ $errors->first() }}</span></p>
        @endif

        <form method="POST" action="{{ route('plataforma.acceso.store') }}" class="formulario formulario--una">
            @csrf
            <div class="campo">
                <label for="correo">Correo</label>
                <input id="correo" name="correo" type="email" required autofocus autocomplete="username" maxlength="100" value="{{ old('correo') }}" @error('correo') aria-invalid="true" @enderror>
            </div>
            <div class="campo">
                <label for="contrasena">Contraseña</label>
                <input id="contrasena" name="contrasena" type="password" required autocomplete="current-password" maxlength="100">
            </div>
            <button type="submit" class="boton boton--accion">Entrar</button>
        </form>
    </section>
@endsection
