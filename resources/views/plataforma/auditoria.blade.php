@extends('plataforma.marco')

@section('titulo', 'Auditoría')

@php
    $hayFiltros = collect($filtros)->filter(fn ($v) => filled($v))->isNotEmpty();
@endphp

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Auditoría</h1>
            <p>Todo lo que pasa en la consola: accesos, intentos fallidos y cada cambio con su antes y después. Es de solo lectura: la base de datos impide modificar o borrar eventos.</p>
        </div>
        <div class="encabezado__acciones">
            <a href="{{ route('plataforma.auditoria.exportar', request()->query()) }}" class="boton boton--borde"><i class="ti ti-download" aria-hidden="true"></i><span>Exportar CSV</span></a>
        </div>
    </header>

    <form method="GET" action="{{ route('plataforma.auditoria') }}" class="barra-filtros" role="search" data-filtros>
        @if (filled($filtros['usuario'] ?? null))
            <input type="hidden" name="usuario" value="{{ $filtros['usuario'] }}">
        @endif
        <div class="campo campo--busqueda">
            <label for="q">Buscar en el detalle</label>
            <input id="q" type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Nombre, correo, IP…" maxlength="100">
        </div>
        <div class="campo">
            <label for="accion">Acción</label>
            <select id="accion" name="accion" data-auto-enviar>
                <option value="">Todas</option>
                <option value="cambios" @selected(($filtros['accion'] ?? '') === 'cambios')>Solo cambios</option>
                <option value="sospechosa" @selected(($filtros['accion'] ?? '') === 'sospechosa')>Intentos fallidos</option>
                <optgroup label="Una acción">
                    @foreach ($acciones as $clave => $texto)
                        <option value="{{ $clave }}" @selected(($filtros['accion'] ?? '') === $clave)>{{ $texto }}</option>
                    @endforeach
                </optgroup>
            </select>
        </div>
        <div class="campo">
            <label for="operador">Operador</label>
            <select id="operador" name="operador" data-auto-enviar>
                <option value="">Todos</option>
                @foreach ($operadores as $id => $nombre)
                    <option value="{{ $id }}" @selected((int) ($filtros['operador'] ?? 0) === (int) $id)>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo">
            <label for="empresa">Restaurante</label>
            <select id="empresa" name="empresa" data-auto-enviar>
                <option value="">Todos</option>
                @foreach ($empresas as $id => $nombre)
                    <option value="{{ $id }}" @selected((int) ($filtros['empresa'] ?? 0) === (int) $id)>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo">
            <label for="desde">Desde</label>
            <input id="desde" type="date" name="desde" value="{{ $filtros['desde'] ?? '' }}">
        </div>
        <div class="campo">
            <label for="hasta">Hasta</label>
            <input id="hasta" type="date" name="hasta" value="{{ $filtros['hasta'] ?? '' }}">
        </div>
        <div class="barra-filtros__acciones">
            <button type="submit" class="boton boton--borde">Filtrar</button>
            @if ($hayFiltros)
                <a href="{{ route('plataforma.auditoria') }}" class="boton-texto">Quitar filtros</a>
            @endif
        </div>
    </form>

    @if (filled($filtros['usuario'] ?? null))
        <p class="aviso"><i class="ti ti-user" aria-hidden="true"></i><span>Mostrando solo los eventos de una cuenta del personal. <a href="{{ route('plataforma.auditoria', collect($filtros)->except('usuario')->filter()->all()) }}">Ver todos</a></span></p>
    @endif

    <section class="tarjeta" aria-label="Eventos de la auditoría">
        <div class="tabla-envoltura">
            <table class="tabla tabla--apilable tabla--auditoria">
                <thead>
                    <tr>
                        <th scope="col" class="numero">Fecha</th>
                        <th scope="col">Acción</th>
                        <th scope="col">Detalle</th>
                        <th scope="col">Operador</th>
                        <th scope="col">IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($eventos as $evento)
                        @php($cambios = \App\Support\BitacoraPlataforma::diferencias($evento))
                        <tr @class(['evento--sospechoso' => in_array($evento->accion, \App\Support\BitacoraPlataforma::SOSPECHOSAS, true)])>
                            <td data-etiqueta="Fecha" class="numero"><span class="cifra">{{ \Carbon\Carbon::parse($evento->fecha_hora)->format('d/m/Y H:i:s') }}</span></td>
                            <td data-etiqueta="Acción"><span class="insignia">{{ \App\Support\BitacoraPlataforma::nombreAccion($evento->accion) }}</span></td>
                            <td data-etiqueta="Detalle">
                                {{ $evento->detalle }}
                                @if ($evento->empresa)
                                    <span class="tabla__secundario"><a href="{{ route('plataforma.empresas.show', $evento->id_empresa) }}">{{ $evento->empresa }}</a></span>
                                @endif
                                @if ($cambios)
                                    <dl class="cambios">
                                        @foreach ($cambios as $cambio)
                                            <div><dt>{{ $cambio['campo'] }}</dt><dd><del>{{ $cambio['antes'] }}</del> <i class="ti ti-arrow-right" aria-label="pasa a"></i> <ins>{{ $cambio['despues'] }}</ins></dd></div>
                                        @endforeach
                                    </dl>
                                @endif
                            </td>
                            <td data-etiqueta="Operador">{{ $evento->operador ?? 'Sistema' }}</td>
                            <td data-etiqueta="IP" class="cifra">{{ $evento->direccion_ip ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr class="fila-vacia"><td colspan="5"><div class="vacio"><i class="ti ti-history" aria-hidden="true"></i>{{ $hayFiltros ? 'Ningún evento coincide con esos filtros.' : 'Todavía no hay eventos.' }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('plataforma.partes.paginacion', ['p' => $eventos])
    </section>
@endsection
