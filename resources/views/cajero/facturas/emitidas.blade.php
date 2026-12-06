@extends('layouts.operativo')

@section('titulo', 'Facturas emitidas')
@section('area', 'Caja')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/caja.css') }}">
    <link rel="stylesheet" href="{{ asset('css/sistema/buscador-tabla.css') }}?v={{ @filemtime(public_path('css/sistema/buscador-tabla.css')) }}">
@endpush

@section('contenido')

    <div class="caja-barra">
        <a href="{{ route('caja.index') }}" class="btn-turno">
            <i class="ti ti-arrow-left"></i> Volver a caja
        </a>
    </div>

    <section class="caja-lista">
        <h2 class="caja-titulo">{{ $termino === null ? 'Facturas de los últimos 7 días' : 'Resultados de los últimos 90 días' }}</h2>
        <p class="caja-subtitulo">Selecciona una factura para ver o reimprimir su ticket.</p>

        <form method="GET" action="{{ route('caja.facturas') }}" class="buscador-tabla" role="search">
            <label for="buscar-factura" class="sr-only">Buscar por número de factura o mesa</label>
            <div class="buscador-tabla__campo">
                <i class="ti ti-search" aria-hidden="true"></i>
                <input type="search" id="buscar-factura" name="q" value="{{ $termino }}" placeholder="Buscar por número de factura o mesa" maxlength="100" autocomplete="off" enterkeyhint="search">
            </div>
            <button type="submit" class="buscador-tabla__boton">Buscar</button>
            @if ($termino !== null)
                <a href="{{ route('caja.facturas') }}" class="buscador-tabla__quitar"><i class="ti ti-x" aria-hidden="true"></i> Quitar búsqueda</a>
            @endif
        </form>

        <div class="caja-grid">
            @forelse ($facturas as $f)
                <a href="{{ route('caja.ticket', $f->numero_factura) }}" class="pedido-card pedido-card--enlace">
                    <div class="pedido-top">
                        <i class="ti ti-file-invoice"></i>
                        <span class="pedido-estado">{{ $f->estado }}</span>
                    </div>
                    <h3 class="pedido-mesa">{{ $f->numero_factura }}</h3>
                    <p class="pedido-info">{{ \App\Support\Modalidad::lugar($f->numero_mesa !== null ? (int) $f->numero_mesa : null, $f->tipo_servicio ?? null, $f->nombre_cliente ?? null) }} · Turno #{{ $f->id_turno }} · {{ \Carbon\Carbon::parse($f->fecha_hora)->format('d/m/Y H:i') }}</p>
                    <p class="pedido-total num">{{ \App\Support\Pais::simbolo() }}<span data-odometro>{{ \App\Support\Pais::numero($f->total) }}</span></p>
                </a>
            @empty
                <div class="caja-vacio">
                    <i class="ti ti-file-off"></i>
                    @if ($termino !== null)
                        <p class="caja-vacio-titulo">No encontramos «{{ $termino }}»</p>
                        <p>Revise el número de la factura o de la mesa.</p>
                    @else
                        <p class="caja-vacio-titulo">No hay facturas recientes</p>
                        <p>Las facturas que emitas aparecerán aquí.</p>
                    @endif
                </div>
            @endforelse
        </div>
    </section>

@endsection
