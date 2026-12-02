@extends('plataforma.marco')

@section('titulo', 'Sesiones')

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Sesiones</h1>
            <p>Quién tiene una sesión abierta en cada restaurante. Una sesión sin uso por más de {{ $minutos }} minutos ya no sirve para entrar. Cerrarla la invalida en el servidor: la persona sale en su siguiente acción.</p>
        </div>
    </header>

    <form method="GET" action="{{ route('plataforma.sesiones') }}" class="barra-filtros" role="search" data-filtros>
        <div class="campo campo--busqueda">
            <label for="q">Buscar</label>
            <input id="q" type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Nombre, correo o IP" maxlength="100">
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
            <label for="estado">Estado</label>
            <select id="estado" name="estado" data-auto-enviar>
                <option value="">Todas</option>
                <option value="vigente" @selected(($filtros['estado'] ?? '') === 'vigente')>En uso</option>
                <option value="inactiva" @selected(($filtros['estado'] ?? '') === 'inactiva')>Sin uso (vencidas)</option>
            </select>
        </div>
        <div class="barra-filtros__acciones">
            <button type="submit" class="boton boton--borde">Filtrar</button>
        </div>
    </form>

    <section class="tarjeta" aria-label="Sesiones abiertas">
        <div class="tabla-envoltura">
            <table class="tabla tabla--apilable">
                <thead>
                    <tr>
                        <th scope="col">Persona</th>
                        <th scope="col">Restaurante</th>
                        <th scope="col">Dispositivo</th>
                        <th scope="col">IP</th>
                        <th scope="col" class="numero">Inicio</th>
                        <th scope="col" class="numero">Última actividad</th>
                        <th scope="col">Estado</th>
                        <th scope="col"><span class="solo-lectores">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sesiones as $u)
                        @php($s = $u['sesion'])
                        <tr class="{{ $s->vigente ? '' : 'fila-inactiva' }}">
                            <td data-etiqueta="Persona">
                                <a class="tabla__principal" href="{{ route('plataforma.personal.show', [$u['empresa'], $u['id']]) }}">{{ $u['nombre_completo'] }}</a>
                                <span class="tabla__secundario">{{ $u['correo'] }}</span>
                            </td>
                            <td data-etiqueta="Restaurante"><a href="{{ route('plataforma.empresas.show', $u['empresa']) }}">{{ $u['empresa']->nombre }}</a></td>
                            <td data-etiqueta="Dispositivo">{{ $s->dispositivo }}</td>
                            <td data-etiqueta="IP" class="cifra">{{ $s->direccion_ip ?? '—' }}</td>
                            <td data-etiqueta="Inicio" class="numero"><span class="cifra">{{ \Carbon\Carbon::parse($s->fecha_inicio)->format('d/m/Y H:i') }}</span></td>
                            <td data-etiqueta="Última actividad" class="numero"><span class="cifra">{{ \Carbon\Carbon::parse($s->ultima_actividad)->format('d/m/Y H:i') }}</span></td>
                            <td data-etiqueta="Estado"><span class="estado estado--{{ $s->vigente ? 'activo' : 'inactivo' }}">{{ $s->vigente ? 'En uso' : 'Sin uso' }}</span></td>
                            <td class="tabla__celda-acciones">
                                <div class="tabla__acciones">
                                    <form method="POST" action="{{ route('plataforma.sesiones.destroy', [$u['empresa'], $s->id_sesion]) }}" data-confirmar="Tendrá que volver a entrar. No se pierde ningún dato." data-confirmar-titulo="¿Cerrar la sesión de {{ $u['nombre_completo'] }}?" data-confirmar-boton="Cerrar sesión">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="boton-texto boton-texto--peligro"><i class="ti ti-logout" aria-hidden="true"></i> Cerrar<span class="solo-lectores"> la sesión de {{ $u['nombre_completo'] }}</span></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr class="fila-vacia"><td colspan="8"><div class="vacio"><i class="ti ti-device-desktop-off" aria-hidden="true"></i>No hay sesiones abiertas{{ collect($filtros)->filter()->isNotEmpty() ? ' con esos filtros' : '' }}.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($sesiones->isNotEmpty())
            <p class="tarjeta__pie"><span class="cifra">{{ $sesiones->count() }}</span> {{ $sesiones->count() === 1 ? 'sesión' : 'sesiones' }}. Para cerrar todas las de un restaurante, use «Cerrar sesiones» en su ficha.</p>
        @endif
    </section>
@endsection
