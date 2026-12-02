@extends('layouts.app')

@php
    $D = \App\Support\Fe\Documento::class;
    $estados = \App\Http\Controllers\FacturacionElectronicaController::ESTADOS;
    $colores = ['PENDIENTE' => 'yellow', 'ENVIADO' => 'blue', 'ACEPTADO' => 'green', 'RECHAZADO' => 'red', 'ERROR' => 'red'];
@endphp

@section('titulo', $D::nombre($item->tipo) . ' ' . $item->consecutivo)

@section('botones')
    <a href="{{ route('admin.fe.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Volver</a>
@endsection

@section('contenido')
    <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-6 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5 text-sm">
            <div><p class="text-gray-500">Estado</p><p class="font-medium"><x-admin.badge :color="$colores[$item->estado] ?? 'gray'">{{ $estados[$item->estado] ?? $item->estado }}</x-admin.badge></p></div>
            <div><p class="text-gray-500">Factura</p><p class="font-medium"><a href="{{ route('admin.facturas.show', $item->id_factura) }}" class="text-primary hover:underline">{{ $item->numero_factura }}</a> ({{ mb_strtolower($item->estado_factura) }})</p></div>
            <div><p class="text-gray-500">Ambiente</p><p class="font-medium">{{ $item->ambiente === 'produccion' ? 'Producción' : 'Pruebas (sin validez fiscal)' }}</p></div>
            <div><p class="text-gray-500">Fecha de emisión</p><p class="font-medium">{{ \Carbon\Carbon::parse($item->fecha_emision)->format('d/m/Y H:i:s') }}</p></div>
            <div><p class="text-gray-500">Receptor</p><p class="font-medium">{{ $item->receptor_nombre ?? 'Consumidor final' }}</p></div>
            <div><p class="text-gray-500">Total</p><p class="font-medium">@colones($item->total)</p></div>
            <div><p class="text-gray-500">Intentos de envío</p><p class="font-medium">{{ $item->intentos }}@if ($item->proximo_intento && in_array($item->estado, ['PENDIENTE', 'ENVIADO'], true)) · próximo {{ \Carbon\Carbon::parse($item->proximo_intento)->format('H:i') }}@endif</p></div>
            @if ($item->receptor_correo)
                <div><p class="text-gray-500">Correo al cliente</p><p class="font-medium">{{ $item->correo_enviado ? 'Enviado el ' . \Carbon\Carbon::parse($item->correo_enviado)->format('d/m/Y H:i') : 'No enviado' }} · {{ $item->receptor_correo }}</p></div>
            @endif
            <div class="md:col-span-2"><p class="text-gray-500">Clave numérica</p><p class="font-medium fe-clave">{{ $item->clave }}</p></div>
        </div>

        @if ($item->detalle_estado)
            <div class="mt-6 rounded-md border p-3 text-sm {{ in_array($item->estado, ['ERROR', 'RECHAZADO'], true) ? 'bg-red-50 border-red-200 text-red-700' : 'bg-gray-50 border-gray-200 text-gray-700' }}">
                <p class="font-medium mb-1">{{ in_array($item->estado, ['ERROR', 'RECHAZADO'], true) ? 'Motivo' : 'Detalle' }}</p>
                <p class="fe-detalle">{{ $item->detalle_estado }}</p>
            </div>
        @endif

        <div class="flex flex-wrap gap-3 mt-6">
            @if ($item->xml_firmado)
                <a href="{{ route('admin.fe.xml', [$item->id_comprobante, 'firmado']) }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50"><i class="ti ti-download"></i> XML firmado</a>
            @endif
            @if ($item->xml_respuesta)
                <a href="{{ route('admin.fe.xml', [$item->id_comprobante, 'respuesta']) }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50"><i class="ti ti-download"></i> Respuesta de Hacienda</a>
            @endif
            @if ($item->estado === 'ACEPTADO' && $item->receptor_correo && \App\Support\Acceso::permite(route('admin.fe.correo', $item->id_comprobante), 'POST'))
                <form method="POST" action="{{ route('admin.fe.correo', $item->id_comprobante) }}">
                    @csrf
                    <button class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50"><i class="ti ti-mail-forward"></i> {{ $item->correo_enviado ? 'Reenviar al cliente' : 'Enviar al cliente' }}</button>
                </form>
            @endif
            @if (in_array($item->estado, ['PENDIENTE', 'ENVIADO', 'ERROR'], true) && \App\Support\Acceso::permite(route('admin.fe.reintentar', $item->id_comprobante), 'POST'))
                <form method="POST" action="{{ route('admin.fe.reintentar', $item->id_comprobante) }}">
                    @csrf
                    <button class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-white hover:opacity-90"><i class="ti ti-refresh"></i> {{ $item->estado === 'ERROR' ? 'Volver a firmar y enviar' : 'Procesar ahora' }}</button>
                </form>
            @endif
        </div>
    </div>

    @if ($relacionados->isNotEmpty())
        <h3 class="text-lg font-semibold mb-3">Otros comprobantes de esta factura</h3>
        <x-admin.table :headers="['Consecutivo', 'Tipo', 'Estado', 'Acciones']">
            @foreach ($relacionados as $r)
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3 num">{{ $r->consecutivo }}</td>
                    <td class="px-4 py-3">{{ $D::nombre($r->tipo) }}</td>
                    <td class="px-4 py-3"><x-admin.badge :color="$colores[$r->estado] ?? 'gray'">{{ $estados[$r->estado] ?? $r->estado }}</x-admin.badge></td>
                    <td class="px-4 py-3"><x-admin.actions :show="route('admin.fe.show', $r->id_comprobante)" /></td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
@endsection

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/facturacion-electronica.css') }}?v={{ @filemtime(public_path('css/modulos/facturacion-electronica.css')) }}">
@endpush
