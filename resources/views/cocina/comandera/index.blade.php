@extends('layouts.operativo')

@section('titulo', 'Comandera')
@section('area', 'Cocina')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/sistema/impresora-termica.css') }}?v={{ @filemtime(public_path('css/sistema/impresora-termica.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/comandera.css') }}?v={{ @filemtime(public_path('css/modulos/comandera.css')) }}">
@endpush

@section('contenido')
    <div class="cmd">
        <aside class="cmd-control" aria-label="Control de la comandera">
            <div class="cmd-estado" id="cmd-estado" data-estado="esperando">
                <span class="cmd-estado__luz" aria-hidden="true"></span>
                <p class="cmd-estado__titulo" id="cmd-estado-titulo" role="status" aria-live="polite">Conectando…</p>
                <p class="cmd-estado__detalle">Revisa los pedidos cada pocos segundos. Última revisión: <span class="num" id="cmd-hora">—</span></p>
            </div>

            <label class="cmd-interruptor">
                <span class="cmd-interruptor__texto">
                    <strong>Imprimir solas</strong>
                    <span>Apáguelo para imprimir cada comanda con su botón.</span>
                </span>
                <input type="checkbox" id="cmd-automatica" role="switch" checked>
            </label>

            <div class="cmd-bloque">
                <p class="cmd-bloque__titulo">Impresora de este equipo</p>
                <button type="button" class="cmd-impresora" data-abrir-impresora>
                    <i class="ti ti-printer" aria-hidden="true"></i>
                    <span data-impresora-nombre>Impresora</span>
                    <i class="ti ti-chevron-right cmd-impresora__flecha" aria-hidden="true"></i>
                </button>
            </div>

            @if ($estaciones->count() > 1)
                <fieldset class="cmd-bloque cmd-estaciones">
                    <legend class="cmd-bloque__titulo">Estaciones que imprime este equipo</legend>
                    @foreach ($estaciones as $e)
                        <label class="cmd-estacion">
                            <input type="checkbox" value="{{ $e->id_estacion }}" data-estacion checked>
                            <span>{{ $e->nombre_estacion }}</span>
                        </label>
                    @endforeach
                </fieldset>
            @endif

            <details class="cmd-ayuda">
                <summary>¿Sin impresora USB o Bluetooth?</summary>
                <p>
                    Con la impresora del sistema cada comanda abre el diálogo de impresión. Para que salgan solas, abra Chrome o Edge con
                    <code>--kiosk-printing</code> (acceso directo → Propiedades → Destino) y deje la impresora de la cocina como predeterminada.
                </p>
            </details>
        </aside>

        <div class="cmd-principal">
            @unless ($activa)
                <div class="cmd-aviso" role="alert">
                    <i class="ti ti-info-circle" aria-hidden="true"></i>
                    <span>
                        La comandera está apagada: este negocio usa {{ \App\Support\Modalidad::COCINAS[\App\Support\Modalidad::cocina()] ?? 'otra modalidad' }}.
                        Un administrador la enciende en
                        @accesible(route('admin.modalidad.edit'))<a href="{{ route('admin.modalidad.edit') }}">Modalidad de servicio</a>@else Modalidad de servicio @endaccesible.
                        Aquí solo se pueden reimprimir las comandas recientes.
                    </span>
                </div>
            @endunless

            <section class="cmd-seccion" aria-labelledby="cmd-cola-titulo">
                <h2 class="cmd-titulo" id="cmd-cola-titulo">En cola <span class="cmd-contador num" id="cmd-cola-total">0</span></h2>
                <ul class="cmd-cola" id="cmd-cola"></ul>
                <div class="cmd-vacio" id="cmd-cola-vacia">
                    <i class="ti ti-circle-check" aria-hidden="true"></i>
                    <p>Todo impreso. Las comandas nuevas aparecen aquí y salen solas.</p>
                </div>
            </section>

            <section class="cmd-seccion" aria-labelledby="cmd-impresas-titulo">
                <h2 class="cmd-titulo" id="cmd-impresas-titulo">Impresas en las últimas 3 horas</h2>
                <div class="cmd-tabla-marco">
                    <table class="cmd-tabla">
                        <thead>
                            <tr>
                                <th scope="col">Pedido</th>
                                <th scope="col">Estación</th>
                                <th scope="col">Productos</th>
                                <th scope="col">Impresa</th>
                                <th scope="col"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody id="cmd-impresas"></tbody>
                    </table>
                    <p class="cmd-tabla__vacia" id="cmd-impresas-vacia">Todavía no se ha impreso ninguna.</p>
                </div>
            </section>
        </div>
    </div>

    {{-- Papel para la impresora del sistema (solo se ve al imprimir) --}}
    <section id="cmd-papel" class="cmd-papel" aria-hidden="true"></section>
@endsection

@push('scripts')
    @php
        $datosComandera = [
            'urlEstado' => route('comandera.index'),
            'urlImpresa' => url('/comandera'),
            'csrf' => csrf_token(),
            'intervalo' => config('restaurante.intervalo_actualizacion_ms'),
            'activa' => $activa,
        ];
    @endphp
    <script type="application/json" id="datos-comandera">@json($datosComandera)</script>
    <script src="{{ asset('js/sistema/impresora-termica.js') }}?v={{ @filemtime(public_path('js/sistema/impresora-termica.js')) }}"></script>
    <script src="{{ asset('js/modulos/comandera.js') }}?v={{ @filemtime(public_path('js/modulos/comandera.js')) }}"></script>
@endpush
