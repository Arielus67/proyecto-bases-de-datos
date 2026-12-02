@extends('layouts.app')

@section('titulo', 'Facturación electrónica')

@section('botones')
    <a href="{{ route('admin.fe.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Ver comprobantes</a>
@endsection

@section('contenido')
    <p class="mb-4 text-sm text-gray-600">
        Con la emisión activa, cada cobro genera un tiquete electrónico (o una factura electrónica si el cliente tiene cédula),
        lo firma con la llave criptográfica del restaurante y lo envía a Hacienda. Anular una factura emite la nota de crédito.
        Los datos del emisor (cédula, razón social, actividad económica, ubicación y correo) se toman de
        <a href="{{ route('admin.empresa.edit') }}" class="text-primary hover:underline">Empresa</a>.
    </p>

    @if (! $config)
        <div class="empresa-aviso" role="alert">
            La base de datos todavía no tiene las tablas de facturación electrónica. Ejecute <code>php artisan restaurante:actualizar</code>.
        </div>
    @else
        <div class="fe-estado {{ $config->activa() ? 'fe-estado--activa' : '' }}" role="status">
            <strong>{{ $config->activa() ? 'Emisión activa' : 'Emisión apagada' }}</strong>
            · Ambiente: {{ $config->ambiente() === 'produccion' ? 'Producción (comprobantes con validez fiscal)' : 'Pruebas de Hacienda (sin validez fiscal)' }}
            @if ($config->titularCertificado())
                · Llave de {{ $config->titularCertificado() }}, vence el {{ $config->venceCertificado()?->format('d/m/Y') }}
            @endif
        </div>

        @if ($faltantes)
            <div class="empresa-aviso" role="alert">
                <p class="font-medium">Para activar la emisión falta:</p>
                <ul class="fe-lista">
                    @foreach ($faltantes as $falta)<li>{{ $falta }}</li>@endforeach
                </ul>
            </div>
        @endif

        <x-admin.form :action="route('admin.fe.update')" :editing="true" :cancel="route('admin.dashboard')" :archivos="true">
            <h2 class="empresa-seccion">Emisión</h2>
            <x-admin.checkbox name="activa" label="Emitir comprobantes electrónicos al cobrar" :checked="$config->activa()" />
            <x-admin.select name="ambiente" label="Ambiente de Hacienda" :options="['sandbox' => 'Pruebas (sandbox)', 'produccion' => 'Producción']" :value="$config->ambiente()" required />
            <x-admin.input name="sucursal" label="Sucursal" :value="$config->sucursal()" required maxlength="3" inputmode="numeric" />
            <x-admin.input name="terminal" label="Terminal (caja)" :value="$config->terminal()" required maxlength="5" inputmode="numeric" />
            <p class="empresa-nota empresa-ancho">Sucursal y terminal forman el consecutivo de cada comprobante. Use una terminal distinta en cada computadora que facture por su cuenta.</p>

            <h2 class="empresa-seccion">Acceso al API de Hacienda (ATV)</h2>
            <x-admin.input name="usuario_atv" label="Usuario del API" :value="$config->usuarioAtv()" maxlength="150" autocomplete="off" placeholder="cpj-3-101-123456@stag.comprobanteselectronicos.go.cr" />
            <x-admin.input name="clave_atv" label="Contraseña del API" type="password" maxlength="255" autocomplete="new-password"
                :placeholder="$config->tieneCredenciales() ? 'Guardada (escriba solo para cambiarla)' : ''" />

            <h2 class="empresa-seccion">Llave criptográfica</h2>
            <div>
                <label for="llave_p12" class="block text-sm font-medium mb-1">Archivo de la llave (.p12)</label>
                <input type="file" id="llave_p12" name="llave_p12" accept=".p12,application/x-pkcs12" class="text-sm">
                <p class="mt-1 text-xs text-gray-500">{{ $config->tieneLlave() ? 'Ya hay una llave guardada. Suba otra solo para reemplazarla.' : 'Se descarga en el ATV de Hacienda (es distinta a la firma digital personal).' }}</p>
                @error('llave_p12') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>
            <x-admin.input name="pin_p12" label="PIN de la llave" type="password" maxlength="50" autocomplete="new-password" />
            <p class="empresa-nota empresa-ancho">La contraseña, la llave y el PIN se guardan cifrados. Ningún otro rol del sistema puede leerlos.</p>
        </x-admin.form>

        @if ($config->tieneCredenciales())
            <form method="POST" action="{{ route('admin.fe.probar') }}" class="mt-4">
                @csrf
                <button class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">
                    <i class="ti ti-plug-connected"></i> Probar conexión con Hacienda
                </button>
            </form>
        @endif
    @endif
@endsection

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/empresa.css') }}?v={{ @filemtime(public_path('css/modulos/empresa.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/facturacion-electronica.css') }}?v={{ @filemtime(public_path('css/modulos/facturacion-electronica.css')) }}">
@endpush
