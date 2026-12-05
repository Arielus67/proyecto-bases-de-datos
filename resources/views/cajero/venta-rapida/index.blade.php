@extends('layouts.operativo')

@section('titulo', 'Venta rápida')
@section('area', 'Mostrador')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/venta-rapida.css') }}?v={{ @filemtime(public_path('css/modulos/venta-rapida.css')) }}">
@endpush

@section('botones')
    <div class="vr-barra">
        @accesible(route('caja.facturas'))
            <a href="{{ route('caja.facturas') }}" class="vr-boton-barra"><i class="ti ti-file-invoice" aria-hidden="true"></i> Facturas emitidas</a>
        @endaccesible
        @accesible(route('caja.index'))
            <a href="{{ route('caja.index') }}" class="vr-boton-barra"><i class="ti ti-cash" aria-hidden="true"></i> Caja y cierre de turno</a>
        @endaccesible
    </div>
@endsection

@section('contenido')
    <x-admin.flash />

    @unless ($turnoAbierto)
        <div class="vr-aviso" role="alert">
            <i class="ti ti-lock" aria-hidden="true"></i>
            <span>No tiene un turno de caja abierto, así que no puede cobrar. Un cajero abre su turno al entrar; un administrador lo abre en
                @accesible(route('admin.turnos.create'))<a href="{{ route('admin.turnos.create') }}">Turnos de caja</a>@else Turnos de caja @endaccesible.</span>
        </div>
    @endunless

    @if ($conPantalla)
        <section class="vr-entregas" id="vr-entregas" aria-live="polite" aria-label="Pedidos para entregar">
            @include('cajero.venta-rapida.partials.entregas')
        </section>
    @endif

    <div class="vr-layout">
        <section class="vr-catalogo" aria-labelledby="vr-catalogo-titulo">
            <h2 id="vr-catalogo-titulo" class="sr-only">Productos</h2>

            <div class="vr-herramientas">
                <div class="vr-busqueda">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="search" id="vr-buscar" placeholder="Buscar producto (tecla /)" autocomplete="off" aria-label="Buscar producto"
                        aria-describedby="vr-ayuda-teclas">
                </div>
                <p id="vr-ayuda-teclas" class="vr-ayuda-teclas">
                    <kbd>/</kbd> buscar · <kbd>Enter</kbd> agrega el primero · <kbd>Ctrl</kbd>+<kbd>Enter</kbd> cobrar · <kbd>Esc</kbd> limpiar
                </p>
            </div>

            @if ($categorias->isNotEmpty())
                <div class="vr-categorias" role="group" aria-label="Filtrar por categoría">
                    <button type="button" class="vr-chip activa" data-categoria="todas" aria-pressed="true">Todos</button>
                    @foreach ($categorias as $categoria)
                        <button type="button" class="vr-chip" data-categoria="{{ $categoria['id'] }}" aria-pressed="false">{{ $categoria['nombre'] }}</button>
                    @endforeach
                </div>
            @endif

            <div class="vr-productos" id="vr-productos">
                @forelse ($categorias as $categoria)
                    @foreach ($categoria['productos'] as $producto)
                        <button type="button" class="vr-producto" data-producto
                            data-id="{{ $producto->id_producto }}"
                            data-nombre="{{ $producto->nombre_producto }}"
                            data-precio="{{ $producto->precio }}"
                            data-categoria="{{ $categoria['id'] }}">
                            @if ($producto->url_imagen)
                                <img src="{{ $producto->url_imagen }}" alt="" loading="lazy" decoding="async">
                            @else
                                <span class="vr-producto__icono" aria-hidden="true"><i class="ti ti-tools-kitchen-2"></i></span>
                            @endif
                            <span class="vr-producto__nombre">{{ $producto->nombre_producto }}</span>
                            <span class="vr-producto__precio num">@colones($producto->precio)</span>
                            <span class="vr-producto__cantidad num" data-cantidad hidden></span>
                        </button>
                    @endforeach
                @empty
                    <p class="vr-vacio">No hay productos activos. Agréguelos en Productos.</p>
                @endforelse
            </div>
            <p id="vr-sin-resultados" class="vr-vacio" hidden>Ningún producto coincide con la búsqueda.</p>
        </section>

        <aside class="vr-cuenta" aria-labelledby="vr-cuenta-titulo">
            <div class="vr-cuenta__cabeza">
                <h2 id="vr-cuenta-titulo"><i class="ti ti-shopping-bag" aria-hidden="true"></i> Venta</h2>
                <button type="button" class="vr-limpiar" id="vr-vaciar" disabled>Vaciar</button>
            </div>

            <ul class="vr-lineas" id="vr-lineas" aria-live="polite"></ul>
            <p class="vr-lineas-vacio" id="vr-lineas-vacio">Toque los productos que se vendieron.</p>

            <div class="vr-cuenta__cuerpo">
                <label class="vr-etiqueta" for="vr-nombre">Nombre para llamar al cliente <span>(opcional)</span></label>
                <input type="text" id="vr-nombre" class="vr-campo" maxlength="60" autocomplete="off" placeholder="Ej.: Ana">

                @can('caja.descuento')
                    <label class="vr-etiqueta" for="vr-descuento">Descuento (%)</label>
                    <input type="number" id="vr-descuento" class="vr-campo" min="0" max="100" step="0.01" value="0" inputmode="decimal">
                @else
                    <input type="hidden" id="vr-descuento" value="0">
                @endcan

                <dl class="vr-totales">
                    <div><dt>Subtotal</dt><dd class="num" id="vr-subtotal">₡0,00</dd></div>
                    <div data-fila-descuento hidden><dt>Descuento</dt><dd class="num" id="vr-monto-descuento">₡0,00</dd></div>
                    <div><dt>IVA ({{ \App\Support\Formato::porcentaje(\App\Support\Empresa::tasaIva()) }}%)</dt><dd class="num" id="vr-iva">₡0,00</dd></div>
                    <div class="vr-totales__total"><dt>Total</dt><dd class="num" id="vr-total">₡0,00</dd></div>
                </dl>

                <fieldset class="vr-pago">
                    <legend class="vr-etiqueta">Forma de pago</legend>
                    <div class="vr-metodos" id="vr-metodos">
                        @foreach ($metodos as $m)
                            <label class="vr-metodo">
                                <input type="radio" name="vr-metodo" value="{{ $m->id_metodo_pago }}"
                                    data-efectivo="{{ stripos($m->nombre_metodo, 'efectivo') !== false ? '1' : '0' }}" @checked($loop->first)>
                                <span>{{ $m->nombre_metodo }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div id="vr-efectivo">
                        <label class="vr-etiqueta" for="vr-recibido">Recibido (₡)</label>
                        <input type="number" id="vr-recibido" class="vr-campo vr-campo--grande num" min="0" step="0.01" inputmode="decimal" placeholder="Exacto">
                        <div class="vr-billetes" id="vr-billetes" aria-label="Montos rápidos">
                            @foreach ([1000, 2000, 5000, 10000, 20000] as $billete)
                                <button type="button" class="vr-billete num" data-billete="{{ $billete }}" aria-label="Suma @colones($billete)">₡{{ number_format($billete / 1000, 0) }} mil</button>
                            @endforeach
                        </div>
                        <p class="vr-vuelto">Vuelto: <strong class="num" id="vr-vuelto">₡0,00</strong></p>
                    </div>

                    <div id="vr-referencia-caja" hidden>
                        <label class="vr-etiqueta" for="vr-referencia">Referencia <span>(comprobante, últimos dígitos)</span></label>
                        <input type="text" id="vr-referencia" class="vr-campo" maxlength="100" autocomplete="off">
                    </div>
                </fieldset>

                <label class="vr-casilla">
                    <input type="checkbox" id="vr-abrir-ticket" checked>
                    <span>Mostrar el ticket al cobrar</span>
                </label>

                <button type="button" class="vr-cobrar" id="vr-cobrar" disabled>
                    <i class="ti ti-cash" aria-hidden="true"></i> <span id="vr-cobrar-texto">Cobrar</span>
                </button>
                @if ($conComandera)
                    <p class="vr-nota"><i class="ti ti-printer" aria-hidden="true"></i> La comanda sale en la comandera de la cocina.</p>
                @elseif ($conPantalla)
                    <p class="vr-nota"><i class="ti ti-device-desktop" aria-hidden="true"></i> El pedido aparece en la pantalla de cocina.</p>
                @endif
            </div>
        </aside>
    </div>

    <div class="vr-hecho" id="vr-hecho" role="status" aria-live="assertive" hidden>
        <div class="vr-hecho__caja">
            <p class="vr-hecho__etiqueta">Venta cobrada</p>
            <p class="vr-hecho__orden">Orden <strong class="num" id="vr-hecho-orden"></strong></p>
            <p class="vr-hecho__vuelto" id="vr-hecho-vuelto"></p>
            <div class="vr-hecho__acciones">
                <a href="#" class="vr-boton-barra" id="vr-hecho-ticket"><i class="ti ti-printer" aria-hidden="true"></i> Ver e imprimir el ticket</a>
                <button type="button" class="vr-cobrar vr-cobrar--compacto" id="vr-hecho-nueva"><i class="ti ti-plus" aria-hidden="true"></i> Nueva venta</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $datosVenta = [
            'urlGuardar' => route('venta-rapida.store'),
            'urlEstado' => route('venta-rapida.index'),
            'urlEntregar' => url('/venta-rapida'),
            'csrf' => csrf_token(),
            'iva' => \App\Support\Empresa::tasaIva(),
            'turnoAbierto' => $turnoAbierto,
            'intervalo' => config('restaurante.intervalo_actualizacion_ms'),
            'sondear' => $conPantalla,
        ];
    @endphp
    <script type="application/json" id="datos-venta-rapida">@json($datosVenta)</script>
    <script src="{{ asset('js/modulos/venta-rapida.js') }}?v={{ @filemtime(public_path('js/modulos/venta-rapida.js')) }}"></script>
@endpush
