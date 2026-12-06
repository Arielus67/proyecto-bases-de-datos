@extends('auth.plantilla')

@section('titulo', 'Bienvenida')

@section('contenido')
    <h1 class="acceso__titulo" id="titulo-acceso">¡Bienvenido!</h1>
    <p class="acceso__subtitulo">
        Su plan <strong>{{ $empresaCliente->nombrePlan() }}</strong> está activo.
        Antes de empezar, díganos en qué país está y cómo se llama su empresa. Con el país dejamos lista su
        moneda, sus impuestos y sus formas de pago. Puede cambiar todo después en Administración → Empresa.
    </p>

    <form method="POST" action="{{ route('bienvenida.guardar') }}" class="ingreso">
        @csrf
        <fieldset class="paises">
            <legend class="paises__titulo">¿En qué país está su restaurante?</legend>
            @foreach ($paises as $codigo => $datos)
                <label class="pais">
                    <input type="radio" name="pais" value="{{ $codigo }}" required @checked(old('pais', $pais) === $codigo)>
                    <span class="pais__nombre">{{ $datos['nombre'] }}</span>
                    <span class="pais__detalle">{{ $datos['simbolo'] }} {{ $datos['nombre_moneda'] }} · {{ $datos['impuesto'] }} {{ $datos['tasa_iva'] }} %</span>
                </label>
            @endforeach
            @error('pais')<p class="paises__error" role="alert">{{ $message }}</p>@enderror
        </fieldset>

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
