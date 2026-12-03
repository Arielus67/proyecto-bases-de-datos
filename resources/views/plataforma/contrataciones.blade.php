@extends('plataforma.marco')

@section('titulo', 'Contrataciones')

@php
    $filtrosEstado = ['' => 'Todas', 'PAGADA' => 'Pagadas', 'PENDIENTE' => 'Pendientes', 'RECHAZADA' => 'Rechazadas'];
    $tipos = ['NUEVA' => 'Alta', 'RENOVACION' => 'Renovación', 'PREVIA' => 'Previa'];
@endphp

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Contrataciones</h1>
            <p>Pagos de planes desde la página comercial y renovaciones desde «Mi plan». Montos con IVA, en la moneda en que se cobró cada uno.</p>
        </div>
    </header>

    <div class="filtros">
        <nav class="segmentado" aria-label="Filtrar por estado del pago">
            @foreach ($filtrosEstado as $clave => $texto)
                <a href="{{ route('plataforma.contrataciones', array_filter(['estado' => $clave])) }}" @if (($estado ?? '') === $clave) aria-current="true" @endif>{{ $texto }}</a>
            @endforeach
        </nav>
    </div>

    <section class="tarjeta" aria-label="Lista de contrataciones">
        <div class="tabla-envoltura">
            <table class="tabla">
                <thead>
                    <tr>
                        <th scope="col">Orden</th>
                        <th scope="col">Restaurante</th>
                        <th scope="col">Contacto</th>
                        <th scope="col">Plan</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Estado</th>
                        <th scope="col" class="numero">Total</th>
                        <th scope="col" class="numero">Fecha</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($contrataciones as $c)
                        <tr>
                            <td class="cifra sin-corte">{{ $c->numero_orden }}</td>
                            <td>
                                @if ($c->empresa)
                                    <a class="tabla__principal" href="{{ route('plataforma.empresas.show', $c->empresa) }}">{{ $c->empresa->nombre }}</a>
                                @else
                                    {{ $c->nombre_restaurante }}
                                @endif
                            </td>
                            <td>{{ $c->nombre_contacto }} {{ $c->apellido_contacto }}<span class="tabla__secundario">{{ $c->correo }}</span></td>
                            <td>{{ $planes[$c->plan]['nombre'] ?? ucfirst($c->plan) }}<span class="tabla__secundario">{{ $c->periodo }}@if ($c->usuarios_extra) · {{ $c->usuarios_extra }} {{ $c->usuarios_extra === 1 ? 'usuario extra' : 'usuarios extra' }}@endif</span></td>
                            <td @if (($c->tipo ?? '') === 'PREVIA') title="Pagada antes de que existiera la plataforma multiempresa" @endif>{{ $tipos[$c->tipo ?? 'NUEVA'] ?? $c->tipo }}</td>
                            <td><span class="estado estado--{{ strtolower($c->estado) }}">{{ ucfirst(strtolower($c->estado)) }}</span></td>
                            <td class="numero cifra">{{ \App\Support\Formato::monto($c->total, $c->moneda) }}</td>
                            <td class="numero"><span class="cifra">{{ ($c->fecha_pago ?? $c->fecha_creacion)?->format('d/m/Y') }}</span><span class="tabla__secundario cifra">{{ ($c->fecha_pago ?? $c->fecha_creacion)?->format('H:i') }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="vacio"><i class="ti ti-receipt" aria-hidden="true"></i>No hay contrataciones con ese filtro.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($contrataciones->hasPages())
            <nav class="paginacion" aria-label="Páginas">
                <span>Página <span class="cifra">{{ $contrataciones->currentPage() }}</span> de <span class="cifra">{{ $contrataciones->lastPage() }}</span></span>
                <div>
                    @if ($contrataciones->previousPageUrl())
                        <a class="boton boton--borde boton--compacto" href="{{ $contrataciones->previousPageUrl() }}">Anterior</a>
                    @endif
                    @if ($contrataciones->nextPageUrl())
                        <a class="boton boton--borde boton--compacto" href="{{ $contrataciones->nextPageUrl() }}">Siguiente</a>
                    @endif
                </div>
            </nav>
        @endif
    </section>
@endsection
