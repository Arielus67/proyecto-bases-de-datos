@extends('auth.plantilla')

@section('titulo', 'Bienvenida')

@section('contenido')
    <h1 class="acceso__titulo" id="titulo-acceso">¡Bienvenido!</h1>
    <p class="acceso__subtitulo">
        Su plan <strong>{{ $empresaCliente->nombrePlan() }}</strong> está activo.
        Antes de empezar, escriba el nombre de su empresa tal como quiere que lo vean su personal y sus clientes:
        aparece en el menú, los tiquetes y el inicio de sesión. Puede cambiarlo después en Administración → Empresa.
    </p>

    <form method="POST" action="{{ route('bienvenida.guardar') }}" class="ingreso">
        @csrf
        <div class="dato">
            <label for="nombre_comercial">Nombre de la empresa</label>
            <div class="dato__control">
                <i class="ti ti-building-store" aria-hidden="true"></i>
                <input id="nombre_comercial" name="nombre_comercial" type="text" required autofocus maxlength="100"
                    autocomplete="organization" value="{{ old('nombre_comercial', $nombre) }}">
            </div>
        </div>

        <button type="submit" class="boton boton--primario">
            <span>Guardar y empezar</span>
            <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </button>
    </form>
@endsection
