{{-- Aviso interno a ventas: alguien pidió una demostración desde la página comercial. --}}
@extends('correos.plantilla')

@php
    $digitos = preg_replace('/\D+/', '', (string) $datos['telefono']);
    $whatsapp = strlen($digitos) === 8 ? '506' . $digitos : $digitos;
    $saludo = 'Hola ' . $datos['nombre'] . ', le escribimos de ' . $marca . ' por la demostración que pidió para ' . $datos['restaurante'] . '.';
@endphp

@section('titulo', 'Nueva solicitud de demostración')
@section('previa', $datos['nombre'] . ' de ' . $datos['restaurante'] . ' (' . $datos['provincia'] . ') quiere una demostración.')

@section('contenido')
    <x-correos.titulo :bajada="'Llegó desde la página comercial el ' . $fecha->format('d/m/Y') . ' a las ' . $fecha->format('H:i') . '. La persona aceptó que la contacten para coordinarla.'">
        {{ $datos['restaurante'] }} quiere una demostración
    </x-correos.titulo>

    <x-correos.datos :filas="[
        'Nombre' => $datos['nombre'],
        'Negocio' => $datos['restaurante'] . ' (' . $datos['negocio'] . ')',
        'Provincia' => $datos['provincia'],
        'Teléfono' => $datos['telefono'],
        'Correo' => $datos['correo'] ?? null,
        'Horario preferido' => $datos['horario'] ?? null,
    ]" />

    @if (filled($datos['mensaje'] ?? null))
        <p style="margin:0 0 6px;font-size:14px;color:#5a7270;">Mensaje</p>
        <p style="margin:0 0 22px;padding:14px 18px;background:#f5f8f7;border-radius:10px;font-size:15px;color:#0f3b3a;white-space:pre-line;">{{ $datos['mensaje'] }}</p>
    @endif

    @if ($whatsapp !== '')
        <x-correos.boton :href="'https://wa.me/' . $whatsapp . '?text=' . rawurlencode($saludo)">Responder por WhatsApp</x-correos.boton>
    @endif
    @if (filled($datos['correo'] ?? null))
        <x-correos.boton tipo="secundario" :href="'mailto:' . $datos['correo'] . '?subject=' . rawurlencode('Su demostración de ' . $marca)">Responder por correo</x-correos.boton>
    @endif
@endsection

@section('nota', 'Aviso interno de ' . $marca . '. Responder a este correo le escribe directamente a ' . $datos['nombre'] . (filled($datos['correo'] ?? null) ? '.' : ' (no dejó correo: use el teléfono).'))
