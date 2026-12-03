@extends('plataforma.marco')

@section('titulo', 'Nuevo restaurante')

@php
    $plan = old('plan', 'profesional');
    $periodo = old('periodo', 'mensual');
@endphp

@section('contenido')
    <a class="volver" href="{{ route('plataforma.empresas.index') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Restaurantes</a>

    <header class="encabezado">
        <div>
            <h1>Nuevo restaurante</h1>
            <p>Crea su base de datos con los catálogos iniciales y la cuenta del administrador, sin pasar por el pago. Al terminar verá el enlace para que el administrador cree su contraseña.</p>
        </div>
    </header>

    <section class="tarjeta tarjeta--formulario">
        <form method="POST" action="{{ route('plataforma.empresas.store') }}" class="tarjeta__cuerpo formulario" data-envio-lento="Creando la base…">
            @csrf

            <h2 class="seccion-formulario">Restaurante y plan</h2>

            <div class="campo campo--ancho">
                <label for="nombre">Nombre del restaurante</label>
                <input id="nombre" name="nombre" type="text" required maxlength="100" value="{{ old('nombre') }}" @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror>
                @error('nombre') <p class="campo__error" id="nombre-error">{{ $message }}</p> @enderror
            </div>

            <fieldset class="grupo campo--ancho">
                <legend>Plan</legend>
                <div class="opciones-plan">
                    @foreach ($planes as $clave => $p)
                        <label class="opcion-plan">
                            <input type="radio" name="plan" value="{{ $clave }}" @checked($plan === $clave) required>
                            <strong>{{ $p['nombre'] }}</strong>
                            <span><span class="cifra">{{ \App\Support\Formato::monto($p['mensual']) }}</span> al mes · {{ array_sum($p['usuarios']) }} usuarios</span>
                        </label>
                    @endforeach
                </div>
                @error('plan') <p class="campo__error">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset class="grupo">
                <legend>Forma de pago</legend>
                <div class="segmentado-radio">
                    <label><input type="radio" name="periodo" value="mensual" @checked($periodo === 'mensual')>Mensual</label>
                    <label><input type="radio" name="periodo" value="anual" @checked($periodo === 'anual')>Anual</label>
                </div>
            </fieldset>

            <div class="campo">
                <label for="usuarios_extra">Usuarios extra</label>
                <input id="usuarios_extra" name="usuarios_extra" type="number" min="0" max="200" required value="{{ old('usuarios_extra', 0) }}" @error('usuarios_extra') aria-invalid="true" @enderror>
                @error('usuarios_extra') <p class="campo__error">{{ $message }}</p> @enderror
            </div>

            <div class="campo">
                <label for="vence_en">Vence el</label>
                <input id="vence_en" name="vence_en" type="date" value="{{ old('vence_en', now()->addMonthNoOverflow()->toDateString()) }}" @error('vence_en') aria-invalid="true" @enderror>
                <small>Déjelo vacío para que no venza (cortesía, pruebas).</small>
                @error('vence_en') <p class="campo__error">{{ $message }}</p> @enderror
            </div>

            <h2 class="seccion-formulario">Administrador</h2>

            <div class="campo">
                <label for="nombre_admin">Nombre</label>
                <input id="nombre_admin" name="nombre_admin" type="text" required maxlength="50" autocomplete="off" value="{{ old('nombre_admin') }}" @error('nombre_admin') aria-invalid="true" @enderror>
                @error('nombre_admin') <p class="campo__error">{{ $message }}</p> @enderror
            </div>
            <div class="campo">
                <label for="apellido_admin">Apellidos</label>
                <input id="apellido_admin" name="apellido_admin" type="text" required maxlength="50" autocomplete="off" value="{{ old('apellido_admin') }}" @error('apellido_admin') aria-invalid="true" @enderror>
                @error('apellido_admin') <p class="campo__error">{{ $message }}</p> @enderror
            </div>
            <div class="campo campo--ancho">
                <label for="correo_admin">Correo</label>
                <input id="correo_admin" name="correo_admin" type="email" required maxlength="100" autocomplete="off" value="{{ old('correo_admin') }}" @error('correo_admin') aria-invalid="true" @enderror>
                <small>Con este correo entra al sistema. No puede pertenecer a otro restaurante.</small>
                @error('correo_admin') <p class="campo__error">{{ $message }}</p> @enderror
            </div>

            <div class="formulario__acciones">
                <button type="submit" class="boton boton--accion"><i class="ti ti-plus" aria-hidden="true"></i><span>Crear restaurante</span></button>
                <a href="{{ route('plataforma.empresas.index') }}" class="boton boton--borde">Cancelar</a>
                <span class="formulario__nota">Crear la base tarda unos segundos.</span>
            </div>
        </form>
    </section>
@endsection
