@extends('layouts.operativo')

@section('titulo', 'Venta rápida')
@section('area', 'Mostrador')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/sistema/dividir-cuenta.css') }}?v={{ @filemtime(public_path('css/sistema/dividir-cuenta.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/venta-rapida.css') }}?v={{ @filemtime(public_path('css/modulos/venta-rapida.css')) }}">
@endpush

@section('botones')
    <div class="vr-barra">
        @accesible(route('caja.facturas'))
            <a href="{{ route('caja.facturas') }}" class="vr-boton-barra"><i class="ti ti-file-invoice" aria-hidden="true"></i> Facturas<span class="vr-boton-barra__extra"> emitidas</span></a>
        @endaccesible
        @accesible(route('caja.index'))
            <a href="{{ route('caja.index') }}" class="vr-boton-barra"><i class="ti ti-cash" aria-hidden="true"></i> Caja<span class="vr-boton-barra__extra"> y cierre de turno</span></a>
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

    <div class="vr">
        <section class="vr-catalogo" aria-labelledby="vr-catalogo-titulo">
            <h2 id="vr-catalogo-titulo" class="sr-only">Productos</h2>

            <div class="vr-herramientas">
                <div class="vr-busqueda">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="search" id="vr-buscar" placeholder="Buscar producto" autocomplete="off" aria-label="Buscar producto"
                        aria-describedby="vr-ayuda-teclas">
                    <kbd class="vr-busqueda__tecla" aria-hidden="true">/</kbd>
                </div>
                @if ($categorias->isNotEmpty())
                    <div class="vr-categorias" role="group" aria-label="Filtrar por categoría">
                        <button type="button" class="vr-chip activa" data-categoria="todas" aria-pressed="true">Todos</button>
                        @foreach ($categorias as $categoria)
                            <button type="button" class="vr-chip" data-categoria="{{ $categoria['id'] }}" aria-pressed="false">{{ $categoria['nombre'] }}</button>
                        @endforeach
                    </div>
                @endif
            </div>
            <p id="vr-ayuda-teclas" class="sr-only">Enter agrega el primer producto de la búsqueda; Control más Enter cobra.</p>

            @if ($conPantalla)
                <section class="vr-entregas" id="vr-entregas" aria-live="polite" aria-label="Pedidos para llevar">
                    @include('cajero.venta-rapida.partials.entregas')
                </section>
            @endif

            <div class="vr-productos" id="vr-productos">
                @forelse ($categorias as $categoria)
                    @foreach ($categoria['productos'] as $producto)
                        <button type="button" class="vr-producto" data-producto
                            data-id="{{ $producto->id_producto }}"
                            data-nombre="{{ $producto->nombre_producto }}"
                            data-precio="{{ $producto->precio }}"
                            data-categoria="{{ $categoria['id'] }}">
                            <span class="vr-producto__imagen" aria-hidden="true">
                                @if ($producto->url_imagen)
                                    <img src="{{ $producto->url_imagen }}" alt="" loading="lazy" decoding="async">
                                @else
                                    <i class="ti ti-tools-kitchen-2"></i>
                                @endif
                            </span>
                            <span class="vr-producto__nombre">{{ $producto->nombre_producto }}</span>
                            <span class="vr-producto__precio num">@dinero($producto->precio)</span>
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
            <header class="vr-cuenta__cabeza">
                <h2 id="vr-cuenta-titulo">Venta <span class="vr-cuenta__conteo num" id="vr-conteo" hidden></span></h2>
                {{-- Solo en pantallas angostas, donde la venta es una barra fija abajo --}}
                <button type="button" class="vr-cuenta__desplegar" id="vr-ver-lineas" aria-expanded="false" aria-controls="vr-lineas">
                    <span>Ver productos</span> <i class="ti ti-chevron-up" aria-hidden="true"></i>
                </button>
                <button type="button" class="vr-limpiar" id="vr-vaciar" disabled>Vaciar</button>
            </header>

            <ul class="vr-lineas" id="vr-lineas" aria-live="polite"></ul>
            <div class="vr-lineas-vacio" id="vr-lineas-vacio">
                <i class="ti ti-hand-finger" aria-hidden="true"></i>
                <p>Toque los productos que se vendieron, o búsquelos con <kbd>/</kbd>.</p>
            </div>

            <footer class="vr-cuenta__pie">
                <div class="vr-cuenta__total">
                    <span>Total</span>
                    <strong class="num" id="vr-total-cuenta">{{ \App\Support\Formato::dinero(0) }}</strong>
                </div>
                <button type="button" class="vr-cobrar" id="vr-abrir-cobro" disabled aria-haspopup="dialog" aria-controls="vr-cobro">
                    <i class="ti ti-cash" aria-hidden="true"></i> Cobrar
                </button>
            </footer>
        </aside>
    </div>

    {{-- Cobro: panel lateral con el nombre, el descuento y los pagos (uno, varios o la cuenta dividida) --}}
    <dialog class="vr-cobro" id="vr-cobro" aria-labelledby="vr-cobro-titulo">
        <header class="vr-cobro__cabeza">
            <h2 id="vr-cobro-titulo">Cobrar</h2>
            <button type="button" class="vr-cobro__cerrar" id="vr-cerrar-cobro" aria-label="Volver a la venta"><i class="ti ti-x" aria-hidden="true"></i></button>
        </header>

        <div class="vr-cobro__cuerpo">
            <div class="vr-cobro__total">
                <span>Total a cobrar</span>
                <strong class="num" id="vr-total">{{ \App\Support\Formato::dinero(0) }}</strong>
            </div>
            <dl class="vr-totales">
                <div><dt>Subtotal</dt><dd class="num" id="vr-subtotal">{{ \App\Support\Formato::dinero(0) }}</dd></div>
                <div data-fila-descuento hidden><dt>Descuento</dt><dd class="num" id="vr-monto-descuento">{{ \App\Support\Formato::dinero(0) }}</dd></div>
                <div><dt>{{ \App\Support\Pais::impuesto() }} ({{ \App\Support\Formato::porcentaje(\App\Support\Empresa::tasaIva()) }}%)</dt><dd class="num" id="vr-iva">{{ \App\Support\Formato::dinero(0) }}</dd></div>
            </dl>

            <div class="vr-campos">
                <div class="vr-campo-grupo">
                    <label class="vr-etiqueta" for="vr-nombre">Nombre para llamar <span>(opcional)</span></label>
                    <input type="text" id="vr-nombre" class="vr-campo" maxlength="60" autocomplete="off" placeholder="Ej.: Ana">
                </div>
                @can('caja.descuento')
                    <div class="vr-campo-grupo vr-campo-grupo--corto">
                        <label class="vr-etiqueta" for="vr-descuento">Descuento (%)</label>
                        <input type="number" id="vr-descuento" class="vr-campo num" min="0" max="100" step="0.01" value="0" inputmode="decimal">
                    </div>
                @else
                    <input type="hidden" id="vr-descuento" value="0">
                @endcan
            </div>

            <section class="vr-pagos" aria-labelledby="vr-pagos-titulo">
                <h3 class="vr-pagos__titulo" id="vr-pagos-titulo">Pago</h3>
                <ol class="vr-pagos__lista" id="vr-pagos"></ol>
                <div class="vr-pagos__acciones">
                    <button type="button" class="vr-accion" id="vr-otro-pago"><i class="ti ti-plus" aria-hidden="true"></i> Combinar con otro pago</button>
                    <button type="button" class="vr-accion" id="vr-dividir"><i class="ti ti-users" aria-hidden="true"></i> Dividir cuenta</button>
                </div>
                <p class="vr-saldo" id="vr-saldo" aria-live="polite"></p>
            </section>
        </div>

        <footer class="vr-cobro__pie">
            <label class="vr-casilla">
                <input type="checkbox" id="vr-abrir-ticket" checked>
                <span>Mostrar el ticket al cobrar</span>
            </label>
            <button type="button" class="vr-cobrar" id="vr-cobrar" disabled>
                <i class="ti ti-check" aria-hidden="true"></i> <span id="vr-cobrar-texto">Cobrar</span>
            </button>
            @if ($conComandera)
                <p class="vr-nota"><i class="ti ti-printer" aria-hidden="true"></i> La comanda sale en la comandera de la cocina.</p>
            @elseif ($conPantalla)
                <p class="vr-nota"><i class="ti ti-device-desktop" aria-hidden="true"></i> El pedido aparece en la pantalla de cocina.</p>
            @endif
        </footer>
    </dialog>

    <div class="vr-hecho" id="vr-hecho" role="status" aria-live="assertive" hidden>
        <div class="vr-hecho__caja">
            <p class="vr-hecho__etiqueta"><i class="ti ti-circle-check" aria-hidden="true"></i> Venta cobrada</p>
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
            'metodos' => $metodos->map(fn ($m) => [
                'id' => (int) $m->id_metodo_pago,
                'nombre' => $m->nombre_metodo,
                'efectivo' => stripos($m->nombre_metodo, 'efectivo') !== false,
            ])->sortByDesc('efectivo')->values(),
            'billetes' => \App\Support\Pais::datos()['billetes'],
        ];
    @endphp
    <script type="application/json" id="datos-venta-rapida">@json($datosVenta)</script>
    <script src="{{ asset('js/sistema/dividir-cuenta.js') }}?v={{ @filemtime(public_path('js/sistema/dividir-cuenta.js')) }}"></script>
    <script src="{{ asset('js/modulos/venta-rapida.js') }}?v={{ @filemtime(public_path('js/modulos/venta-rapida.js')) }}"></script>
@endpush
