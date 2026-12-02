@extends('plataforma.marco')

@section('titulo', 'Buscar')

@php
    $total = $resultados['restaurantes']->count() + $resultados['usuarios']->count() + $resultados['contrataciones']->count();
@endphp

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Buscar</h1>
            <p>
                @if (mb_strlen($q) < 2) Escriba al menos 2 letras en el buscador de arriba.
                @else {{ $total }} {{ $total === 1 ? 'resultado' : 'resultados' }} para «{{ $q }}».
                @endif
            </p>
        </div>
    </header>

    @if (mb_strlen($q) >= 2)
        @if ($total === 0)
            <section class="tarjeta"><p class="vacio"><i class="ti ti-search-off" aria-hidden="true"></i>Nada coincide con «{{ $q }}». Pruebe con el correo completo o el número de orden.</p></section>
        @endif

        @if ($resultados['restaurantes']->isNotEmpty())
            <section class="tarjeta" aria-labelledby="r-restaurantes">
                <header class="tarjeta__cabecera"><h2 id="r-restaurantes">Restaurantes</h2></header>
                <ul class="eventos">
                    @foreach ($resultados['restaurantes'] as $fila)
                        <li>
                            <a class="tabla__principal" href="{{ route('plataforma.empresas.show', $fila['empresa']) }}">{{ $fila['empresa']->nombre }}</a>
                            <span>@include('plataforma.partes.situacion', ['s' => $fila['situacion']]) n.º <span class="cifra">{{ $fila['empresa']->id_empresa }}</span> · {{ $fila['empresa']->base_datos }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($resultados['usuarios']->isNotEmpty())
            <section class="tarjeta" aria-labelledby="r-usuarios">
                <header class="tarjeta__cabecera"><h2 id="r-usuarios">Personal</h2></header>
                <ul class="eventos">
                    @foreach ($resultados['usuarios'] as $u)
                        <li>
                            <span><a class="tabla__principal" href="{{ route('plataforma.personal.show', [$u['empresa'], $u['id']]) }}">{{ $u['nombre_completo'] }}</a> <span class="tenue">{{ $u['correo'] }}</span></span>
                            <span>@include('plataforma.partes.cuenta', ['u' => $u]) {{ $u['rol'] }} en {{ $u['empresa']->nombre }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($resultados['contrataciones']->isNotEmpty())
            <section class="tarjeta" aria-labelledby="r-contrataciones">
                <header class="tarjeta__cabecera"><h2 id="r-contrataciones">Contrataciones</h2></header>
                <ul class="eventos">
                    @foreach ($resultados['contrataciones'] as $c)
                        <li>
                            <span><span class="cifra">{{ $c->numero_orden }}</span> · {{ $c->nombre_restaurante }} <span class="tenue">{{ $c->correo }}</span></span>
                            <span><span class="estado estado--{{ strtolower($c->estado) }}">{{ ucfirst(strtolower($c->estado)) }}</span>
                                @if ($c->empresa) <a href="{{ route('plataforma.empresas.show', $c->empresa) }}">{{ $c->empresa->nombre }}</a> @endif
                                · <span class="cifra">{{ $c->fecha_creacion?->format('d/m/Y') }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endif
@endsection
