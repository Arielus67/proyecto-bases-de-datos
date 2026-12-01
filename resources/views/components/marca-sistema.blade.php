{{-- Firma del software (marca del desarrollador), distinta del nombre del restaurante.
     Uso: <x-marca-sistema />   ·   <x-marca-sistema prefijo="Sistema:" /> --}}
@props(['prefijo' => 'Hecho con'])
@php($marca = config('restaurante.marca.nombre'))
@php($url = config('restaurante.marca.url'))
@if ($marca)
    <span {{ $attributes->merge(['class' => 'marca-sistema']) }}>
        {{ $prefijo }}
        @if ($url)
            <a href="{{ $url }}" target="_blank" rel="noopener" class="marca-sistema__nombre">{{ $marca }}</a>
        @else
            <strong class="marca-sistema__nombre">{{ $marca }}</strong>
        @endif
    </span>
@endif
