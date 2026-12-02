@extends('plataforma.marco')

@section('titulo', 'Usuarios')

@php
    $hayFiltros = collect($filtros)->filter(fn ($v) => filled($v))->isNotEmpty();
@endphp

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Usuarios</h1>
            <p>Las cuentas del personal de todos los restaurantes. Las cuentas de la consola están en <a href="{{ route('plataforma.operadores') }}">Operadores</a>.</p>
        </div>
        <div class="encabezado__acciones">
            <a href="{{ route('plataforma.usuarios.exportar', request()->query()) }}" class="boton boton--borde"><i class="ti ti-download" aria-hidden="true"></i><span>Exportar CSV</span></a>
        </div>
    </header>

    <form method="GET" action="{{ route('plataforma.usuarios') }}" class="barra-filtros" role="search" data-filtros>
        <div class="campo campo--busqueda">
            <label for="q">Buscar</label>
            <input id="q" type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Nombre, correo o restaurante" maxlength="100">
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
            <label for="grupo">Rol</label>
            <select id="grupo" name="grupo" data-auto-enviar>
                <option value="">Todos</option>
                @foreach ($grupos as $clave => $grupo)
                    <option value="{{ $clave }}" @selected(($filtros['grupo'] ?? '') === $clave)>{{ $grupo['plural'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo">
            <label for="estado">Estado</label>
            <select id="estado" name="estado" data-auto-enviar>
                <option value="">Todos</option>
                @foreach ($estados as $clave => $texto)
                    <option value="{{ $clave }}" @selected(($filtros['estado'] ?? '') === $clave)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo">
            <label for="desde">Ingreso desde</label>
            <input id="desde" type="date" name="desde" value="{{ $filtros['desde'] ?? '' }}">
        </div>
        <div class="campo">
            <label for="hasta">hasta</label>
            <input id="hasta" type="date" name="hasta" value="{{ $filtros['hasta'] ?? '' }}">
        </div>
        <div class="barra-filtros__acciones">
            <button type="submit" class="boton boton--borde">Filtrar</button>
            @if ($hayFiltros)
                <a href="{{ route('plataforma.usuarios') }}" class="boton-texto">Quitar filtros</a>
            @endif
        </div>
    </form>

    <section class="tarjeta" aria-label="Lista de usuarios">
        <div class="tabla-envoltura">
            <table class="tabla tabla--apilable">
                <thead>
                    <tr>
                        <th scope="col">Persona</th>
                        <th scope="col">Restaurante</th>
                        <th scope="col">Rol</th>
                        <th scope="col">Estado</th>
                        <th scope="col" class="numero">Ingreso</th>
                        <th scope="col" class="numero">Último acceso</th>
                        <th scope="col"><span class="solo-lectores">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $u)
                        <tr class="{{ $u['estado'] === 'activo' ? '' : 'fila-inactiva' }}">
                            <td data-etiqueta="Persona">
                                <a class="tabla__principal" href="{{ route('plataforma.personal.show', [$u['empresa'], $u['id']]) }}">{{ $u['nombre_completo'] }}</a>
                                <span class="tabla__secundario">{{ $u['correo'] }}</span>
                            </td>
                            <td data-etiqueta="Restaurante"><a href="{{ route('plataforma.empresas.show', $u['empresa']) }}">{{ $u['empresa']->nombre }}</a></td>
                            <td data-etiqueta="Rol">{{ $u['rol'] }}</td>
                            <td data-etiqueta="Estado">
                                @include('plataforma.partes.cuenta', ['u' => $u])
                                @if ($u['sesion']?->vigente) <span class="tabla__secundario sin-corte">en línea</span> @endif
                            </td>
                            <td data-etiqueta="Ingreso" class="numero"><span class="cifra">{{ $u['fecha_ingreso']?->format('d/m/Y') ?? '—' }}</span></td>
                            <td data-etiqueta="Último acceso" class="numero"><span class="cifra">{{ $u['ultimo_acceso']?->format('d/m/Y H:i') ?? '—' }}</span></td>
                            <td class="tabla__celda-acciones"><div class="tabla__acciones"><a class="boton-texto boton-texto--accion" href="{{ route('plataforma.personal.show', [$u['empresa'], $u['id']]) }}">Administrar<span class="solo-lectores"> a {{ $u['nombre_completo'] }}</span> <i class="ti ti-chevron-right" aria-hidden="true"></i></a></div></td>
                        </tr>
                    @empty
                        <tr class="fila-vacia"><td colspan="7"><div class="vacio"><i class="ti ti-users" aria-hidden="true"></i>
                            {{ $hayFiltros ? 'Ninguna cuenta coincide con esos filtros.' : 'Todavía no hay cuentas del personal.' }}
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('plataforma.partes.paginacion', ['p' => $filas])
    </section>
@endsection
