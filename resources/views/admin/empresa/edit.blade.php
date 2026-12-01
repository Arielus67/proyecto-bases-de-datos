@extends('layouts.app')

@section('titulo', 'Datos de la empresa')

@php
    $tipos = \App\Http\Controllers\EmpresaController::TIPOS_IDENTIFICACION;
    $U = \App\Support\Ubicaciones::class;
    $pais = old('pais', $datos->pais ?? 'CR');
    $conDivision = $U::tieneDivision($pais);
    $niveles = $U::niveles($pais);
    $valor = fn ($campo) => (string) old($campo, $datos->{$campo} ?? '');
    $codigoDe = fn (array $lista, string $nombre) => collect($lista)->first(fn ($i) => mb_strtolower($i['nombre']) === mb_strtolower($nombre))['codigo'] ?? null;
    // Opciones ya cargadas para los valores guardados (la página funciona aunque falle el JavaScript)
    $listaProvincias = $conDivision ? $U::provincias($pais) : [];
    $codProvincia = $conDivision && $valor('provincia') !== '' ? $codigoDe($listaProvincias, $valor('provincia')) : null;
    $listaCantones = $codProvincia ? $U::cantones($pais, $codProvincia) : [];
    $codCanton = $codProvincia && $valor('canton') !== '' ? $codigoDe($listaCantones, $valor('canton')) : null;
    $listaDistritos = $codCanton ? $U::distritos($pais, $codProvincia, $codCanton) : [];
    $logoUrl = \App\Support\Empresa::logoUrl();
@endphp

@section('contenido')
    <p class="mb-4 text-sm text-gray-600">
        Estos datos se usan en el inicio de sesión, el menú, los títulos de las páginas, el ticket y el cálculo del cobro.
        Las tasas nuevas se aplican solo a los cobros siguientes; las facturas ya emitidas conservan sus montos.
    </p>

    @unless ($disponible)
        <div class="empresa-aviso" role="alert">
            La base de datos todavía no tiene la tabla de empresa. Ejecute <code>php artisan restaurante:actualizar</code> para habilitar esta pantalla.
        </div>
    @endunless

    <x-admin.form :action="route('admin.empresa.update')" :editing="true" :cancel="route('admin.dashboard')" :archivos="true">

        <h2 class="empresa-seccion">Identidad</h2>
        <x-admin.input name="nombre_comercial" label="Nombre comercial" :value="$datos->nombre_comercial" required maxlength="100" />
        <x-admin.input name="razon_social" label="Razón social" :value="$datos->razon_social" maxlength="150" />

        <div class="empresa-ancho">
            <span class="block text-sm font-medium mb-1">Logo</span>
            <div class="flex flex-wrap items-center gap-4">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo actual de {{ $datos->nombre_comercial }}" class="empresa-logo">
                @else
                    <span class="text-sm text-gray-500">Sin logo (se usa la cuchara del sistema).</span>
                @endif
                <div>
                    <label for="logo" class="sr-only">Subir logo</label>
                    <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp" class="text-sm">
                    <p class="mt-1 text-xs text-gray-500">PNG, JPG o WEBP · máximo 1 MB · se recomienda fondo transparente.</p>
                    @error('logo') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>
                @if ($logoUrl)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="quitar_logo" value="1" class="rounded border-gray-300"> Quitar el logo
                    </label>
                @endif
            </div>
        </div>

        <h2 class="empresa-seccion">Datos fiscales</h2>
        <x-admin.select name="tipo_identificacion" label="Tipo de identificación" :options="$tipos" :value="$datos->tipo_identificacion" required placeholder="Seleccione..." />
        <x-admin.input name="identificacion" label="Número de identificación" :value="$datos->identificacion" maxlength="20" placeholder="3-101-123456" />
        <x-admin.input name="actividad_economica" label="Código de actividad económica" :value="$datos->actividad_economica" maxlength="20" placeholder="Ej.: 5610.0" />
        <div></div>

        <h2 class="empresa-seccion">Contacto y ubicación</h2>
        <x-admin.input name="telefono" label="Teléfono" :value="$datos->telefono" maxlength="30" />
        <x-admin.input name="correo" label="Correo" type="email" :value="$datos->correo" maxlength="100" />
        <x-admin.input name="sitio_web" label="Sitio web" type="url" :value="$datos->sitio_web" maxlength="150" placeholder="https://" />
        @include('admin.empresa.partials.ubicacion')
        <div class="empresa-ancho">
            <x-admin.input name="direccion" label="Dirección (otras señas)" :value="$datos->direccion" maxlength="255" />
        </div>

        <h2 class="empresa-seccion">Cobro y ticket</h2>
        <x-admin.input name="tasa_iva" label="IVA (%)" type="number" step="0.01" min="0" max="100" :value="$datos->tasa_iva" required />
        <x-admin.input name="tasa_servicio" label="Servicio (%)" type="number" step="0.01" min="0" max="100" :value="$datos->tasa_servicio" required />
        <div class="empresa-ancho">
            <x-admin.input name="mensaje_ticket" label="Mensaje al pie del ticket" :value="$datos->mensaje_ticket" maxlength="255" />
        </div>

        <h2 class="empresa-seccion">Privacidad (Ley 8968)</h2>
        <x-admin.input name="responsable_datos" label="Responsable de la base de datos" :value="$datos->responsable_datos" maxlength="150" />
        <x-admin.input name="correo_privacidad" label="Correo para solicitudes de privacidad" type="email" :value="$datos->correo_privacidad" maxlength="100" />
        <x-admin.input name="dias_retencion_bitacora" label="Conservar la bitácora (días)" type="number" min="30" max="3650" :value="$datos->dias_retencion_bitacora" required />
        <p class="empresa-nota">La depuración diaria borra los eventos más antiguos. Las facturas no se borran nunca.</p>

    </x-admin.form>
@endsection

@push('scripts')
    <script src="{{ asset('js/modulos/ubicacion.js') }}?v={{ @filemtime(public_path('js/modulos/ubicacion.js')) }}"></script>
@endpush

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/ubicacion.css') }}?v={{ @filemtime(public_path('css/modulos/ubicacion.css')) }}">
    <style>
        .empresa-seccion { grid-column: 1 / -1; margin-top: .5rem; padding-top: .75rem; border-top: 1px solid #ececec; font-size: 1rem; font-weight: 600; color: var(--color-bosque, #1f3d2b); }
        .empresa-seccion:first-child { margin-top: 0; padding-top: 0; border-top: 0; }
        .empresa-ancho { grid-column: 1 / -1; }
        .empresa-aviso { margin-bottom: 1rem; padding: .75rem 1rem; border: 1px solid #f0c36d; border-radius: .5rem; background: #fff8e6; color: #7a4f00; font-size: .875rem; }
        .empresa-logo { height: 4rem; width: auto; padding: .25rem; border: 1px solid #e5e7eb; border-radius: .375rem; background: #fff; }
        .empresa-nota { align-self: end; padding-bottom: .5rem; font-size: .75rem; color: #6b7280; }
    </style>
@endpush
