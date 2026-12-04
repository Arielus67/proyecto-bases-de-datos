{{-- Aviso interno a ventas: un cliente pagó su plan con tarjeta. --}}
@extends('correos.plantilla')

@php
    $c = $contratacion;
    $dinero = fn ($valor) => \App\Support\Formato::monto($valor, $c->moneda);
@endphp

@section('titulo', 'Contratación pagada')
@section('previa', $c->nombre_restaurante . ' pagó ' . $dinero($c->total) . ' por el plan ' . $c->plan . '.')

@section('contenido')
    <x-correos.titulo :bajada="'Pagó con tarjeta ' . $dinero($c->total) . ' ' . $c->moneda . ', IVA incluido. Escríbale en el próximo día hábil para dejar el sistema listo.'">
        {{ $c->nombre_restaurante }} contrató {{ \Illuminate\Support\Str::ucfirst($c->plan) }}
    </x-correos.titulo>

    <x-correos.datos :filas="[
        'Orden' => $c->numero_orden,
        'Plan' => \Illuminate\Support\Str::ucfirst($c->plan) . ' · ' . ($c->periodo === 'anual' ? 'anual' : 'mensual'),
        'Usuarios extra' => (string) $c->usuarios_extra,
        'IVA' => $dinero($c->iva),
        'Autorización' => $c->autorizacion,
        'Contacto' => trim($c->nombre_contacto . ' ' . $c->apellido_contacto),
        'Correo' => $c->correo,
        'Teléfono' => $c->telefono,
    ]" />

    @php($digitos = preg_replace('/\D+/', '', (string) $c->telefono))
    @if ($digitos !== '')
        <x-correos.boton :href="'https://wa.me/' . (strlen($digitos) === 8 ? '506' . $digitos : $digitos)">Escribir por WhatsApp</x-correos.boton>
    @endif
    <x-correos.boton tipo="secundario" :href="'mailto:' . $c->correo . '?subject=' . rawurlencode('Su plan de ' . $marca)">Escribir por correo</x-correos.boton>
@endsection

@section('nota', 'Aviso interno de ' . $marca . '.')
