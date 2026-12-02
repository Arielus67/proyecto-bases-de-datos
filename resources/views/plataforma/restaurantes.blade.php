@extends('plataforma.marco')

@section('titulo', 'Restaurantes')

@php
    $dinero = fn ($v) => number_format((float) $v, 2, '.', ',');
    $enlaceFiltro = fn (array $cambio) => route('plataforma.empresas.index', array_filter(array_merge($filtros, $cambio), 'filled'));
    $ordenes = ['vence' => 'Vencimiento más próximo', 'nombre' => 'Nombre', 'registro' => 'Registro más reciente', 'actividad' => 'Actividad más reciente', 'usuarios' => 'Más usuarios', 'mensual' => 'Mayor valor mensual'];
    $hayFiltros = filled($filtros['q'] ?? null) || filled($filtros['plan'] ?? null) || filled($filtros['estado'] ?? null);
@endphp

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Restaurantes</h1>
            <p>Cada restaurante tiene su propia base de datos. Busque por nombre, número, propietario o correo.</p>
        </div>
        <div class="encabezado__acciones">
            <a href="{{ route('plataforma.empresas.exportar', request()->query()) }}" class="boton boton--borde"><i class="ti ti-download" aria-hidden="true"></i><span>Exportar CSV</span></a>
            <a href="{{ route('plataforma.empresas.create') }}" class="boton boton--accion"><i class="ti ti-plus" aria-hidden="true"></i><span>Nuevo restaurante</span></a>
        </div>
    </header>

    <div class="filtros">
        <nav class="segmentado" aria-label="Filtrar por situación">
            <a href="{{ $enlaceFiltro(['estado' => null]) }}" @if (blank($filtros['estado'] ?? null)) aria-current="true" @endif>Todos</a>
            @foreach ($situaciones as $clave => $texto)
                <a href="{{ $enlaceFiltro(['estado' => $clave]) }}" @if (($filtros['estado'] ?? '') === $clave) aria-current="true" @endif>{{ $texto }}</a>
            @endforeach
        </nav>
    </div>

    <form method="GET" action="{{ route('plataforma.empresas.index') }}" class="barra-filtros" role="search" data-filtros>
        @if (filled($filtros['estado'] ?? null))
            <input type="hidden" name="estado" value="{{ $filtros['estado'] }}">
        @endif
        <div class="campo campo--busqueda">
            <label for="buscar">Buscar</label>
            <input id="buscar" type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Nombre, n.º, propietario o correo" maxlength="100">
        </div>
        <div class="campo">
            <label for="plan">Plan</label>
            <select id="plan" name="plan" data-auto-enviar>
                <option value="">Todos</option>
                @foreach ($planes as $clave => $plan)
                    <option value="{{ $clave }}" @selected(($filtros['plan'] ?? '') === $clave)>{{ $plan['nombre'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo">
            <label for="orden">Ordenar por</label>
            <select id="orden" name="orden" data-auto-enviar>
                @foreach ($ordenes as $clave => $texto)
                    <option value="{{ $clave }}" @selected(($filtros['orden'] ?? 'vence') === $clave)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>
        <div class="barra-filtros__acciones">
            <button type="submit" class="boton boton--borde">Buscar</button>
            @if ($hayFiltros)
                <a href="{{ route('plataforma.empresas.index') }}" class="boton-texto">Quitar filtros</a>
            @endif
        </div>
    </form>

    <section class="tarjeta" aria-label="Lista de restaurantes">
        <div class="tabla-envoltura">
            <table class="tabla tabla--apilable">
                <thead>
                    <tr>
                        <th scope="col">Restaurante</th>
                        <th scope="col">Plan</th>
                        <th scope="col">Situación</th>
                        <th scope="col">Propietario</th>
                        <th scope="col" class="numero">Usuarios</th>
                        <th scope="col" class="numero">Vence</th>
                        <th scope="col" class="numero">Última actividad</th>
                        <th scope="col" class="numero">Mensual</th>
                        <th scope="col"><span class="solo-lectores">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $fila)
                        @php
                            $e = $fila['empresa'];
                            $propietario = $fila['propietarios']->first();
                            $dias = $e->diasParaVencer();
                        @endphp
                        <tr>
                            <td data-etiqueta="Restaurante">
                                <a class="tabla__principal" href="{{ route('plataforma.empresas.show', $e) }}">{{ $e->nombre }}</a>
                                <span class="tabla__secundario">n.º <span class="cifra">{{ $e->id_empresa }}</span> · {{ $e->base_datos }}@if (\App\Support\Inquilino::esPrincipal($e)) · principal @endif · alta <span class="cifra">{{ $e->fecha_creacion?->format('d/m/Y') }}</span></span>
                            </td>
                            <td data-etiqueta="Plan"><span class="insignia insignia--{{ $e->plan }}">{{ $e->nombrePlan() }}</span> <span class="tenue">{{ $e->periodo }}</span></td>
                            <td data-etiqueta="Situación">@include('plataforma.partes.situacion', ['s' => $fila['situacion']])</td>
                            <td data-etiqueta="Propietario">
                                @if ($propietario)
                                    {{ $propietario['nombre_completo'] }}
                                    <span class="tabla__secundario">{{ $propietario['correo'] }}@if ($fila['propietarios']->count() > 1) · y {{ $fila['propietarios']->count() - 1 }} más @endif</span>
                                @else
                                    <span class="tenue">—</span>
                                @endif
                            </td>
                            <td data-etiqueta="Usuarios" class="numero cifra">{{ $fila['usuarios'] ?? '—' }}<span class="tenue">/{{ $fila['limite'] }}</span></td>
                            <td data-etiqueta="Vence" class="numero">
                                <span class="cifra">{{ $e->vence_en?->format('d/m/Y') ?? '—' }}</span>
                                @if ($dias !== null && $dias >= 0 && $dias <= 7)
                                    <span class="tabla__secundario">en {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}</span>
                                @endif
                            </td>
                            <td data-etiqueta="Última actividad" class="numero"><span class="cifra">{{ $fila['ultima_actividad']?->format('d/m/Y H:i') ?? '—' }}</span></td>
                            <td data-etiqueta="Mensual" class="numero cifra">{{ $fila['mensual'] > 0 ? '$' . $dinero($fila['mensual']) : '—' }}</td>
                            <td class="tabla__celda-acciones"><div class="tabla__acciones"><a class="boton-texto boton-texto--accion" href="{{ route('plataforma.empresas.show', $e) }}">Administrar <i class="ti ti-chevron-right" aria-hidden="true"></i></a></div></td>
                        </tr>
                    @empty
                        <tr class="fila-vacia"><td colspan="9"><div class="vacio"><i class="ti ti-building-store" aria-hidden="true"></i>
                            @if ($hayFiltros) Ningún restaurante coincide con esos filtros. <a href="{{ route('plataforma.empresas.index') }}">Quitar filtros</a>
                            @else Todavía no hay restaurantes. <a href="{{ route('plataforma.empresas.create') }}">Crear el primero</a>
                            @endif
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('plataforma.partes.paginacion', ['p' => $filas])
    </section>
@endsection
