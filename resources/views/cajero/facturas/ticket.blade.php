@php
    $ancho = request('ancho') === '58' ? 58 : 80;
    $recienEmitido = request()->boolean('nuevo');
    // Espacio de miles que no se parte: en papel de 58 mm un monto nunca queda en dos líneas
    $fmt = fn ($v) => \App\Support\Pais::dinero($v);
    $fecha = \Carbon\Carbon::parse($factura->fecha_hora);
    $codigo = \App\Support\CodigoBarras::code39($factura->numero_factura);
    $textoCodigo = \App\Support\CodigoBarras::texto($factura->numero_factura);
    $empresa = \App\Support\Empresa::datos();
    // Venta de mostrador: sin mesa; lleva el número de orden con que se llama al cliente
    $mostrador = ($factura->tipo_servicio ?? 'MESA') === 'MOSTRADOR';
    $orden = $mostrador ? \App\Http\Controllers\VentaRapidaController::numeroOrden((int) $factura->id_pedido) : null;
    $nombreCliente = $mostrador ? ($factura->nombre_cliente ?? null) : null;
    $lugar = $mostrador ? 'Para llevar' : 'Mesa ' . $factura->numero_mesa;
    $conServicio = ! $mostrador || (float) $factura->servicio > 0;
    // Logo que el restaurante subió en Configuración; sin logo queda el emblema de cubiertos
    $logo = \App\Support\Empresa::logoUrl();
    // Las tasas se deducen de los montos guardados: una factura vieja muestra las tasas con que se cobró
    $base = (float) $factura->subtotal - (float) $factura->descuento;
    $tasa = fn ($monto) => $base > 0 ? rtrim(rtrim(number_format(round((float) $monto / $base * 100, 2), 2, ',', ''), '0'), ',') : '0';

    // Mismo contenido para la impresora térmica (ESC/POS): public/js/sistema/impresora-termica.js
    $ticketTermico = [
        'encabezado' => array_values(array_filter([
            ['texto' => mb_strtoupper($empresa->nombre_comercial), 'negrita' => true, 'grande' => true],
            $empresa->razon_social ? ['texto' => $empresa->razon_social] : null,
            \App\Support\Empresa::identificacionTexto() ? ['texto' => \App\Support\Empresa::identificacionTexto()] : null,
            \App\Support\Empresa::direccionTexto() ? ['texto' => \App\Support\Empresa::direccionTexto()] : null,
            $empresa->telefono ? ['texto' => 'Tel. ' . $empresa->telefono] : null,
            ['texto' => $comprobante ? mb_strtoupper(\App\Support\Fe\Documento::nombre($comprobante->tipo)) : 'COMPROBANTE INTERNO', 'negrita' => true],
            $comprobante && $comprobante->ambiente === 'sandbox' ? ['texto' => 'PRUEBAS · SIN VALIDEZ FISCAL'] : null,
        ])),
        'items' => $items->map(fn ($i) => [
            'cantidad' => (int) $i->cantidad,
            'nombre' => mb_strtoupper($i->nombre_producto),
            'unitario' => (float) $i->precio_unitario,
            'nota' => $i->notas ?: null,
        ])->values(),
        'totales' => [
            ['Subtotal', (float) $factura->subtotal],
            ['Descuento', -(float) $factura->descuento],
            [\App\Support\Pais::impuesto() . ' (' . $tasa($factura->impuesto_ventas) . '%)', (float) $factura->impuesto_ventas],
            ...($conServicio ? [['Servicio (' . $tasa($factura->servicio) . '%)', (float) $factura->servicio]] : []),
        ],
        'total' => ['TOTAL PAGADO', (float) $factura->total],
        'datos' => array_values(array_filter(array_merge(
            [['Comprobante', $factura->numero_factura]],
            $comprobante ? [['Consecutivo', $comprobante->consecutivo]] : [],
            $comprobante && $comprobante->receptor_nombre ? [['Cliente', $comprobante->receptor_nombre]] : [],
            $mostrador ? [['Orden', '#' . $orden . ($nombreCliente ? ' · ' . $nombreCliente : '')], ['Servicio', 'Para llevar']] : [['Mesa', (string) $factura->numero_mesa]],
            [['Cajero', $factura->cajero]],
            $pagos->values()->map(fn ($p, $n) => [$n === 0 ? 'Pagado con' : '', $p->nombre_metodo . ($p->referencia ? ' · ' . $p->referencia : '') . ' · ' . $fmt($p->monto)])->all(),
            [['Vuelto', $fmt($factura->vuelto)], ['Fecha', mb_strtoupper($fecha->locale('es')->translatedFormat('d M Y')) . ' · ' . $fecha->format('H:i')]],
        ))),
        'logo' => $logo,
        'codigo' => $factura->numero_factura,
        'clave' => $comprobante?->clave,
        'pie' => array_values(array_filter([
            $comprobante ? 'Emitido conforme a la resolución MH-DGT-RES-0027-2024 del Ministerio de Hacienda.' : 'Este documento no es un comprobante electrónico de Hacienda.',
            $empresa->mensaje_ticket ?: null,
            config('restaurante.marca.nombre') ? 'Sistema: ' . config('restaurante.marca.nombre') : null,
        ])),
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    @section('titulo', 'Ticket ' . $factura->numero_factura)
    @include('layouts.partials.head')
    <link rel="stylesheet" href="{{ asset('css/modulos/ticket.css') }}?v={{ @filemtime(public_path('css/modulos/ticket.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sistema/impresora-termica.css') }}?v={{ @filemtime(public_path('css/sistema/impresora-termica.css')) }}">
</head>
<body class="ticket-pagina ticket-{{ $ancho }}" data-imprimir="{{ request('imprimir') ? '1' : '0' }}">
    <main class="impresion">
        <section class="impresora" id="impresora" data-fase="{{ $recienEmitido ? 'preparando' : 'reimpresion' }}">
            <div class="impresora__cuerpo">
                <header class="impresora__barra">
                    <span class="impresora__logo{{ $logo ? ' impresora__logo--imagen' : '' }}" aria-hidden="true">
                        @if ($logo)
                            <img src="{{ $logo }}" alt="">
                        @else
                            <svg viewBox="0 0 24 24"><path d="M6 3v6a2 2 0 0 0 1.5 1.94V21h1.2V10.94A2 2 0 0 0 10.2 9V3H9.1v5h-.6V3H7.7v5h-.6V3zM17.6 3c-2.2 1.2-3.2 3.6-3.2 6.4V14h2v7h1.2z" fill="currentColor"/></svg>
                        @endif
                    </span>

                    <nav class="impresora__botones" aria-label="Acciones del ticket">
                        <a href="{{ route('caja.ticket', ['numero' => $factura->numero_factura, 'ancho' => $ancho === 80 ? 58 : 80]) }}" class="pildora" title="Cambiar el ancho del papel">
                            <i class="ti ti-arrows-horizontal"></i> {{ $ancho === 80 ? '58' : '80' }} mm
                        </a>
                        <button type="button" class="pildora" id="imprimir-ticket">
                            <i class="ti ti-printer"></i> Imprimir
                        </button>
                        <button type="button" class="pildora" data-abrir-impresora title="Elegir la impresora de tickets de este dispositivo">
                            <i class="ti ti-settings"></i> <span data-impresora-nombre>Impresora</span>
                        </button>
                        @if ($mostrador && \App\Support\Modalidad::ventaRapida() && auth()->user()?->can('venta_rapida.usar'))
                            <a href="{{ route('venta-rapida.index') }}" class="pildora" data-volver-venta>
                                <i class="ti ti-bolt"></i> Nueva venta
                            </a>
                        @else
                            <a href="{{ route('caja.index') }}" class="pildora">
                                <i class="ti ti-home"></i> Caja
                            </a>
                        @endif
                    </nav>
                </header>

                <div class="impresora__pantalla">
                    <div class="impresora__resumen">
                        <div>
                            <p class="impresora__titulo">Comprobante {{ $factura->numero_factura }}</p>
                            <p class="impresora__detalle">{{ $mostrador ? 'Orden #' . $orden . ($nombreCliente ? ' · ' . $nombreCliente : '') : $lugar }} · {{ $factura->cajero }}</p>
                        </div>
                        <div class="impresora__total">
                            <span>Total</span>
                            <strong class="num">{{ $fmt($factura->total) }}</strong>
                        </div>
                    </div>

                    <p class="impresora__estado" role="status" aria-live="polite">
                        <span class="impresora__indicador" aria-hidden="true">
                            <span class="impresora__giro"></span>
                            <svg class="impresora__check" viewBox="0 0 20 20"><circle cx="10" cy="10" r="10"/><path d="M5.8 10.4l2.7 2.7 5.7-5.9"/></svg>
                        </span>
                        <span id="impresora-estado"
                            data-preparando="Preparando el ticket"
                            data-imprimiendo="Imprimiendo el ticket"
                            data-completo="Cobro completado"
                            data-reimpresion="Ticket listo para reimprimir">{{ $recienEmitido ? 'Preparando el ticket' : 'Ticket listo para reimprimir' }}</span>
                    </p>
                </div>

                <div class="impresora__ranura" aria-hidden="true"></div>
            </div>

            <div class="impresora__salida">
                <article class="ticket" id="ticket" aria-label="Comprobante interno {{ $factura->numero_factura }}">
                    @if ($logo)
                        <div class="ticket__logo ticket__logo--imagen">
                            <img src="{{ $logo }}" alt="Logo de {{ $empresa->nombre_comercial }}">
                        </div>
                    @else
                        <div class="ticket__logo" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M6 3v6a2 2 0 0 0 1.5 1.94V21h1.2V10.94A2 2 0 0 0 10.2 9V3H9.1v5h-.6V3H7.7v5h-.6V3zM17.6 3c-2.2 1.2-3.2 3.6-3.2 6.4V14h2v7h1.2z" fill="currentColor"/></svg>
                        </div>
                    @endif
                    <p class="ticket__nombre">{{ mb_strtoupper($empresa->nombre_comercial) }}</p>
                    @if ($empresa->razon_social)<p class="ticket__suave ticket__centro">{{ $empresa->razon_social }}</p>@endif
                    @if (\App\Support\Empresa::identificacionTexto())<p class="ticket__suave ticket__centro">{{ \App\Support\Empresa::identificacionTexto() }}</p>@endif
                    @if (\App\Support\Empresa::direccionTexto())<p class="ticket__suave ticket__centro">{{ \App\Support\Empresa::direccionTexto() }}</p>@endif
                    @if ($empresa->telefono)<p class="ticket__suave ticket__centro">Tel. {{ $empresa->telefono }}</p>@endif
                    @if ($comprobante)
                        <p class="ticket__suave ticket__centro">{{ mb_strtoupper(\App\Support\Fe\Documento::nombre($comprobante->tipo)) }}</p>
                        @if ($comprobante->ambiente === 'sandbox')<p class="ticket__suave ticket__centro">PRUEBAS · SIN VALIDEZ FISCAL</p>@endif
                    @else
                        <p class="ticket__suave ticket__centro">COMPROBANTE INTERNO</p>
                    @endif

                    <div class="ticket__linea"></div>

                    @foreach ($items as $i)
                        <div class="ticket__producto">
                            <div class="ticket__fila ticket__fila--fuerte">
                                <span>{{ $i->cantidad }} × {{ mb_strtoupper($i->nombre_producto) }}</span>
                                <span>{{ $fmt($i->cantidad * $i->precio_unitario) }}</span>
                            </div>
                            <div class="ticket__suave">{{ $fmt($i->precio_unitario) }} c/u</div>
                            @if ($i->notas)
                                <div class="ticket__nota">* {{ $i->notas }}</div>
                            @endif
                        </div>
                    @endforeach

                    <div class="ticket__linea"></div>

                    <div class="ticket__fila ticket__fila--suave"><span>Subtotal</span><span>{{ $fmt($factura->subtotal) }}</span></div>
                    <div class="ticket__fila ticket__fila--suave"><span>Descuento</span><span>-{{ $fmt($factura->descuento) }}</span></div>
                    <div class="ticket__fila ticket__fila--suave"><span>{{ \App\Support\Pais::impuesto() }} ({{ $tasa($factura->impuesto_ventas) }}%)</span><span>{{ $fmt($factura->impuesto_ventas) }}</span></div>
                    @if ($conServicio)
                        <div class="ticket__fila ticket__fila--suave"><span>Servicio ({{ $tasa($factura->servicio) }}%)</span><span>{{ $fmt($factura->servicio) }}</span></div>
                    @endif

                    <div class="ticket__fila ticket__total"><span>TOTAL PAGADO</span><span>{{ $fmt($factura->total) }}</span></div>

                    <div class="ticket__linea"></div>

                    <dl class="ticket__datos">
                        <dt>Comprobante</dt><dd>{{ $factura->numero_factura }}</dd>
                        @if ($comprobante)
                            <dt>Consecutivo</dt><dd>{{ $comprobante->consecutivo }}</dd>
                            @if ($comprobante->receptor_nombre)<dt>Cliente</dt><dd>{{ $comprobante->receptor_nombre }}</dd>@endif
                        @endif
                        @if ($mostrador)
                            <dt>Orden</dt><dd>#{{ $orden }}@if ($nombreCliente) · {{ $nombreCliente }}@endif</dd>
                            <dt>Servicio</dt><dd>Para llevar</dd>
                        @else
                            <dt>Mesa</dt><dd>{{ $factura->numero_mesa }}</dd>
                        @endif
                        <dt>Cajero</dt><dd>{{ $factura->cajero }}</dd>
                        @foreach ($pagos as $p)
                            <dt>{{ $loop->first ? 'Pagado con' : '' }}</dt>
                            <dd>{{ $p->nombre_metodo }}@if ($p->referencia) · {{ $p->referencia }}@endif · {{ $fmt($p->monto) }}</dd>
                        @endforeach
                        <dt>Vuelto</dt><dd>{{ $fmt($factura->vuelto) }}</dd>
                        <dt>Fecha</dt><dd>{{ mb_strtoupper($fecha->locale('es')->translatedFormat('d M Y')) }} · {{ $fecha->format('H:i') }}</dd>
                    </dl>

                    <div class="ticket__codigo">
                        <svg viewBox="0 0 {{ $codigo['ancho'] }} 40" width="{{ $codigo['ancho'] * 1.5 }}" height="46" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="Código de barras {{ $textoCodigo }}">
                            @foreach ($codigo['barras'] as $barra)<rect x="{{ $barra['x'] }}" width="{{ $barra['ancho'] }}" height="40"/>@endforeach
                        </svg>
                        <span>{{ $textoCodigo }}</span>
                    </div>

                    @if ($comprobante)
                        <p class="ticket__aviso">Clave numérica</p>
                        <p class="ticket__clave">{{ $comprobante->clave }}</p>
                        <p class="ticket__aviso">Emitido conforme a la resolución MH-DGT-RES-0027-2024 del Ministerio de Hacienda.</p>
                    @else
                        <p class="ticket__aviso">Este documento no es un comprobante electrónico de Hacienda.</p>
                    @endif
                    @if ($empresa->mensaje_ticket)<p class="ticket__gracias">{{ $empresa->mensaje_ticket }}</p>@endif
                    @if (config('restaurante.marca.nombre'))<p class="ticket__aviso">Sistema: {{ config('restaurante.marca.nombre') }}</p>@endif
                </article>
            </div>
        </section>
    </main>

    <script type="application/json" id="ticket-termico">@json($ticketTermico)</script>
    <script src="{{ asset('js/sistema/app.js') }}"></script>
    <script src="{{ asset('js/sistema/impresora-termica.js') }}?v={{ @filemtime(public_path('js/sistema/impresora-termica.js')) }}"></script>
    <script src="{{ asset('js/modulos/ticket.js') }}?v={{ @filemtime(public_path('js/modulos/ticket.js')) }}"></script>
</body>
</html>
