@extends('layouts.operativo')

@section('titulo', 'Caja')
@section('area', 'Caja')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/caja.css') }}?v={{ @filemtime(public_path('css/modulos/caja.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sistema/impresora-termica.css') }}?v={{ @filemtime(public_path('css/sistema/impresora-termica.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sistema/dividir-cuenta.css') }}?v={{ @filemtime(public_path('css/sistema/dividir-cuenta.css')) }}">
@endpush

@section('contenido')

    <div id="tasas-cobro" hidden data-iva="{{ \App\Support\Empresa::tasaIva() }}" data-servicio="{{ \App\Support\Empresa::tasaServicio() }}"></div>
    <x-admin.flash />

    <div class="caja-barra">
        @if (\App\Support\Modalidad::ventaRapida())
            @accesible(route('venta-rapida.index'))
                <a href="{{ route('venta-rapida.index') }}" class="btn-turno btn-turno--principal">
                    <i class="ti ti-bolt"></i> Venta rápida
                </a>
            @endaccesible
        @endif
        <a href="{{ route('caja.facturas') }}" class="btn-turno">
            <i class="ti ti-file-invoice"></i> Facturas emitidas
        </a>
        <button type="button" class="btn-turno" data-abrir-impresora title="Elegir la impresora de tickets de este dispositivo">
            <i class="ti ti-printer"></i> <span data-impresora-nombre>Impresora</span>
        </button>
        <button type="button" id="abrir-cierre" class="btn-turno">
            <i class="ti ti-lock"></i> Cerrar turno
        </button>
    </div>

    <div class="caja-layout">

                <section class="caja-lista">
            <h2 class="caja-titulo">Pedidos pendientes de cobro</h2>
            <p class="caja-subtitulo" id="caja-estado">Selecciona un pedido para cobrar.</p>

            <div class="caja-grid" id="caja-grid">
                @include('cajero.facturas.partials.pedidos')
            </div>
        </section>

                <aside class="cobro-panel">
            <div class="cobro-header">
                <div class="cobro-header-top">
                    <i class="ti ti-cash"></i>
                    <h2>Cobro del pedido</h2>
                </div>
                <div class="cobro-header-pie">
                    <span id="cobro-titulo">Ninguno seleccionado</span>
                </div>
            </div>

            <div class="cobro-body">

                <div id="cobro-vacio" class="cobro-vacio">
                    <i class="ti ti-receipt-2"></i>
                    <span>Selecciona un pedido para cobrar.</span>
                </div>

                <div id="cobro-form" class="cobro-form" hidden>

                    <h3 class="cobro-sub">Productos</h3>
                    <div id="cobro-items"></div>

                    @if ($cajeros->isEmpty())
                        <div class="cobro-alerta">
                            @if ($supervisaCajas)
                                No hay ningún cajero con turno abierto.
                                @accesible(route('admin.turnos.create'))
                                    <a href="{{ route('admin.turnos.create') }}">Abrir un turno</a>
                                @endaccesible
                            @else
                                No tienes un turno de caja abierto.
                                <form method="POST" action="{{ route('caja.turno.abrir') }}" class="cobro-alerta__form">
                                    @csrf
                                    <button type="submit" class="btn-turno"><i class="ti ti-lock-open"></i> Abrir mi turno</button>
                                </form>
                            @endif
                        </div>
                    @endif

                    <label class="cobro-label" for="cobro-cajero">Cajero</label>
                    <select id="cobro-cajero" class="cobro-input">
                        @foreach ($cajeros as $c)
                            <option value="{{ $c->id_empleado }}">{{ $c->nombre }}</option>
                        @endforeach
                    </select>

                    {{-- Cliente: buscar por nombre o cédula, o registrar uno nuevo con la cédula del padrón (js/modulos/clientes-caja.js) --}}
                    <div class="cliente-caja" data-cliente-caja
                        data-buscar="{{ route('caja.clientes.buscar') }}"
                        data-padron="{{ route('caja.clientes.padron', '__CEDULA__') }}"
                        data-crear="{{ route('caja.clientes.store') }}"
                        data-csrf="{{ csrf_token() }}">
                        <input type="hidden" id="cobro-cliente" value="">
                        <label class="cobro-label" for="cliente-buscar">Cliente (opcional, para factura electrónica)</label>

                        <div class="cliente-caja__elegido" data-elegido hidden>
                            <i class="ti ti-user-check" aria-hidden="true"></i>
                            <div class="cliente-caja__datos">
                                <strong data-elegido-nombre></strong>
                                <span class="gris" data-elegido-detalle></span>
                            </div>
                            <button type="button" class="cliente-caja__quitar" data-quitar aria-label="Quitar el cliente"><i class="ti ti-x"></i></button>
                        </div>

                        <div data-buscador>
                            <div class="cliente-caja__fila">
                                <input type="search" id="cliente-buscar" class="cobro-input cliente-caja__texto" data-texto
                                    placeholder="Nombre o cédula" autocomplete="off" maxlength="100">
                                <button type="button" class="cliente-caja__boton" data-buscar aria-label="Buscar cliente"><i class="ti ti-search"></i></button>
                            </div>
                            <ul class="cliente-caja__lista" data-lista></ul>
                            <button type="button" class="cliente-caja__nuevo" data-abrir-nuevo><i class="ti ti-user-plus"></i> Registrar cliente nuevo</button>
                        </div>

                        <div class="cliente-caja__form" data-nuevo hidden>
                            <label class="cobro-label" for="cliente-cedula">Cédula</label>
                            <div class="cliente-caja__fila">
                                <input type="text" id="cliente-cedula" class="cobro-input cliente-caja__texto" data-campo="cedula"
                                    inputmode="numeric" maxlength="20" placeholder="Ej.: 112340567" autocomplete="off">
                                <button type="button" class="cliente-caja__boton cliente-caja__boton--texto" data-consultar><i class="ti ti-id"></i> Consultar</button>
                            </div>
                            <label class="cobro-label" for="cliente-nombre">Nombre</label>
                            <input type="text" id="cliente-nombre" class="cobro-input" data-campo="nombre" maxlength="50" autocomplete="off">
                            <label class="cobro-label" for="cliente-apellido">Apellidos</label>
                            <input type="text" id="cliente-apellido" class="cobro-input" data-campo="apellido" maxlength="50" autocomplete="off">
                            <label class="cobro-label" for="cliente-correo">Correo (recibe la factura)</label>
                            <input type="email" id="cliente-correo" class="cobro-input" data-campo="correo" maxlength="100" autocomplete="off">
                            <label class="cobro-label" for="cliente-telefono">Teléfono (opcional)</label>
                            <input type="tel" id="cliente-telefono" class="cobro-input" data-campo="telefono" maxlength="20" autocomplete="off">
                            <label class="cliente-caja__acepta">
                                <input type="checkbox" data-campo="acepta_privacidad" value="1">
                                <span>El cliente acepta el <a href="{{ route('legal.privacidad') }}" target="_blank" rel="noopener">aviso de privacidad</a></span>
                            </label>
                            <div class="cliente-caja__fila cliente-caja__acciones">
                                <button type="button" class="cliente-caja__guardar" data-guardar><i class="ti ti-device-floppy"></i> Guardar y usar</button>
                                <button type="button" class="cliente-caja__cancelar" data-cancelar>Cancelar</button>
                            </div>
                        </div>

                        <p class="cliente-caja__estado" data-estado role="status" aria-live="polite"></p>
                    </div>

                    @can('caja.descuento')
                        <label class="cobro-label" for="cobro-descuento">Descuento (%)</label>
                        <input type="number" id="cobro-descuento" class="cobro-input" min="0" max="100"
                            step="0.01" value="0">
                    @else
                        <input type="hidden" id="cobro-descuento" value="0">
                    @endcan

                    <div class="cobro-fila"><span class="gris">Subtotal</span><span id="r-subtotal" class="num">{{ \App\Support\Formato::dinero(0) }}</span></div>
                    <div class="cobro-fila"><span class="gris">Descuento</span><span id="r-descuento" class="num">{{ \App\Support\Formato::dinero(0) }}</span></div>
                    <div class="cobro-fila"><span class="gris">{{ \App\Support\Pais::impuesto() }} ({{ \App\Support\Formato::porcentaje(\App\Support\Empresa::tasaIva()) }}%)</span><span id="r-iva" class="num">{{ \App\Support\Formato::dinero(0) }}</span></div>
                    <div class="cobro-fila"><span class="gris">Servicio ({{ \App\Support\Formato::porcentaje(\App\Support\Empresa::tasaServicio()) }}%)</span><span id="r-servicio" class="num">{{ \App\Support\Formato::dinero(0) }}</span></div>
                    <div class="cobro-total"><span>Total</span><span id="r-total" class="num">{{ \App\Support\Formato::dinero(0) }}</span></div>

                    <h3 class="cobro-sub cobro-sub--separado">Pagos</h3>
                    <div id="cobro-pagos"></div>
                    <div class="pagos-acciones">
                        <button type="button" id="agregar-pago" class="btn-agregar-pago">
                            <i class="ti ti-plus" aria-hidden="true"></i> Agregar pago
                        </button>
                        <button type="button" id="dividir-cuenta" class="btn-agregar-pago">
                            <i class="ti ti-users" aria-hidden="true"></i> Dividir cuenta
                        </button>
                    </div>

                    <div class="cobro-fila"><span class="gris">Pagado</span><span id="r-pagado" class="num">{{ \App\Support\Formato::dinero(0) }}</span></div>
                    <div class="cobro-fila"><span class="gris" id="r-dif-label">Falta</span><span
                            id="r-dif" class="num">{{ \App\Support\Formato::dinero(0) }}</span></div>

                    <button type="button" id="btn-cobrar" class="btn-cobrar" disabled><i class="ti ti-printer"></i> <span>Cobrar y emitir factura</span></button>
                </div>
            </div>
        </aside>

    </div>

    {{-- Comprobante provisional: se imprime cuando se cobra en efectivo sin internet (caja.js) --}}
    <section id="ticket-provisional" class="ticket-provisional" aria-hidden="true">
        <p class="ticket-provisional__empresa">{{ \App\Support\Empresa::datos()->nombre_comercial ?? config('app.name') }}</p>
        <p class="ticket-provisional__titulo">COMPROBANTE PROVISIONAL</p>
        <p class="ticket-provisional__aviso">Cobro registrado sin conexión a internet. La factura se emitirá en cuanto vuelva la conexión.</p>
        <p data-tp="pedido"></p>
        <p data-tp="fecha"></p>
        <ul class="ticket-provisional__items" data-tp="items"></ul>
        <dl class="ticket-provisional__totales" data-tp="totales"></dl>
        <p class="ticket-provisional__ref" data-tp="referencia"></p>
    </section>

    <div id="turno-overlay" class="turno-overlay" aria-hidden="true">
        <div class="turno-modal" role="dialog" aria-modal="true" aria-label="Cierre de turno">
            <div class="turno-header">
                <h2>Cierre de turno</h2>
                <button type="button" id="turno-x" class="boton-icono turno-x" aria-label="Cerrar"><i class="ti ti-x"></i></button>
            </div>

            <div class="turno-body">
                @if ($cajeros->isEmpty())
                    <p class="turno-aviso">No hay ningún turno abierto para cerrar.</p>
                @else
                    <label class="cobro-label cobro-label--primero" for="turno-select">Turno / cajero</label>
                    <select id="turno-select" class="cobro-input">
                        @foreach ($cajeros as $c)
                            <option value="{{ $c->id_turno }}">{{ $c->nombre }} (turno #{{ $c->id_turno }})
                            </option>
                        @endforeach
                    </select>

                    <div id="turno-detalle" class="turno-detalle">Cargando...</div>

                    <label class="cobro-label" for="turno-contado">Efectivo contado en caja ({{ \App\Support\Pais::simbolo() }})</label>
                    <input type="number" id="turno-contado" class="cobro-input" min="0" step="0.01"
                        value="0">

                    <div class="cobro-fila">
                        <span class="gris" id="turno-dif-label">Diferencia</span>
                        <span id="turno-dif" class="num">{{ \App\Support\Formato::dinero(0) }}</span>
                    </div>

                    <div class="turno-acciones">
                        <button type="button" id="turno-cancelar" class="btn btn--secundario">Cancelar</button>
                        <button type="button" id="turno-confirmar" class="btn btn--peligro btn-cerrar-turno" disabled>Cerrar turno</button>
                    </div>
                @endif
            </div>
        </div>
    </div>

@endsection

@push('scripts')
    @php
        $datosCaja = [
            'metodos' => $metodos,
            // Sin internet solo se cobra en efectivo (tarjeta y pagos electrónicos necesitan conexión)
            'metodosEfectivo' => $metodos->filter(fn ($m) => stripos($m->nombre_metodo, 'efectivo') !== false)->pluck('id_metodo_pago')->map(fn ($id) => (int) $id)->values(),
            'hayCajero' => $cajeros->isNotEmpty(),
            'urlCobrar' => url('/caja/cobrar'),
            'urlTurnos' => url('/caja/turnos'),
            'urlEstado' => route('caja.index'),
            'csrf' => csrf_token(),
            'intervalo' => config('restaurante.intervalo_actualizacion_ms'),
        ];
    @endphp
    <script type="application/json" id="datos-caja">@json($datosCaja)</script>
    <script src="{{ asset('js/sistema/impresora-termica.js') }}?v={{ @filemtime(public_path('js/sistema/impresora-termica.js')) }}"></script>
    <script src="{{ asset('js/sistema/dividir-cuenta.js') }}?v={{ @filemtime(public_path('js/sistema/dividir-cuenta.js')) }}"></script>
    <script src="{{ asset('js/modulos/caja.js') }}?v={{ @filemtime(public_path('js/modulos/caja.js')) }}"></script>
    <script src="{{ asset('js/modulos/clientes-caja.js') }}?v={{ @filemtime(public_path('js/modulos/clientes-caja.js')) }}"></script>
@endpush
