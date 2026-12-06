@extends('auth.plantilla')

@section('titulo', __('Nueva contraseña'))

@section('contenido')
    <h1 class="acceso__titulo" id="titulo-acceso">{{ __('Nueva contraseña') }}</h1>
    <p class="acceso__subtitulo">{{ __('Mínimo 12 caracteres, con mayúsculas, minúsculas y números. Al guardarla se cierran tus sesiones abiertas.') }}</p>

    <form method="POST" action="{{ $accion }}" class="ingreso">
        @csrf
        <div class="dato">
            <label for="contrasena">{{ __('Contraseña nueva') }}</label>
            <div class="dato__control">
                <i class="ti ti-lock" aria-hidden="true"></i>
                <input id="contrasena" name="contrasena" type="password" required autofocus autocomplete="new-password" minlength="12" maxlength="100">
            </div>
        </div>

        <div class="dato">
            <label for="contrasena_confirmation">{{ __('Repite la contraseña') }}</label>
            <div class="dato__control">
                <i class="ti ti-lock-check" aria-hidden="true"></i>
                <input id="contrasena_confirmation" name="contrasena_confirmation" type="password" required autocomplete="new-password" minlength="12" maxlength="100">
            </div>
        </div>

        <button type="submit" class="boton boton--primario">
            <span>{{ __('Guardar contraseña') }}</span>
            <i class="ti ti-check" aria-hidden="true"></i>
        </button>
    </form>
@endsection
