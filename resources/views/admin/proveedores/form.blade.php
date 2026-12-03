@extends('layouts.app')

@section('titulo', $item ? 'Editar proveedor' : 'Nuevo proveedor')

@section('contenido')
    <x-admin.form :action="$item ? route('admin.proveedores.update', $item->id_proveedor) : route('admin.proveedores.store')"
                  :editing="(bool) $item" :cancel="route('admin.proveedores.index')">

        {{-- CAMPOS: nombre_proveedor, identificacion, nombre_contacto, telefono, correo, direccion, notas, activo --}}
        <x-admin.input name="nombre_proveedor" label="Nombre del proveedor" :value="$item->nombre_proveedor ?? null" required maxlength="100" />
        <x-admin.input name="identificacion" label="Cédula física o jurídica" :value="$item->identificacion ?? null" maxlength="20" placeholder="3-101-123456" />
        <x-admin.input name="nombre_contacto" label="Persona de contacto" :value="$item->nombre_contacto ?? null" maxlength="100" />
        <x-admin.input name="telefono" label="Teléfono" type="tel" :value="$item->telefono ?? null" maxlength="30" />
        <x-admin.input name="correo" label="Correo" type="email" :value="$item->correo ?? null" maxlength="100" />
        <x-admin.input name="direccion" label="Dirección" :value="$item->direccion ?? null" maxlength="255" />
        <x-admin.input name="notas" label="Notas" :value="$item->notas ?? null" maxlength="255" placeholder="Días de entrega, condiciones de pago…" />
        <x-admin.checkbox name="activo" label="Proveedor activo" :checked="$item->activo ?? true" />

    </x-admin.form>

    @if ($item)
        {{-- Insumos que abastece (se asignan desde el formulario de cada insumo) --}}
        <section class="mt-6 bg-white border border-gray-200 rounded-lg shadow-sm p-6">
            <h2 class="text-base font-semibold mb-1">Insumos que abastece</h2>
            <p class="text-sm text-gray-500 mb-4">Se eligen en el formulario de cada insumo. Mientras abastezca insumos, el proveedor no se puede eliminar: desactívelo.</p>

            @if ($insumos->isEmpty())
                <p class="text-sm text-gray-500">Todavía no hay insumos con este proveedor.</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($insumos as $insumo)
                        @php $bajo = $insumo->stock_actual <= $insumo->stock_minimo; @endphp
                        <li class="flex items-center justify-between gap-3 py-2">
                            @can('insumos.editar')
                                <a href="{{ route('admin.insumos.edit', $insumo->id_insumo) }}" class="font-medium hover:underline">{{ $insumo->nombre_insumo }}</a>
                            @else
                                <span class="font-medium">{{ $insumo->nombre_insumo }}</span>
                            @endcan
                            <span class="flex items-center gap-3">
                                <span class="text-gray-500">@numero($insumo->stock_actual) {{ $insumo->unidad_medida }}</span>
                                <x-admin.badge :color="$bajo ? 'red' : 'green'">{{ $bajo ? 'Stock bajo' : 'OK' }}</x-admin.badge>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
@endsection
