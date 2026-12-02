@extends('plataforma.marco')

@section('titulo', 'Restaurantes')

@php
    $situaciones = ['' => 'Todos', 'vigente' => 'Vigentes', 'gracia' => 'En gracia', 'vencida' => 'Vencidos', 'suspendida' => 'Suspendidos'];
    $etiquetas = ['vigente' => 'Vigente', 'gracia' => 'En gracia', 'vencida' => 'Vencido', 'suspendida' => 'Suspendido', 'creando' => 'Creando'];
    $dinero = fn ($v) => number_format((float) $v, 2, '.', ',');
    $enlaceFiltro = fn (array $cambio) => route('plataforma.inicio', array_filter(array_merge($filtros, $cambio), 'filled'));
@endphp

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Restaurantes</h1>
            <p>Cada restaurante tiene su propia base de datos. Desde aquí cambia su plan, su vigencia y su personal.</p>
        </div>
        <div class="encabezado__acciones">
            <a href="{{ route('plataforma.empresas.create') }}" class="boton boton--accion"><i class="ti ti-plus" aria-hidden="true"></i><span>Nuevo restaurante</span></a>
        </div>
    </header>

    <dl class="indicadores">
        <div class="indicador"><dt>Activos</dt><dd>{{ $indicadores['activas'] }}</dd></div>
        <div class="indicador {{ $indicadores['atencion'] ? 'indicador--atencion' : '' }}"><dt>Vencidos o en gracia</dt><dd>{{ $indicadores['atencion'] }}</dd></div>
        <div class="indicador"><dt>Suspendidos</dt><dd>{{ $indicadores['suspendidas'] }}</dd></div>
        <div class="indicador"><dt>Ingreso mensual (USD)</dt><dd>${{ $dinero($indicadores['mensual']) }}</dd></div>
        <div class="indicador"><dt>Cobrado en 30 días (USD)</dt><dd>${{ $dinero($indicadores['ingresos30']) }}</dd></div>
        <div class="indicador"><dt>Usuarios activos</dt><dd>{{ $indicadores['usuarios'] }}</dd></div>
    </dl>

    <div class="filtros">
        <nav class="segmentado" aria-label="Filtrar por situación del plan">
            @foreach ($situaciones as $clave => $texto)
                <a href="{{ $enlaceFiltro(['estado' => $clave]) }}" @if (($filtros['estado'] ?? '') === $clave) aria-current="true" @endif>{{ $texto }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('plataforma.inicio') }}" class="buscador" role="search">
            @if (filled($filtros['estado'] ?? null))
                <input type="hidden" name="estado" value="{{ $filtros['estado'] }}">
            @endif
            <label class="solo-lectores" for="buscar">Buscar restaurante</label>
            <input id="buscar" type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Nombre, base o correo">
            <label class="solo-lectores" for="plan">Plan</label>
            <select id="plan" name="plan">
                <option value="">Todos los planes</option>
                @foreach ($planes as $clave => $plan)
                    <option value="{{ $clave }}" @selected(($filtros['plan'] ?? '') === $clave)>{{ $plan['nombre'] }}</option>
                @endforeach
            </select>
            <button type="submit" class="boton boton--borde">Buscar</button>
        </form>
    </div>

    <section class="tarjeta" aria-label="Lista de restaurantes">
        <div class="tabla-envoltura">
            <table class="tabla">
                <thead>
                    <tr>
                        <th scope="col">Restaurante</th>
                        <th scope="col">Plan</th>
                        <th scope="col">Situación</th>
                        <th scope="col" class="numero">Vence</th>
                        <th scope="col" class="numero">Usuarios</th>
                        <th scope="col">Administrador</th>
                        <th scope="col" class="numero">Mensual</th>
                        <th scope="col"><span class="solo-lectores">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $fila)
                        @php($e = $fila['empresa'])
                        <tr>
                            <td>
                                <a class="tabla__principal" href="{{ route('plataforma.empresas.show', $e) }}">{{ $e->nombre }}</a>
                                <span class="tabla__secundario">{{ $e->base_datos }}@if (\App\Support\Inquilino::esPrincipal($e)) · principal @endif</span>
                            </td>
                            <td><span class="insignia insignia--{{ $e->plan }}">{{ $e->nombrePlan() }}</span> <span class="tenue">{{ $e->periodo }}</span></td>
                            <td><span class="estado estado--{{ $fila['situacion'] }}">{{ $etiquetas[$fila['situacion']] ?? $fila['situacion'] }}</span></td>
                            <td class="numero cifra">{{ $e->vence_en?->format('d/m/Y') ?? '—' }}</td>
                            <td class="numero cifra">{{ $fila['usuarios'] ?? '—' }}<span class="tenue">/{{ $fila['limite'] }}</span></td>
                            <td><span class="tabla__secundario">{{ $fila['admin'] ?? '—' }}</span></td>
                            <td class="numero cifra">{{ $fila['mensual'] > 0 ? '$' . $dinero($fila['mensual']) : '—' }}</td>
                            <td><div class="tabla__acciones"><a class="boton-texto boton-texto--accion" href="{{ route('plataforma.empresas.show', $e) }}">Administrar <i class="ti ti-chevron-right" aria-hidden="true"></i></a></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="vacio"><i class="ti ti-building-store" aria-hidden="true"></i>No hay restaurantes con ese filtro.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="tarjeta" aria-labelledby="bitacora-titulo">
        <header class="tarjeta__cabecera">
            <h2 id="bitacora-titulo">Actividad reciente en la consola</h2>
        </header>
        @if ($bitacora->isEmpty())
            <p class="vacio">Aquí aparecerán los restaurantes creados, los cambios de plan y el personal agregado desde la consola.</p>
        @else
            <ul class="eventos">
                @foreach ($bitacora as $evento)
                    <li>
                        <strong>{{ $evento->detalle }}</strong>
                        <span>{{ $evento->operador ?? 'Sistema' }}@if ($evento->empresa) · {{ $evento->empresa }}@endif · <span class="cifra">{{ \Carbon\Carbon::parse($evento->fecha_hora)->format('d/m/Y H:i') }}</span></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
