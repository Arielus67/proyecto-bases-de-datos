@extends('auth.plantilla')

@section('titulo', 'Seguridad de la cuenta')

@section('contenido')
    <h1 class="acceso__titulo" id="titulo-acceso">Seguridad de la cuenta</h1>

    @if (! \App\Support\DosPasos::habilitada())
        <p class="acceso__subtitulo">La verificación en dos pasos está desactivada en este sistema: para entrar basta con el correo y la contraseña.</p>
        <a class="boton boton--primario" href="{{ route('inicio') }}">
            <span>Volver</span>
            <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </a>
    @elseif (! $disponible)
        <p class="acceso__subtitulo">
            La verificación en dos pasos todavía no está disponible: un administrador debe ejecutar
            <code>php artisan restaurante:actualizar</code>.
        </p>
    @elseif ($codigosNuevos)
        {{-- Se muestran una sola vez --}}
        <p class="acceso__subtitulo">
            Guarda estos <strong>códigos de respaldo</strong> en un lugar seguro (impresos o en un gestor de contraseñas).
            Cada uno sirve <strong>una sola vez</strong> si no tienes el teléfono. No se volverán a mostrar.
        </p>
        <ol class="dos-pasos__codigos" aria-label="Códigos de respaldo">
            @foreach ($codigosNuevos as $codigo)
                <li><code>{{ $codigo }}</code></li>
            @endforeach
        </ol>
        <a class="boton boton--primario" href="{{ route('inicio') }}">
            <span>Ya los guardé, continuar</span>
            <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </a>
    @elseif ($registro)
        <p class="dos-pasos__estado dos-pasos__estado--activa">
            <i class="ti ti-shield-check" aria-hidden="true"></i>
            <span>
                <strong>Verificación en dos pasos activa</strong> desde el {{ \Illuminate\Support\Carbon::parse($registro->activado_en)->format('d/m/Y') }}.
                Te quedan <strong>{{ $restantes }}</strong> códigos de respaldo.
            </span>
        </p>

        <details class="dos-pasos__accion" @if ($errors->has('contrasena_actual') && ! old('codigo')) open @endif>
            <summary>Generar códigos de respaldo nuevos</summary>
            <form method="POST" action="{{ route('cuenta.seguridad.codigos') }}" class="ingreso">
                @csrf
                <div class="dato">
                    <label for="contrasena_codigos">Tu contraseña actual</label>
                    <div class="dato__control">
                        <i class="ti ti-lock" aria-hidden="true"></i>
                        <input id="contrasena_codigos" name="contrasena_actual" type="password" required autocomplete="current-password" maxlength="100">
                    </div>
                </div>
                <button type="submit" class="boton boton--secundario"><span>Generar códigos nuevos</span></button>
            </form>
        </details>

        @unless ($obligatoria)
            <details class="dos-pasos__accion" @if (old('codigo')) open @endif>
                <summary>Desactivar la verificación en dos pasos</summary>
                <form method="POST" action="{{ route('cuenta.seguridad.desactivar') }}" class="ingreso">
                    @csrf
                    @method('DELETE')
                    <div class="dato">
                        <label for="contrasena_desactivar">Tu contraseña actual</label>
                        <div class="dato__control">
                            <i class="ti ti-lock" aria-hidden="true"></i>
                            <input id="contrasena_desactivar" name="contrasena_actual" type="password" required autocomplete="current-password" maxlength="100">
                        </div>
                    </div>
                    <div class="dato">
                        <label for="codigo_desactivar">Código de la aplicación</label>
                        <div class="dato__control">
                            <i class="ti ti-shield-lock" aria-hidden="true"></i>
                            <input id="codigo_desactivar" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code" required maxlength="20">
                        </div>
                    </div>
                    <button type="submit" class="boton boton--peligro"><span>Desactivar</span></button>
                </form>
            </details>
        @else
            <p class="dos-pasos__ayuda">Tu rol tiene permisos administrativos: la verificación en dos pasos es obligatoria.</p>
        @endunless
    @else
        <p class="acceso__subtitulo">
            @if ($obligatoria)
                Tu rol tiene permisos administrativos, así que tu cuenta debe usar <strong>verificación en dos pasos</strong>.
            @else
                Protege tu cuenta con un segundo paso: además de la contraseña, un código que cambia cada 30 segundos.
            @endif
        </p>

        <ol class="dos-pasos__pasos">
            <li>Instala una aplicación de autenticación en tu teléfono (Google Authenticator, Microsoft Authenticator, Authy…).</li>
            <li>En la aplicación, agrega una cuenta y escanea este código QR.</li>
            <li>Escribe el código de 6 dígitos que aparece para confirmar.</li>
        </ol>

        <figure class="dos-pasos__qr">
            <img src="{{ $qr }}" alt="Código QR para configurar la verificación en dos pasos" width="200" height="200">
            <figcaption>
                ¿No puedes escanear? Escribe esta clave en la aplicación:
                <code class="dos-pasos__clave">{{ $secreto }}</code>
            </figcaption>
        </figure>

        <form method="POST" action="{{ route('cuenta.seguridad.activar') }}" class="ingreso">
            @csrf
            <div class="dato">
                <label for="codigo">Código de 6 dígitos</label>
                <div class="dato__control">
                    <i class="ti ti-shield-lock" aria-hidden="true"></i>
                    <input id="codigo" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code"
                           required autofocus maxlength="10" placeholder="123 456" class="dos-pasos__codigo">
                </div>
            </div>
            <button type="submit" class="boton boton--primario">
                <span>Activar verificación</span>
                <i class="ti ti-shield-check" aria-hidden="true"></i>
            </button>
        </form>
    @endif
@endsection

@section('volver')
    <div class="dos-pasos__salidas">
        @unless ($obligatoria && ! $registro && $disponible)
            <a class="enlace acceso__volver" href="{{ route('inicio') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Volver al sistema</a>
        @endunless
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="enlace acceso__volver dos-pasos__salir"><i class="ti ti-logout" aria-hidden="true"></i> Cerrar sesión</button>
        </form>
    </div>
@endsection

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/dos-pasos.css') }}?v={{ @filemtime(public_path('css/modulos/dos-pasos.css')) }}">
@endpush
