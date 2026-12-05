@extends('layouts.operativo')

@section('titulo', 'Comandera')
@section('area', 'Cocina')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/sistema/impresora-termica.css') }}?v={{ @filemtime(public_path('css/sistema/impresora-termica.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/comandera.css') }}?v={{ @filemtime(public_path('css/modulos/comandera.css')) }}">
@endpush

@section('botones')
    <button type="button" class="cmd-boton" data-abrir-impresora title="Elegir la impresora de comandas de este equipo">
        <i class="ti ti-printer" aria-hidden="true"></i> <span data-impresora-nombre>Impresora</span>
    </button>
@endsection

@section('contenido')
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

    <div class="cmd-estado" id="cmd-estado" data-estado="esperando">
        <span class="cmd-estado__luz" aria-hidden="true"></span>
        <div>
            <p class="cmd-estado__titulo" id="cmd-estado-titulo" role="status" aria-live="polite">Conectando…</p>
            <p class="cmd-estado__detalle">
                Deje esta página abierta en el equipo que tiene la impresora. Revisa los pedidos nuevos cada pocos segundos
                (última revisión: <span class="num" id="cmd-hora">—</span>).
            </p>
        </div>
        <label class="cmd-interruptor">
            <input type="checkbox" id="cmd-automatica" checked>
            <span>Imprimir solas</span>
        </label>
    </div>

    @if ($estaciones->count() > 1)
        <fieldset class="cmd-estaciones">
            <legend>Estaciones que imprime este equipo</legend>
            @foreach ($estaciones as $e)
                <label class="cmd-estacion">
                    <input type="checkbox" value="{{ $e->id_estacion }}" data-estacion checked>
                    <span>{{ $e->nombre_estacion }}</span>
                </label>
            @endforeach
        </fieldset>
    @endif

    <div class="cmd-columnas">
        <section aria-labelledby="cmd-cola-titulo">
            <h2 class="cmd-titulo" id="cmd-cola-titulo">En cola <span class="cmd-contador num" id="cmd-cola-total">0</span></h2>
            <ul class="cmd-lista" id="cmd-cola"></ul>
            <p class="cmd-vacio" id="cmd-cola-vacia">No hay comandas por imprimir.</p>
        </section>

        <section aria-labelledby="cmd-impresas-titulo">
            <h2 class="cmd-titulo" id="cmd-impresas-titulo">Impresas en las últimas 3 horas</h2>
            <ul class="cmd-lista" id="cmd-impresas"></ul>
            <p class="cmd-vacio" id="cmd-impresas-vacia">Todavía no se ha impreso ninguna.</p>
        </section>
    </div>

    <details class="cmd-ayuda">
        <summary>¿Sin impresora de tickets USB o Bluetooth?</summary>
        <p>
            Con la «impresora del sistema» cada comanda abre el diálogo de impresión. Para que salgan solas, abra Chrome o Edge con la opción
            <code>--kiosk-printing</code> (acceso directo → Propiedades → Destino) y elija la impresora de la cocina como predeterminada.
        </p>
    </details>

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
