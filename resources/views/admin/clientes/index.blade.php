@extends('layouts.app')

@section('titulo', 'Clientes')

@section('botones')
    <x-admin.new-button :href="route('admin.clientes.create')" label="Nuevo cliente" />
@endsection

@section('contenido')
    {{-- LISTADO DE CLIENTES (vista vw_cliente: la cédula llega descifrada y aquí se enmascara) --}}
    <x-admin.table :headers="['#', 'Cédula', 'Nombre', 'Teléfono', 'Correo', 'Privacidad', 'Acciones']" buscar="Buscar por nombre, cédula, teléfono o correo" :resultados="$items">
        @forelse ($items as $item)
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3">{{ $item->id_cliente }}</td>
                <td class="px-4 py-3 font-mono" title="Cédula cifrada en la base de datos">{{ str_starts_with((string) $item->cedula, 'ANON-') ? '—' : ($item->cedula === null ? '••••••••' : str_repeat('•', max(strlen($item->cedula) - 4, 0)) . substr($item->cedula, -4)) }}</td>
                <td class="px-4 py-3">{{ $item->nombre }} {{ $item->apellido }}</td>
                <td class="px-4 py-3">{{ $item->telefono ?? '—' }}</td>
                <td class="px-4 py-3">{{ $item->correo ?? '—' }}</td>
                <td class="px-4 py-3">
                    @if ($item->fecha_anonimizacion ?? null)
                        <x-admin.badge color="gray">Anonimizado</x-admin.badge>
                    @elseif ($item->fecha_consentimiento ?? null)
                        <span title="Aceptó el aviso el {{ \Carbon\Carbon::parse($item->fecha_consentimiento)->format('d/m/Y') }}">Consentimiento ✓</span>
                    @else
                        <span class="text-gray-500">Sin consentimiento</span>
                    @endif
                </td>
                <td class="px-4 py-3">
                    <x-admin.actions :edit="route('admin.clientes.edit', $item->id_cliente)" :destroy="route('admin.clientes.destroy', $item->id_cliente)">
                        @can('clientes.privacidad')
                            <a href="{{ route('admin.clientes.exportar', $item->id_cliente) }}" title="Exportar sus datos (derecho de acceso)" class="text-gray-500 hover:text-primary"><i class="ti ti-download text-lg"></i></a>
                            @unless ($item->fecha_anonimizacion ?? null)
                                <form method="POST" action="{{ route('admin.clientes.anonimizar', $item->id_cliente) }}" data-confirm="¿Anonimizar a {{ $item->nombre }} {{ $item->apellido }}? Se borran su nombre, cédula, teléfono y correo de forma permanente; sus facturas se conservan.">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" title="Anonimizar (derecho de supresión)" class="text-gray-500 hover:text-red-600"><i class="ti ti-user-off text-lg"></i></button>
                                </form>
                            @endunless
                        @endcan
                    </x-admin.actions>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">Sin registros</td></tr>
        @endforelse

        <x-slot:footer>{{ $items->links() }}</x-slot:footer>
    </x-admin.table>
@endsection
