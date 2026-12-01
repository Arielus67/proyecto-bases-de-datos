@extends('layouts.app')

@section('titulo', $item ? 'Editar cliente' : 'Nuevo cliente')

@section('contenido')
    <x-admin.form :action="$item ? route('admin.clientes.update', $item->id_cliente) : route('admin.clientes.store')"
                  :editing="(bool) $item" :cancel="route('admin.clientes.index')">

        {{-- CAMPOS: cedula, nombre, apellido, teléfono, correo --}}
        <x-admin.input name="cedula" label="Cédula" :value="$item->cedula ?? null" required maxlength="20" />
        <x-admin.input name="nombre" label="Nombre" :value="$item->nombre ?? null" required maxlength="50" />
        <x-admin.input name="apellido" label="Apellido" :value="$item->apellido ?? null" required maxlength="50" />
        <x-admin.input name="telefono" label="Teléfono" :value="$item->telefono ?? null" maxlength="20" />
        <x-admin.input name="correo" label="Correo" type="email" :value="$item->correo ?? null" maxlength="100" />

        <div class="consentimiento">
            <input type="hidden" name="acepta_privacidad" value="0">
            <label>
                <input type="checkbox" name="acepta_privacidad" value="1" @checked(old('acepta_privacidad', filled($item->fecha_consentimiento ?? null)))>
                El cliente fue informado y acepta la <a href="{{ route('legal.privacidad') }}" target="_blank" rel="noopener">política de privacidad</a>
                (sus datos se usan solo para facturar y atender reclamos).
            </label>
            @if ($item->fecha_consentimiento ?? null)
                <small>Aceptado el {{ \Carbon\Carbon::parse($item->fecha_consentimiento)->format('d/m/Y H:i') }}.</small>
            @endif
        </div>

    </x-admin.form>
@endsection

@push('css')
    <style>
        .consentimiento { grid-column: 1 / -1; padding: .75rem 1rem; border: 1px solid #e5e7eb; border-radius: .5rem; background: #fafaf7; font-size: .875rem; }
        .consentimiento label { display: flex; gap: .5rem; align-items: flex-start; }
        .consentimiento input[type=checkbox] { margin-top: .2rem; }
        .consentimiento small { display: block; margin-top: .25rem; color: #6b7280; }
    </style>
@endpush
