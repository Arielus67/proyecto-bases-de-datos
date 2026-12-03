@extends('layouts.app')

@section('titulo', 'Facturas')

@section('contenido')
    {{-- ========== FILTROS (estado y fecha) ========== --}}
    <form method="GET" class="flex flex-wrap items-end gap-3 mb-5">
        <div>
            <label for="filtro-estado" class="block text-xs font-medium mb-1">Estado</label>
            <select id="filtro-estado" name="estado" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
                <option value="">Todos</option>
                <option value="COBRADA" @selected(request('estado') === 'COBRADA')>Cobrada</option>
                <option value="ANULADA" @selected(request('estado') === 'ANULADA')>Anulada</option>
            </select>
        </div>
        <div>
            <label for="filtro-fecha" class="block text-xs font-medium mb-1">Fecha</label>
            <input type="date" id="filtro-fecha" name="fecha" value="{{ request('fecha') }}" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
        </div>
        <button class="rounded-md bg-primary px-4 py-2 text-sm text-white">Filtrar</button>
        <a href="{{ route('admin.facturas.index') }}" class="px-3 py-2 text-sm text-gray-500 hover:underline">Limpiar</a>
    </form>

    {{-- ========== LISTADO DE FACTURAS (tabla FACTURA) ========== --}}
    <x-admin.table :headers="['N° factura', 'Pedido', 'Cliente', 'Cajero', 'Fecha', 'Total', 'Estado', 'Acciones']" buscar="Buscar por número, pedido, cliente o cajero" :resultados="$items">
        @forelse ($items as $item)
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3 font-medium">{{ $item->numero_factura }}</td>
                <td class="px-4 py-3">#{{ $item->id_pedido }}</td>
                <td class="px-4 py-3">{{ $item->cliente ? $item->cliente->nombre . ' ' . $item->cliente->apellido : 'Consumidor final' }}</td>
                <td class="px-4 py-3">{{ $item->cajero->nombre ?? '—' }}</td>
                <td class="px-4 py-3">{{ \Carbon\Carbon::parse($item->fecha_hora)->format('d/m/Y H:i') }}</td>
                <td class="px-4 py-3">@colones($item->total)</td>
                <td class="px-4 py-3"><x-admin.badge :color="$item->estado === 'COBRADA' ? 'green' : 'red'">{{ $item->estado }}</x-admin.badge></td>
                <td class="px-4 py-3"><x-admin.actions :show="route('admin.facturas.show', $item->id_factura)" /></td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">Sin registros</td></tr>
        @endforelse

        <x-slot:footer>{{ $items->withQueryString()->links() }}</x-slot:footer>
    </x-admin.table>
@endsection
