@extends('plataforma.marco')

@section('titulo', $cliente->nombre)

@php
    $situacion = match (true) {
        $cliente->estado === \App\Models\EmpresaCliente::CREANDO => 'creando',
        $cliente->estado === \App\Models\EmpresaCliente::SUSPENDIDA => 'suspendida',
        default => $cliente->vigencia(),
    };
    $etiquetas = ['vigente' => 'Vigente', 'gracia' => 'En gracia', 'vencida' => 'Vencido', 'suspendida' => 'Suspendido', 'creando' => 'Creando'];
    $principal = \App\Support\Inquilino::esPrincipal($cliente);
    $dias = $cliente->diasParaVencer();
    $ep = $errors->personal;
    $extraEnUso = $enUso ? \App\Support\PlanEmpresa::extraEnUso($cliente, $enUso) : 0;
    $rolElegido = (int) old('id_rol', 0);
    $activos = $empleados->where('empleado.activo', true)->count();
    $grupoTexto = fn ($g) => $gruposPlan[$g]['nombre'] ?? ucfirst($g);
@endphp

@section('contenido')
    <a class="volver" href="{{ route('plataforma.inicio') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Restaurantes</a>

    <header class="encabezado">
        <div>
            <div class="encabezado__titulo">
                <h1>{{ $cliente->nombre }}</h1>
                <span class="estado estado--{{ $situacion }}">{{ $etiquetas[$situacion] }}</span>
                <span class="insignia insignia--{{ $cliente->plan }}">{{ $cliente->nombrePlan() }}</span>
            </div>
            <p>
                Base <strong>{{ $cliente->base_datos }}</strong>@if ($principal) (principal)@endif
                @if ($nombreComercial && $nombreComercial !== $cliente->nombre) · se presenta como «{{ $nombreComercial }}» @endif
                @unless ($cliente->configurada) · el administrador todavía no entra por primera vez @endunless
            </p>
        </div>
        <div class="encabezado__acciones">
            @if ($cliente->estado === \App\Models\EmpresaCliente::ACTIVA && ! $principal)
                <form method="POST" action="{{ route('plataforma.empresas.estado', $cliente) }}" data-confirmar="¿Suspender «{{ $cliente->nombre }}»? Nadie de su personal podrá entrar y se cerrarán las sesiones abiertas.">
                    @csrf @method('PATCH')
                    <input type="hidden" name="accion" value="suspender">
                    <button type="submit" class="boton boton--peligro"><i class="ti ti-player-pause" aria-hidden="true"></i><span>Suspender</span></button>
                </form>
            @elseif ($cliente->estado === \App\Models\EmpresaCliente::SUSPENDIDA)
                <form method="POST" action="{{ route('plataforma.empresas.estado', $cliente) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="accion" value="reactivar">
                    <button type="submit" class="boton boton--accion"><i class="ti ti-player-play" aria-hidden="true"></i><span>Reactivar</span></button>
                </form>
            @endif
        </div>
    </header>

    @if ($error)
        <p class="aviso aviso--error" role="alert"><i class="ti ti-database-off" aria-hidden="true"></i><span>{{ $error }}</span></p>
    @endif
    @if ($cliente->estado === \App\Models\EmpresaCliente::CREANDO)
        <p class="aviso aviso--prueba" role="status"><i class="ti ti-loader" aria-hidden="true"></i><span>La base de esta empresa se está creando (o falló a medias). La tarea onvo:conciliar la reintenta cada 5 minutos.</span></p>
    @endif

    <div class="ficha">
        {{-- ============================== Personal --}}
        <div>
            <section class="tarjeta" aria-labelledby="personal-titulo">
                <header class="tarjeta__cabecera">
                    <div>
                        <h2 id="personal-titulo">Personal</h2>
                        <p>{{ $activos }} {{ $activos === 1 ? 'activo' : 'activos' }} de {{ $empleados->count() }}</p>
                    </div>
                    <a href="#agregar-personal" class="boton boton--borde boton--compacto"><i class="ti ti-user-plus" aria-hidden="true"></i><span>Agregar</span></a>
                </header>
                <div class="tabla-envoltura">
                    <table class="tabla tabla--compacta">
                        <thead>
                            <tr>
                                <th scope="col">Persona</th>
                                <th scope="col">Rol</th>
                                <th scope="col">Estado</th>
                                <th scope="col"><span class="solo-lectores">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($empleados as ['empleado' => $persona, 'grupo' => $grupo])
                                <tr class="{{ $persona->activo ? '' : 'fila-inactiva' }}">
                                    <td>
                                        <span class="tabla__principal">{{ $persona->nombre }} {{ $persona->apellido }}</span>
                                        <span class="tabla__secundario">{{ $persona->correo }}</span>
                                    </td>
                                    <td>
                                        {{ $persona->rol->nombre_rol ?? '—' }}
                                        @if (mb_strtolower($persona->rol->nombre_rol ?? '') !== mb_strtolower($grupoTexto($grupo)))
                                            <span class="tabla__secundario">cuenta como {{ mb_strtolower($grupoTexto($grupo)) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="estado estado--{{ $persona->activo ? 'activo' : 'inactivo' }}">{{ $persona->activo ? 'Activo' : 'Inactivo' }}</span>
                                        @if ($persona->sesionActiva)
                                            <span class="tabla__secundario sin-corte">con sesión abierta</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="tabla__acciones">
                                            @if ($persona->activo)
                                                <form method="POST" action="{{ route('plataforma.personal.enlace', [$cliente, $persona->id_empleado]) }}">
                                                    @csrf
                                                    <button type="submit" class="boton-texto" title="Generar un enlace para que cree o cambie su contraseña"><i class="ti ti-key" aria-hidden="true"></i> Enlace<span class="solo-lectores"> de contraseña para {{ $persona->nombre }}</span></button>
                                                </form>
                                                <form method="POST" action="{{ route('plataforma.personal.activo', [$cliente, $persona->id_empleado]) }}" data-confirmar="¿Desactivar a {{ $persona->nombre }} {{ $persona->apellido }}? Se cerrará su sesión.">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="activo" value="0">
                                                    <button type="submit" class="boton-texto boton-texto--peligro">Desactivar</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('plataforma.personal.activo', [$cliente, $persona->id_empleado]) }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="activo" value="1">
                                                    <button type="submit" class="boton-texto">Activar</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4"><div class="vacio"><i class="ti ti-users" aria-hidden="true"></i>Sin personal registrado.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @if ($roles->isNotEmpty())
                <section class="tarjeta" id="agregar-personal" aria-labelledby="agregar-titulo">
                    <header class="tarjeta__cabecera">
                        <div>
                            <h2 id="agregar-titulo">Agregar personal</h2>
                            <p>Se crea activo en «{{ $cliente->nombre }}». Sin contraseña, recibe un enlace para crearla.</p>
                        </div>
                    </header>
                    <form method="POST" action="{{ route('plataforma.personal.store', $cliente) }}" class="tarjeta__cuerpo formulario">
                        @csrf
                        <div class="campo">
                            <label for="p-nombre">Nombre</label>
                            <input id="p-nombre" name="nombre" type="text" required maxlength="50" autocomplete="off" value="{{ old('nombre') }}" @if ($ep->has('nombre')) aria-invalid="true" @endif>
                            @if ($ep->has('nombre')) <p class="campo__error">{{ $ep->first('nombre') }}</p> @endif
                        </div>
                        <div class="campo">
                            <label for="p-apellido">Apellidos</label>
                            <input id="p-apellido" name="apellido" type="text" required maxlength="50" autocomplete="off" value="{{ old('apellido') }}" @if ($ep->has('apellido')) aria-invalid="true" @endif>
                            @if ($ep->has('apellido')) <p class="campo__error">{{ $ep->first('apellido') }}</p> @endif
                        </div>
                        <div class="campo">
                            <label for="p-correo">Correo</label>
                            <input id="p-correo" name="correo" type="email" required maxlength="100" autocomplete="off" value="{{ old('correo') }}" @if ($ep->has('correo')) aria-invalid="true" @endif>
                            @if ($ep->has('correo')) <p class="campo__error">{{ $ep->first('correo') }}</p> @endif
                        </div>
                        <div class="campo">
                            <label for="p-rol">Rol</label>
                            <select id="p-rol" name="id_rol" required data-rol-selector @if ($ep->has('id_rol')) aria-invalid="true" @endif>
                                <option value="" disabled @selected($rolElegido === 0)>Elija un rol</option>
                                @foreach ($roles as $rol)
                                    <option value="{{ $rol['id'] }}" data-puesto="{{ $rol['puesto'] }}" @selected($rolElegido === $rol['id'])>{{ $rol['nombre'] }} · {{ mb_strtolower($grupoTexto($rol['grupo'])) }}</option>
                                @endforeach
                            </select>
                            @if ($ep->has('id_rol')) <p class="campo__error">{{ $ep->first('id_rol') }}</p> @endif
                        </div>

                        <div class="campo" data-puesto-campo="mesero">
                            <label for="p-zona">Zona del salón</label>
                            <input id="p-zona" name="zona_asignada" type="text" maxlength="50" value="{{ old('zona_asignada') }}" placeholder="Terraza, salón principal…">
                            @if ($ep->has('zona_asignada')) <p class="campo__error">{{ $ep->first('zona_asignada') }}</p> @endif
                        </div>
                        <div class="campo" data-puesto-campo="cocinero">
                            <label for="p-estacion">Estación</label>
                            <select id="p-estacion" name="id_estacion">
                                <option value="">Elija una estación</option>
                                @foreach ($estaciones as $id => $nombre)
                                    <option value="{{ $id }}" @selected((int) old('id_estacion') === (int) $id)>{{ $nombre }}</option>
                                @endforeach
                            </select>
                            @if ($ep->has('id_estacion')) <p class="campo__error">{{ $ep->first('id_estacion') }}</p> @endif
                        </div>
                        <div class="campo" data-puesto-campo="cocinero">
                            <label for="p-especialidad">Especialidad</label>
                            <input id="p-especialidad" name="especialidad" type="text" maxlength="50" value="{{ old('especialidad') }}">
                            @if ($ep->has('especialidad')) <p class="campo__error">{{ $ep->first('especialidad') }}</p> @endif
                        </div>
                        <div class="campo" data-puesto-campo="cajero">
                            <label for="p-caja">Código de caja</label>
                            <input id="p-caja" name="codigo_caja" type="text" maxlength="20" value="{{ old('codigo_caja') }}" placeholder="CAJA-02">
                            @if ($ep->has('codigo_caja')) <p class="campo__error">{{ $ep->first('codigo_caja') }}</p> @endif
                        </div>

                        <div class="campo campo--ancho">
                            <label for="p-contrasena">Contraseña <span class="tenue">(opcional)</span></label>
                            <input id="p-contrasena" name="contrasena" type="password" maxlength="100" autocomplete="new-password" @if ($ep->has('contrasena')) aria-invalid="true" @endif>
                            <small>12 caracteres o más, con mayúsculas, minúsculas y números. Vacía: se genera un enlace para que la persona la cree.</small>
                            @if ($ep->has('contrasena')) <p class="campo__error">{{ $ep->first('contrasena') }}</p> @endif
                        </div>

                        <label class="casilla campo--ancho">
                            <input type="checkbox" name="ignorar_limite" value="1" @checked(old('ignorar_limite'))>
                            <span>Agregar aunque pase el límite de usuarios del plan (cortesía o prueba).</span>
                        </label>

                        <div class="formulario__acciones">
                            <button type="submit" class="boton boton--accion"><i class="ti ti-user-plus" aria-hidden="true"></i><span>Agregar al personal</span></button>
                        </div>
                    </form>
                </section>
            @endif
        </div>

        {{-- ============================== Lateral: plan, uso, pagos, actividad --}}
        <div class="ficha__lateral">
            <section class="tarjeta" aria-labelledby="plan-titulo">
                <header class="tarjeta__cabecera">
                    <div>
                        <h2 id="plan-titulo">Plan y vigencia</h2>
                        <p>
                            @if ($dias === null) Sin vencimiento
                            @elseif ($dias >= 0) Vence en <span class="cifra">{{ $dias }}</span> {{ $dias === 1 ? 'día' : 'días' }}
                            @else Venció hace <span class="cifra">{{ abs($dias) }}</span> {{ abs($dias) === 1 ? 'día' : 'días' }}
                            @endif
                        </p>
                    </div>
                </header>
                <form method="POST" action="{{ route('plataforma.empresas.update', $cliente) }}" class="tarjeta__cuerpo formulario formulario--una">
                    @csrf @method('PUT')
                    <div class="campo">
                        <label for="e-nombre">Nombre en la plataforma</label>
                        <input id="e-nombre" name="nombre" type="text" required maxlength="100" value="{{ old('nombre', $cliente->nombre) }}" @error('nombre') aria-invalid="true" @enderror>
                        @error('nombre') <p class="campo__error">{{ $message }}</p> @enderror
                    </div>
                    <div class="campo">
                        <label for="e-plan">Plan</label>
                        <select id="e-plan" name="plan" required>
                            @foreach ($planes as $clave => $p)
                                <option value="{{ $clave }}" @selected(old('plan', $cliente->plan) === $clave)>{{ $p['nombre'] }} · ${{ $p['mensual'] }} al mes</option>
                            @endforeach
                        </select>
                    </div>
                    <fieldset class="grupo">
                        <legend>Forma de pago</legend>
                        <div class="segmentado-radio">
                            <label><input type="radio" name="periodo" value="mensual" @checked(old('periodo', $cliente->periodo) === 'mensual')>Mensual</label>
                            <label><input type="radio" name="periodo" value="anual" @checked(old('periodo', $cliente->periodo) === 'anual')>Anual</label>
                        </div>
                    </fieldset>
                    <div class="campo">
                        <label for="e-extra">Usuarios extra</label>
                        <input id="e-extra" name="usuarios_extra" type="number" min="0" max="200" required value="{{ old('usuarios_extra', $cliente->usuarios_extra) }}" @error('usuarios_extra') aria-invalid="true" @enderror>
                        @error('usuarios_extra') <p class="campo__error">{{ $message }}</p> @enderror
                    </div>
                    <div class="campo">
                        <label for="e-vence">Vence el</label>
                        <input id="e-vence" name="vence_en" type="date" value="{{ old('vence_en', $cliente->vence_en?->toDateString()) }}" @error('vence_en') aria-invalid="true" @enderror>
                        <small>Vacío: no vence. Después del vencimiento hay {{ config('restaurante.multiempresa.dias_gracia', 7) }} días de gracia y luego solo consulta.</small>
                        @error('vence_en') <p class="campo__error">{{ $message }}</p> @enderror
                    </div>
                    <div class="formulario__acciones">
                        <button type="submit" class="boton boton--accion">Guardar plan</button>
                    </div>
                </form>
            </section>

            @if ($enUso)
                <section class="tarjeta" aria-labelledby="uso-titulo">
                    <header class="tarjeta__cabecera">
                        <div>
                            <h2 id="uso-titulo">Usuarios del plan</h2>
                            <p>Extra en uso: <span class="cifra">{{ $extraEnUso }}</span> de <span class="cifra">{{ $cliente->usuarios_extra }}</span></p>
                        </div>
                    </header>
                    <ul class="uso">
                        @foreach ($incluidos as $grupo => $cantidad)
                            @php
                                $usados = $enUso[$grupo] ?? 0;
                                $porcentaje = $cantidad > 0 ? min(100, (int) (round($usados / $cantidad * 10) * 10)) : ($usados > 0 ? 100 : 0);
                                $clase = $usados > $cantidad ? 'uso__barra--excedido' : ($usados === $cantidad && $cantidad > 0 ? 'uso__barra--lleno' : '');
                            @endphp
                            <li class="uso__fila">
                                <span>{{ $gruposPlan[$grupo]['plural'] ?? ucfirst($grupo) }}</span>
                                <span class="cifra">{{ $usados }}/{{ $cantidad }}</span>
                                <span class="uso__barra {{ $clase }}" aria-hidden="true"><span class="ancho-{{ $porcentaje }}"></span></span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="tarjeta" aria-labelledby="pagos-titulo">
                <header class="tarjeta__cabecera"><h2 id="pagos-titulo">Contrataciones</h2></header>
                @if ($contrataciones->isEmpty())
                    <p class="vacio">Sin pagos registrados.</p>
                @else
                    <ul class="eventos eventos--apiladas">
                        @foreach ($contrataciones as $c)
                            <li>
                                <strong><span class="cifra">{{ $c->numero_orden }}</span> · {{ ucfirst($c->plan) }} {{ $c->periodo }}</strong>
                                <span class="eventos__meta"><span class="estado estado--{{ strtolower($c->estado) }}">{{ ucfirst(strtolower($c->estado)) }}</span> · <span class="cifra">${{ number_format((float) $c->total, 2) }}</span> · {{ $c->tipo === 'RENOVACION' ? 'renovación' : 'alta' }} · <span class="cifra">{{ ($c->fecha_pago ?? $c->fecha_creacion)?->format('d/m/Y') }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="tarjeta" aria-labelledby="actividad-titulo">
                <header class="tarjeta__cabecera"><h2 id="actividad-titulo">Actividad en la consola</h2></header>
                @if ($bitacora->isEmpty())
                    <p class="vacio">Los cambios que haga aquí quedarán registrados.</p>
                @else
                    <ul class="eventos">
                        @foreach ($bitacora as $evento)
                            <li>
                                <strong>{{ $evento->detalle }}</strong>
                                <span>{{ $evento->operador ?? 'Sistema' }} · <span class="cifra">{{ \Carbon\Carbon::parse($evento->fecha_hora)->format('d/m/Y H:i') }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
@endsection
