@extends('layouts.app')

@section('titulo', $item ? 'Editar rol' : 'Nuevo rol')

@php
    // Los módulos se agrupan igual que en el menú lateral
    $secciones = [
        'Operación' => ['Operación', 'Dashboard'],
        'Ventas y caja' => ['Pedidos', 'Facturas', 'Pagos', 'Métodos de pago', 'Turnos de caja', 'Reportes'],
        'Personal y acceso' => ['Roles', 'Empleados'],
        'Carta e inventario' => ['Categorías', 'Estaciones', 'Productos', 'Insumos', 'Proveedores', 'Recetas'],
        'Salón y clientes' => ['Mesas', 'Clientes'],
        'Control del sistema' => ['Auditoría', 'Alertas de stock', 'Respaldos', 'Empresa'],
    ];
    $iconos = [
        'Operación' => 'ti-tools-kitchen-2', 'Dashboard' => 'ti-layout-dashboard', 'Pedidos' => 'ti-receipt',
        'Facturas' => 'ti-file-invoice', 'Pagos' => 'ti-cash', 'Métodos de pago' => 'ti-credit-card',
        'Turnos de caja' => 'ti-clock-hour-4', 'Reportes' => 'ti-chart-bar', 'Roles' => 'ti-shield',
        'Empleados' => 'ti-users', 'Categorías' => 'ti-category', 'Estaciones' => 'ti-flame',
        'Productos' => 'ti-soup', 'Insumos' => 'ti-packages', 'Proveedores' => 'ti-truck', 'Recetas' => 'ti-notebook', 'Mesas' => 'ti-armchair',
        'Clientes' => 'ti-user-circle', 'Auditoría' => 'ti-history', 'Alertas de stock' => 'ti-alert-triangle',
        'Respaldos' => 'ti-database-export', 'Empresa' => 'ti-building-store',
    ];
    // Acciones que borran, anulan o exponen datos: se marcan para revisarlas con cuidado
    $sensibles = ['eliminar', 'anular', 'restaurar', 'privacidad', 'supervisar'];

    $asignados = collect($secciones)->flatten()->all();
    $otros = $modulos->keys()->diff($asignados)->values()->all();
    if ($otros) {
        $secciones['Otros'] = $otros;
    }

    $seleccion = old('permisos', $marcados);
    $total = $modulos->flatten()->count();
    // Quien edita solo reparte los permisos que tiene: los demás se ven, pero bloqueados
    $bloqueados = $modulos->flatten()->pluck('clave')->diff($propios)->values()->all();
@endphp

@section('contenido')
    <x-admin.form :action="$item ? route('admin.roles.update', $item->id_rol) : route('admin.roles.store')"
                  :editing="(bool) $item" :cancel="route('admin.roles.index')">

        <x-admin.input name="nombre_rol" label="Nombre del rol" :value="$item->nombre_rol ?? null" required maxlength="50" />

        <div class="permisos" id="permisos-rol">
            <div class="permisos__encabezado">
                <div>
                    <h2 class="permisos__titulo">Permisos del rol <span class="permisos__obligatorio" aria-hidden="true">*</span></h2>
                    <p class="permisos__ayuda">Elija qué puede ver y hacer quien tenga este rol. Los cambios se aplican la próxima vez que cada persona cargue una pantalla.</p>
                </div>
                <div class="permisos__leyendas">
                    <p class="permisos__leyenda"><span class="permiso__etiqueta">Sensible</span> elimina, anula, restaura o expone datos</p>
                    @if ($bloqueados)
                        <p class="permisos__leyenda"><i class="ti ti-lock permisos__candado" aria-hidden="true"></i> usted no tiene ese permiso, así que no puede darlo</p>
                    @endif
                </div>
            </div>

            @error('permisos')
                <p class="permisos__error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i> {{ $message }}</p>
            @enderror

            <div class="permisos__barra">
                <div class="permisos__resumen">
                    <p><strong data-contador>0</strong> de {{ $total - count($bloqueados) }} permisos @if ($bloqueados)<span class="permisos__bloqueados">· {{ count($bloqueados) }} bloqueados</span>@endif</p>
                    <span class="permisos__progreso" aria-hidden="true"><span data-progreso></span></span>
                </div>
                <label class="permisos__buscar">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <span class="sr-only">Buscar permiso</span>
                    <input type="search" placeholder="Buscar permiso…" data-buscar autocomplete="off">
                </label>
                <label class="permisos__todos">
                    <input type="checkbox" data-marcar-todo>
                    <span class="interruptor" aria-hidden="true"></span>
                    {{ $bloqueados ? 'Todos los que puede dar' : 'Todos los permisos' }}
                </label>
            </div>

            <p class="permisos__vacio" data-sin-resultados hidden>Ningún permiso coincide con la búsqueda.</p>

            @foreach ($secciones as $seccion => $nombres)
                @php($presentes = array_values(array_filter($nombres, fn ($m) => $modulos->has($m))))
                @continue($presentes === [])

                <section class="permisos__seccion" data-seccion>
                    <h3 class="permisos__seccion-titulo">{{ $seccion }}</h3>

                    <div class="permisos__grid">
                        @foreach ($presentes as $modulo)
                            <fieldset class="modulo-permisos" data-modulo>
                                <legend class="sr-only">{{ $modulo }}</legend>

                                <div class="modulo-permisos__cabecera">
                                    <span class="modulo-permisos__icono" aria-hidden="true"><i class="ti {{ $iconos[$modulo] ?? 'ti-lock' }}"></i></span>
                                    <span class="modulo-permisos__nombre">{{ $modulo }}</span>
                                    <span class="modulo-permisos__conteo" data-conteo></span>
                                    <i class="ti ti-lock modulo-permisos__candado" aria-hidden="true" title="Usted no tiene ningún permiso de este módulo"></i>
                                    <label class="modulo-permisos__todo" title="Marcar o quitar todo el módulo">
                                        <input type="checkbox" data-marcar-modulo>
                                        <span class="interruptor" aria-hidden="true"></span>
                                        <span class="sr-only">Todo el módulo {{ $modulo }}</span>
                                    </label>
                                </div>

                                <div class="modulo-permisos__lista">
                                    @foreach ($modulos[$modulo] as $permiso)
                                        @php($sensible = in_array(\Illuminate\Support\Str::afterLast($permiso->clave, '.'), $sensibles, true))
                                        @php($bloqueado = in_array($permiso->clave, $bloqueados, true))
                                        <label @class(['permiso', 'permiso--sensible' => $sensible, 'permiso--bloqueado' => $bloqueado]) title="{{ $bloqueado ? 'Usted no tiene este permiso' : $permiso->clave }}" data-permiso data-texto="{{ mb_strtolower($modulo . ' ' . $permiso->descripcion . ' ' . $permiso->clave) }}">
                                            <input type="checkbox" class="permiso__entrada" name="permisos[]" value="{{ $permiso->clave }}" @checked(! $bloqueado && in_array($permiso->clave, $seleccion, true)) @disabled($bloqueado)>
                                            <span class="permiso__marca" aria-hidden="true"><i class="ti {{ $bloqueado ? 'ti-lock' : 'ti-check' }}"></i></span>
                                            <span class="permiso__texto">{{ $permiso->descripcion }}@if ($bloqueado)<span class="sr-only"> (bloqueado: usted no tiene este permiso)</span>@endif</span>
                                            @if ($sensible)
                                                <span class="permiso__etiqueta">Sensible</span>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </x-admin.form>
@endsection

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/roles.css') }}?v={{ @filemtime(public_path('css/modulos/roles.css')) }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/modulos/roles.js') }}?v={{ @filemtime(public_path('js/modulos/roles.js')) }}"></script>
@endpush
