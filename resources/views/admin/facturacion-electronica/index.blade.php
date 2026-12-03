@extends('layouts.app')

@section('titulo', 'Comprobantes electrónicos')

@php
    $estados = \App\Http\Controllers\FacturacionElectronicaController::ESTADOS;
    $colores = ['PENDIENTE' => 'yellow', 'ENVIADO' => 'blue', 'ACEPTADO' => 'green', 'RECHAZADO' => 'red', 'ERROR' => 'red'];
    $D = \App\Support\Fe\Documento::class;
@endphp

@section('botones')
    @if (\App\Support\Acceso::permite(route('admin.fe.edit')))
        <a href="{{ route('admin.fe.edit') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Configuración</a>
    @endif
@endsection

@section('contenido')
    @if (($conteo['ERROR'] ?? 0) + ($conteo['RECHAZADO'] ?? 0) > 0)
        <div class="empresa-aviso" role="alert">
            Hay {{ ($conteo['ERROR'] ?? 0) + ($conteo['RECHAZADO'] ?? 0) }} comprobante(s) con error o rechazados. Revise el detalle de cada uno.
        </div>
    @endif

    <form method="GET" class="flex flex-wrap items-end gap-3 mb-5">
        <div>
            <label for="estado" class="block text-xs font-medium mb-1">Estado</label>
            <select id="estado" name="estado" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
                <option value="">Todos</option>
                @foreach ($estados as $valor => $texto)
                    <option value="{{ $valor }}" @selected(request('estado') === $valor)>{{ $texto }} ({{ $conteo[$valor] ?? 0 }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="tipo" class="block text-xs font-medium mb-1">Tipo</label>
            <select id="tipo" name="tipo" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
                <option value="">Todos</option>
                @foreach ($D::NOMBRES as $valor => $texto)
                    <option value="{{ $valor }}" @selected(request('tipo') === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="fecha" class="block text-xs font-medium mb-1">Fecha</label>
            <input type="date" id="fecha" name="fecha" value="{{ request('fecha') }}" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
        </div>
        <button class="rounded-md bg-primary px-4 py-2 text-sm text-white">Filtrar</button>
        <a href="{{ route('admin.fe.index') }}" class="px-3 py-2 text-sm text-gray-500 hover:underline">Limpiar</a>
    </form>

    <x-admin.table :headers="['Consecutivo', 'Tipo', 'Factura', 'Cliente', 'Fecha', 'Total', 'Estado', 'Acciones']" buscar="Buscar por consecutivo, clave, cliente o factura" :resultados="$items">
        @forelse ($items as $item)
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3 font-medium num">{{ $item->consecutivo }}@if ($item->ambiente === 'sandbox') <span class="text-xs text-gray-500">(pruebas)</span>@endif</td>
                <td class="px-4 py-3">{{ $D::nombre($item->tipo) }}</td>
                <td class="px-4 py-3"><a href="{{ route('admin.facturas.show', $item->id_factura) }}" class="text-primary hover:underline">{{ $item->numero_factura }}</a></td>
                <td class="px-4 py-3">{{ $item->receptor_nombre ?? 'Consumidor final' }}</td>
                <td class="px-4 py-3">{{ \Carbon\Carbon::parse($item->fecha_emision)->format('d/m/Y H:i') }}</td>
                <td class="px-4 py-3">@colones($item->total)</td>
                <td class="px-4 py-3"><x-admin.badge :color="$colores[$item->estado] ?? 'gray'">{{ $estados[$item->estado] ?? $item->estado }}</x-admin.badge></td>
                <td class="px-4 py-3"><x-admin.actions :show="route('admin.fe.show', $item->id_comprobante)" /></td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">Todavía no hay comprobantes electrónicos.</td></tr>
        @endforelse

        <x-slot:footer>{{ $items->withQueryString()->links() }}</x-slot:footer>
    </x-admin.table>
@endsection

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/empresa.css') }}?v={{ @filemtime(public_path('css/modulos/empresa.css')) }}">
@endpush
