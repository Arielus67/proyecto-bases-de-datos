@extends('auth.plantilla')

@section('titulo', 'Verificación en dos pasos')

@section('contenido')
    <h1 class="acceso__titulo" id="titulo-acceso">Verificación en dos pasos</h1>
    <p class="acceso__subtitulo">Abre tu aplicación de autenticación y escribe el código de 6 dígitos que muestra ahora.</p>

    <form method="POST" action="{{ route('dos-pasos.verificar') }}" class="ingreso">
        @csrf
        <div class="dato">
            <label for="codigo">Código de verificación</label>
            <div class="dato__control">
                <i class="ti ti-shield-lock" aria-hidden="true"></i>
                <input id="codigo" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code"
                       required autofocus maxlength="20" placeholder="123 456" class="dos-pasos__codigo">
            </div>
        </div>

        <button type="submit" class="boton boton--primario">
            <span>Verificar</span>
            <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </button>
    </form>

    <p class="dos-pasos__ayuda">
        ¿No tienes el teléfono? Escribe uno de tus <strong>códigos de respaldo</strong> (formato ABCD-EFGH).
        Si tampoco los tienes, pide a un administrador que restablezca tu verificación.
    </p>
@endsection

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/dos-pasos.css') }}?v={{ @filemtime(public_path('css/modulos/dos-pasos.css')) }}">
@endpush
