@extends('layouts.app')

@section('titulo', $item ? 'Editar producto' : 'Nuevo producto')

@section('contenido')
    {{-- El controlador envía $categorias (id => nombre) y $estaciones (id => nombre) --}}
    <x-admin.form :action="$item ? route('admin.productos.update', $item->id_producto) : route('admin.productos.store')"
                  :editing="(bool) $item" :cancel="route('admin.productos.index')" archivos>

        {{-- CAMPOS: nombre_producto, descripcion, precio, id_categoria, id_estacion, activo --}}
        <x-admin.input name="nombre_producto" label="Nombre del producto" :value="$item->nombre_producto ?? null" required maxlength="100" />
        <x-admin.input name="descripcion" label="Descripción" :value="$item->descripcion ?? null" maxlength="255" />
        <x-admin.input name="precio" label="Precio" type="number" step="0.01" min="0" :value="$item->precio ?? null" required />
        <x-admin.select name="id_categoria" label="Categoría" :options="$categorias" :value="$item->id_categoria ?? null" required />
        <x-admin.select name="id_estacion" label="Estación de cocina" :options="$estaciones" :value="$item->id_estacion ?? null" required />
        <x-admin.checkbox name="activo" label="Producto activo" :checked="$item->activo ?? true" />
        {{-- CABYS: solo para la factura electrónica de Hacienda (Costa Rica) --}}
        @if (\App\Support\Pais::facturacionElectronica())
        <div>
            <x-admin.input name="cabys" label="Código CABYS (factura electrónica)" :value="$item->cabys ?? null" maxlength="13" inputmode="numeric" pattern="[0-9]{13}" placeholder="13 dígitos" />
            <p class="mt-1 text-xs text-gray-500">Código del catálogo de bienes y servicios de Hacienda. Obligatorio para cobrar este producto con la factura electrónica activa.</p>
        </div>
        {{-- Buscador del catálogo (se muestra con JavaScript; sin él, el código se escribe a mano) --}}
        <div class="cabys-buscador md:col-span-2" data-cabys data-api="{{ route('api.cabys') }}" hidden>
            <label for="cabys-texto" class="block text-sm font-medium mb-1">Buscar en el catálogo CABYS</label>
            <div class="flex flex-wrap gap-3">
                <input type="search" id="cabys-texto" data-cabys-texto maxlength="80" placeholder="Ej.: servicio de restaurante, café, bebidas naturales"
                       class="cabys-buscador__texto rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:outline-none">
                <button type="button" data-cabys-buscar class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50"><i class="ti ti-search"></i> Buscar</button>
            </div>
            <p class="mt-1 text-xs text-gray-500" data-cabys-estado role="status" aria-live="polite"></p>
            <ul class="cabys-buscador__lista" data-cabys-lista></ul>
        </div>
        @endif

        @php
            $urlImagen = $item?->url_imagen;
            $imagenSubida = $item && $item->foto;
        @endphp
        <div class="campo campo-imagen md:col-span-2">
            <span class="campo__etiqueta">Imagen para el menú</span>

            <div class="campo-imagen__cuerpo">
                <div class="campo-imagen__vista {{ $urlImagen ? '' : 'campo-imagen__vista--vacia' }}" id="imagen-vista">
                    <img src="{{ $urlImagen }}" alt="Vista previa de la imagen" id="imagen-previa" @if (! $urlImagen) hidden @endif>
                    <span class="campo-imagen__marcador" @if ($urlImagen) hidden @endif><i class="ti ti-photo"></i> Sin imagen</span>
                </div>

                <div class="campo-imagen__acciones">
                    <label class="btn btn--secundario" for="imagen"><i class="ti ti-upload"></i> Elegir imagen</label>
                    <input type="file" name="imagen" id="imagen" class="campo-imagen__archivo" accept="image/jpeg,image/png,image/webp">
                    <p class="campo-imagen__ayuda">JPG, PNG o WEBP · máximo 2 MB · se recomienda 800×600 px (4:3).</p>
                    <p class="campo-imagen__nombre" id="imagen-nombre" hidden></p>

                    @if ($imagenSubida)
                        <label class="campo-imagen__quitar">
                            <input type="checkbox" name="quitar_imagen" value="1" id="quitar-imagen">
                            Quitar la imagen
                        </label>
                    @endif

                    @error('imagen')
                        <p class="campo__error">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

    </x-admin.form>
@endsection

@push('scripts')
    <script src="{{ asset('js/modulos/productos.js') }}"></script>
    <script src="{{ asset('js/modulos/cabys.js') }}?v={{ @filemtime(public_path('js/modulos/cabys.js')) }}"></script>
@endpush

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/facturacion-electronica.css') }}?v={{ @filemtime(public_path('css/modulos/facturacion-electronica.css')) }}">
@endpush
