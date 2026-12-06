{{--
    Campo de formulario de la consola.
    Variables: nombre, etiqueta, valor; opcionales: tipo (text), id, error (clave del error si
    difiere del nombre, p. ej. «usuarios.mesero»), ayuda, ancho (a todo el ancho) y atributos
    (HTML fijo escrito en la vista, nunca datos del usuario).
--}}
@php
    $idCampo = $id ?? 'campo-' . str_replace('_', '-', $nombre);
    $claveError = $error ?? $nombre;
    $tieneError = $errors->has($claveError);
    $descripciones = trim(($ayuda ?? null ? $idCampo . '-ayuda ' : '') . ($tieneError ? $idCampo . '-error' : ''));
@endphp
<div class="campo {{ ($ancho ?? false) ? 'campo--ancho' : '' }}">
    <label for="{{ $idCampo }}">{{ $etiqueta }}</label>
    <input id="{{ $idCampo }}" name="{{ $nombre }}" type="{{ $tipo ?? 'text' }}" value="{{ $valor }}" {!! $atributos ?? '' !!}
           @if ($tieneError) aria-invalid="true" @endif @if ($descripciones) aria-describedby="{{ $descripciones }}" @endif>
    @if ($ayuda ?? null) <small id="{{ $idCampo }}-ayuda">{{ $ayuda }}</small> @endif
    @if ($tieneError) <p class="campo__error" id="{{ $idCampo }}-error">{{ $errors->first($claveError) }}</p> @endif
</div>
