@extends('layouts.app')

@section('titulo', 'Proveedores')

@section('botones')
    <x-admin.new-button :href="route('admin.proveedores.create')" label="Nuevo proveedor" />
@endsection

@section('contenido')
    {{-- LISTADO DE PROVEEDORES (tabla PROVEEDOR, con la cantidad de insumos que abastece cada uno) --}}
    <x-admin.table :headers="['#', 'Proveedor', 'Contacto', 'Teléfono', 'Correo', 'Insumos', 'Estado', 'Acciones']" buscar="Buscar por nombre, cédula, contacto o teléfono" :resultados="$items">
        @forelse ($items as $item)
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3">{{ $item->id_proveedor }}</td>
                <td class="px-4 py-3">
                    <p class="font-medium">{{ $item->nombre_proveedor }}</p>
                    @if ($item->identificacion)
                        <p class="text-xs text-gray-500">Cédula {{ $item->identificacion }}</p>
                    @endif
                </td>
                <td class="px-4 py-3">{{ $item->nombre_contacto ?? '—' }}</td>
                <td class="px-4 py-3">
                    @if ($item->telefono)
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $item->telefono) }}" class="hover:underline">{{ $item->telefono }}</a>
                    @else
                        —
                    @endif
                </td>
                <td class="px-4 py-3">
                    @if ($item->correo)
                        <a href="mailto:{{ $item->correo }}" class="hover:underline">{{ $item->correo }}</a>
                    @else
                        —
                    @endif
                </td>
                <td class="px-4 py-3">{{ $item->insumos_count }}</td>
                <td class="px-4 py-3">
                    <x-admin.badge :color="$item->activo ? 'green' : 'gray'">{{ $item->activo ? 'Activo' : 'Inactivo' }}</x-admin.badge>
                </td>
                <td class="px-4 py-3">
                    <x-admin.actions :edit="route('admin.proveedores.edit', $item->id_proveedor)" :destroy="route('admin.proveedores.destroy', $item->id_proveedor)" />
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">Sin registros</td></tr>
        @endforelse

        <x-slot:footer>{{ $items->links() }}</x-slot:footer>
    </x-admin.table>
@endsection
