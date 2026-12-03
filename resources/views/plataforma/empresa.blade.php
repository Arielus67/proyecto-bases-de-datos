@extends('plataforma.marco')

@section('titulo', $cliente->nombre)

@php
    $situacion = $resumen['situacion'];
    $personal = $resumen['personal'];
    $error = $resumen['error'];
    $dias = $cliente->diasParaVencer();
    $ep = $errors->personal;
    $ee = $errors->eliminar;
    $extraEnUso = $enUso ? \App\Support\PlanEmpresa::extraEnUso($cliente, $enUso) : 0;
    $rolElegido = (int) old('id_rol', 0);
    $grupoTexto = fn ($g) => $gruposPlan[$g]['nombre'] ?? ucfirst($g);
    $eliminada = $cliente->estado === \App\Models\EmpresaCliente::ELIMINADA;
    $creando = $cliente->estado === \App\Models\EmpresaCliente::CREANDO;
    $cerrada = in_array($cliente->estado, [\App\Models\EmpresaCliente::SUSPENDIDA, \App\Models\EmpresaCliente::INACTIVA], true);
    $riesgos = session('riesgos', []);
    $sinVencimiento = old('sin_vencimiento', $cliente->vence_en === null && ! old('vence_en') ? '1' : null);
    $forzar = session('forzar_activar');
    $abrirAgregar = $ep->any() || old('nombre') && ! $errors->any();
@endphp

@section('contenido')
    <a class="volver" href="{{ route('plataforma.empresas.index') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Restaurantes</a>

    <header class="encabezado">
        <div>
            <div class="encabezado__titulo">
                <h1>{{ $cliente->nombre }}</h1>
                @include('plataforma.partes.situacion', ['s' => $situacion])
                <span class="insignia insignia--{{ $cliente->plan }}">{{ $cliente->nombrePlan() }}</span>
            </div>
            <p>
                N.º <span class="cifra">{{ $cliente->id_empresa }}</span> · base <strong>{{ $cliente->base_datos }}</strong>@if ($principal) (principal)@endif
                @if ($nombreComercial && $nombreComercial !== $cliente->nombre) · se presenta como «{{ $nombreComercial }}» @endif
                @unless ($cliente->configurada) · el administrador todavía no entra por primera vez @endunless
            </p>
        </div>
        @if (! $eliminada && ! $creando)
            <div class="encabezado__acciones">
                @if ($cerrada)
                    <form method="POST" action="{{ route('plataforma.empresas.estado', $cliente) }}" data-confirmar="El personal de «{{ $cliente->nombre }}» podrá volver a entrar." data-confirmar-titulo="¿Reactivar «{{ $cliente->nombre }}»?" data-confirmar-boton="Reactivar" data-confirmar-seguro>
                        @csrf @method('PATCH')
                        <input type="hidden" name="accion" value="{{ $cliente->estado === \App\Models\EmpresaCliente::SUSPENDIDA ? 'reactivar' : 'activar' }}">
                        <button type="submit" class="boton boton--accion"><i class="ti ti-player-play" aria-hidden="true"></i><span>{{ $cliente->estado === \App\Models\EmpresaCliente::SUSPENDIDA ? 'Reactivar' : 'Activar' }}</span></button>
                    </form>
                @endif
                @if ($cliente->bloqueada())
                    <form method="POST" action="{{ route('plataforma.empresas.desbloquear', $cliente) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="boton boton--accion"><i class="ti ti-lock-open" aria-hidden="true"></i><span>Quitar bloqueo</span></button>
                    </form>
                @endif
                @if ($resumen['sesiones'] > 0 || $personal->contains(fn ($p) => $p['sesion'] !== null))
                    <form method="POST" action="{{ route('plataforma.empresas.sesiones', $cliente) }}" data-confirmar="Quien esté usando el sistema en «{{ $cliente->nombre }}» tendrá que entrar de nuevo. No se pierde ningún dato." data-confirmar-titulo="¿Cerrar todas las sesiones?" data-confirmar-boton="Cerrar sesiones">
                        @csrf
                        <button type="submit" class="boton boton--borde"><i class="ti ti-logout" aria-hidden="true"></i><span>Cerrar sesiones</span></button>
                    </form>
                @endif
                <a href="{{ route('plataforma.auditoria', ['empresa' => $cliente->id_empresa]) }}" class="boton boton--borde"><i class="ti ti-history" aria-hidden="true"></i><span>Historial</span></a>
            </div>
        @endif
    </header>

    @if ($error)
        <p class="aviso aviso--error" role="alert"><i class="ti ti-database-off" aria-hidden="true"></i><span>La base {{ $cliente->base_datos }} no responde; no se puede ver ni cambiar su personal. Detalle técnico: {{ \Illuminate\Support\Str::limit($error, 160) }}</span></p>
    @endif
    @if ($creando)
        <p class="aviso aviso--prueba" role="status"><i class="ti ti-loader" aria-hidden="true"></i><span>La base de este restaurante se está creando (o falló a medias). La tarea onvo:conciliar la reintenta cada 5 minutos.</span></p>
    @endif
    @if ($eliminada)
        <div class="aviso aviso--error" role="status">
            <i class="ti ti-trash" aria-hidden="true"></i>
            <span>Eliminado el <span class="cifra">{{ $cliente->eliminada_en?->format('d/m/Y H:i') }}</span>. Motivo: {{ $cliente->motivo_estado ?? '—' }}. Su base y sus pagos se conservan.</span>
            <form method="POST" action="{{ route('plataforma.empresas.restaurar', $cliente) }}" class="aviso__accion" data-confirmar="Volverá a aparecer en la lista, desactivado. Después decida si lo activa." data-confirmar-titulo="¿Restaurar «{{ $cliente->nombre }}»?" data-confirmar-boton="Restaurar" data-confirmar-seguro>
                @csrf
                <button type="submit" class="boton boton--borde boton--compacto">Restaurar</button>
            </form>
        </div>
    @elseif ($cerrada || $cliente->bloqueada())
        <p class="aviso aviso--prueba" role="status"><i class="ti ti-lock" aria-hidden="true"></i><span>
            {{ $cliente->bloqueada() && ! $cerrada ? 'Bloqueado hasta el ' . $cliente->bloqueado_hasta->format('d/m/Y H:i') : ($cliente->estado === \App\Models\EmpresaCliente::SUSPENDIDA ? 'Suspendido' : 'Desactivado') }}:
            nadie de su personal puede entrar. Motivo: {{ $cliente->motivo_estado ?? '—' }}.
        </span></p>
    @endif

    {{-- Datos generales --}}
    <dl class="hechos">
        <div><dt>Registro</dt><dd class="cifra">{{ $cliente->fecha_creacion?->format('d/m/Y') ?? '—' }}</dd></div>
        <div><dt>Última actividad</dt><dd class="cifra">{{ $resumen['ultima_actividad']?->format('d/m/Y H:i') ?? '—' }}</dd></div>
        <div><dt>Empleados</dt><dd><span class="cifra">{{ $resumen['usuarios'] ?? '—' }}</span> <span class="tenue">activos de</span> <span class="cifra">{{ $resumen['empleados'] }}</span></dd></div>
        <div><dt>En línea</dt><dd class="cifra">{{ $resumen['sesiones'] }}</dd></div>
        <div><dt>Vence</dt><dd>
            @if ($dias === null) Sin vencimiento
            @elseif ($dias >= 0) <span class="cifra">{{ $cliente->vence_en->format('d/m/Y') }}</span> <span class="tenue">({{ $dias }} {{ $dias === 1 ? 'día' : 'días' }})</span>
            @else <span class="cifra">{{ $cliente->vence_en->format('d/m/Y') }}</span> <span class="tenue">(hace {{ abs($dias) }} {{ abs($dias) === 1 ? 'día' : 'días' }})</span>
            @endif
        </dd></div>
        <div><dt>Contacto</dt><dd>
            @if ($contacto)
                {{ trim($contacto->nombre_contacto . ' ' . $contacto->apellido_contacto) }}
                <span class="tabla__secundario">{{ $contacto->correo }}@if ($contacto->telefono) · <span class="cifra">{{ $contacto->telefono }}</span>@endif</span>
            @else
                <span class="tenue">Sin contratación registrada</span>
            @endif
        </dd></div>
    </dl>

    <div class="ficha">
        {{-- ============================== Personal --}}
        <div>
            <section class="tarjeta" aria-labelledby="personal-titulo">
                <header class="tarjeta__cabecera">
                    <div>
                        <h2 id="personal-titulo">Personal</h2>
                        <p>{{ $resumen['propietarios']->count() }} {{ $resumen['propietarios']->count() === 1 ? 'propietario' : 'propietarios' }} · {{ $resumen['bloqueados'] }} {{ $resumen['bloqueados'] === 1 ? 'bloqueado' : 'bloqueados' }}</p>
                    </div>
                </header>
                <div class="tabla-envoltura">
                    <table class="tabla tabla--compacta tabla--apilable">
                        <thead>
                            <tr>
                                <th scope="col">Persona</th>
                                <th scope="col">Rol</th>
                                <th scope="col">Estado</th>
                                <th scope="col" class="numero">Último acceso</th>
                                <th scope="col"><span class="solo-lectores">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($personal as $u)
                                <tr class="{{ $u['estado'] === 'activo' ? '' : 'fila-inactiva' }}">
                                    <td data-etiqueta="Persona">
                                        <a class="tabla__principal" href="{{ route('plataforma.personal.show', [$cliente, $u['id']]) }}">{{ $u['nombre_completo'] }}</a>
                                        <span class="tabla__secundario">{{ $u['correo'] }}</span>
                                    </td>
                                    <td data-etiqueta="Rol">
                                        {{ $u['rol'] }}
                                        @if (mb_strtolower($u['rol']) !== mb_strtolower($grupoTexto($u['grupo'])))
                                            <span class="tabla__secundario">cuenta como {{ mb_strtolower($grupoTexto($u['grupo'])) }}</span>
                                        @endif
                                    </td>
                                    <td data-etiqueta="Estado">
                                        @include('plataforma.partes.cuenta', ['u' => $u])
                                        @if ($u['sesion']?->vigente)
                                            <span class="tabla__secundario sin-corte">en línea</span>
                                        @endif
                                    </td>
                                    <td data-etiqueta="Último acceso" class="numero"><span class="cifra">{{ $u['ultimo_acceso']?->format('d/m/Y H:i') ?? '—' }}</span></td>
                                    <td class="tabla__celda-acciones">
                                        <div class="tabla__acciones">
                                            @if (! $eliminada)
                                                @if ($u['activo'])
                                                    <form method="POST" action="{{ route('plataforma.personal.activo', [$cliente, $u['id']]) }}" data-confirmar="No podrá entrar y se cerrará su sesión. Sus pedidos, turnos y facturas se conservan." data-confirmar-titulo="¿Desactivar a {{ $u['nombre_completo'] }}?" data-confirmar-boton="Desactivar">
                                                        @csrf @method('PATCH')
                                                        <input type="hidden" name="activo" value="0">
                                                        <button type="submit" class="boton-texto boton-texto--peligro">Desactivar<span class="solo-lectores"> a {{ $u['nombre_completo'] }}</span></button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('plataforma.personal.activo', [$cliente, $u['id']]) }}">
                                                        @csrf @method('PATCH')
                                                        <input type="hidden" name="activo" value="1">
                                                        @if ((int) $forzar === $u['id'])
                                                            <input type="hidden" name="ignorar_limite" value="1">
                                                            <button type="submit" class="boton-texto boton-texto--accion">Activar de todos modos<span class="solo-lectores"> a {{ $u['nombre_completo'] }}</span></button>
                                                        @else
                                                            <button type="submit" class="boton-texto">Activar<span class="solo-lectores"> a {{ $u['nombre_completo'] }}</span></button>
                                                        @endif
                                                    </form>
                                                @endif
                                            @endif
                                            <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.personal.show', [$cliente, $u['id']]) }}">Ver<span class="solo-lectores"> a {{ $u['nombre_completo'] }}</span></a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="fila-vacia"><td colspan="5"><div class="vacio"><i class="ti ti-users" aria-hidden="true"></i>{{ $error ? 'No se pudo leer el personal.' : 'Sin personal registrado.' }}</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($roles->isNotEmpty() && ! $eliminada)
                    <details class="desplegable" id="agregar-personal" @if ($abrirAgregar) open @endif>
                        <summary><i class="ti ti-user-plus" aria-hidden="true"></i> Agregar a alguien al personal</summary>
                        <form method="POST" action="{{ route('plataforma.personal.store', $cliente) }}" class="formulario">
                            @csrf
                            <p class="formulario__nota campo--ancho">Se crea activo. Sin contraseña, se genera un enlace para que la persona la cree.</p>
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
                            @include('plataforma.partes.puesto', ['e' => $ep, 'valores' => []])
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
                    </details>
                @endif
            </section>

            <section class="tarjeta" aria-labelledby="actividad-titulo">
                <header class="tarjeta__cabecera">
                    <h2 id="actividad-titulo">Historial en la consola</h2>
                    <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.auditoria', ['empresa' => $cliente->id_empresa]) }}">Completo <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                </header>
                @include('plataforma.partes.eventos', ['eventos' => $bitacora, 'conEmpresa' => false, 'vacio' => 'Los cambios que haga aquí quedarán registrados.'])
            </section>
        </div>

        {{-- ============================== Lateral: plan, uso, pagos, acceso --}}
        <div class="ficha__lateral">
            @if (! $eliminada)
                <section class="tarjeta" aria-labelledby="plan-titulo">
                    <header class="tarjeta__cabecera"><h2 id="plan-titulo">Plan y vigencia</h2></header>
                    <form method="POST" action="{{ route('plataforma.empresas.update', $cliente) }}" class="tarjeta__cuerpo formulario formulario--una">
                        @csrf @method('PUT')
                        @if ($riesgos)
                            <div class="aviso aviso--prueba campo--ancho" role="alert">
                                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                                <div>
                                    <strong>Revise antes de guardar:</strong>
                                    <ul class="lista-riesgos">@foreach ($riesgos as $riesgo)<li>{{ $riesgo }}</li>@endforeach</ul>
                                    <label class="casilla"><input type="checkbox" name="confirmar_riesgo" value="1" required><span>Entiendo las consecuencias y quiero guardar.</span></label>
                                </div>
                            </div>
                        @endif
                        <div class="campo">
                            <label for="e-nombre">Nombre en la plataforma</label>
                            <input id="e-nombre" name="nombre" type="text" required maxlength="100" value="{{ old('nombre', $cliente->nombre) }}" @error('nombre') aria-invalid="true" @enderror>
                            @error('nombre') <p class="campo__error">{{ $message }}</p> @enderror
                        </div>
                        <div class="campo">
                            <label for="e-plan">Plan</label>
                            <select id="e-plan" name="plan" required>
                                @foreach ($planes as $clave => $p)
                                    <option value="{{ $clave }}" @selected(old('plan', $cliente->plan) === $clave)>{{ $p['nombre'] }} · {{ \App\Support\Formato::monto($p['mensual']) }} al mes</option>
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
                            <input id="e-vence" name="vence_en" type="date" value="{{ old('vence_en', $cliente->vence_en?->toDateString()) }}" data-sin-vencimiento-fecha @error('vence_en') aria-invalid="true" @enderror>
                            <label class="casilla"><input type="checkbox" name="sin_vencimiento" value="1" data-sin-vencimiento @checked($sinVencimiento)><span>Sin vencimiento (uso indefinido sin pagar)</span></label>
                            <small>Después del vencimiento hay {{ config('restaurante.multiempresa.dias_gracia', 7) }} días de gracia y luego solo consulta.</small>
                            @error('vence_en') <p class="campo__error">{{ $message }}</p> @enderror
                        </div>
                        <div class="formulario__acciones">
                            <button type="submit" class="boton boton--accion">Guardar plan</button>
                        </div>
                    </form>
                </section>
            @endif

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
                                <span class="eventos__meta"><span class="estado estado--{{ strtolower($c->estado) }}">{{ ucfirst(strtolower($c->estado)) }}</span> · <span class="cifra">{{ \App\Support\Formato::monto($c->total, $c->moneda) }}</span> · {{ $c->tipo === 'RENOVACION' ? 'renovación' : 'alta' }} · <span class="cifra">{{ ($c->fecha_pago ?? $c->fecha_creacion)?->format('d/m/Y') }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if (! $eliminada && ! $creando && ! $principal)
                <section class="tarjeta tarjeta--peligro" aria-labelledby="acceso-titulo">
                    <header class="tarjeta__cabecera">
                        <div>
                            <h2 id="acceso-titulo">Acceso y eliminación</h2>
                            <p>Ninguna de estas acciones borra datos. Todas quedan en la auditoría.</p>
                        </div>
                    </header>

                    @unless ($cerrada)
                        <details class="desplegable">
                            <summary>Desactivar o suspender</summary>
                            <form method="POST" action="{{ route('plataforma.empresas.estado', $cliente) }}" class="formulario formulario--una" data-confirmar="Nadie de su personal podrá entrar y se cerrarán las sesiones abiertas. Sus datos se conservan y puede volver a activarlo cuando quiera." data-confirmar-titulo="¿Cerrar el acceso a «{{ $cliente->nombre }}»?" data-confirmar-boton="Cerrar el acceso">
                                @csrf @method('PATCH')
                                <fieldset class="grupo">
                                    <legend>Acción</legend>
                                    <div class="segmentado-radio">
                                        <label><input type="radio" name="accion" value="suspender" checked>Suspender</label>
                                        <label><input type="radio" name="accion" value="desactivar">Desactivar</label>
                                    </div>
                                    <small class="tenue">Suspender: por falta de pago o un problema. Desactivar: el cliente dejó de usar el sistema.</small>
                                </fieldset>
                                <div class="campo">
                                    <label for="motivo-estado">Motivo</label>
                                    <input id="motivo-estado" name="motivo" type="text" required maxlength="255" value="{{ old('motivo') }}" placeholder="Pago pendiente desde marzo…" @error('motivo') aria-invalid="true" @enderror>
                                    @error('motivo') <p class="campo__error">{{ $message }}</p> @enderror
                                </div>
                                <div class="formulario__acciones"><button type="submit" class="boton boton--peligro">Cerrar el acceso</button></div>
                            </form>
                        </details>
                    @endunless

                    @unless ($cliente->bloqueada())
                        <details class="desplegable">
                            <summary>Bloquear por un tiempo</summary>
                            <form method="POST" action="{{ route('plataforma.empresas.bloquear', $cliente) }}" class="formulario formulario--una" data-confirmar="Nadie de su personal podrá entrar hasta que pase el tiempo elegido o quite el bloqueo. Se cierran las sesiones abiertas." data-confirmar-titulo="¿Bloquear «{{ $cliente->nombre }}»?" data-confirmar-boton="Bloquear">
                                @csrf @method('PATCH')
                                <div class="campo">
                                    <label for="horas-bloqueo">Durante</label>
                                    <select id="horas-bloqueo" name="horas">
                                        <option value="1">1 hora</option><option value="4">4 horas</option><option value="24" selected>24 horas</option><option value="72">3 días</option><option value="168">7 días</option>
                                    </select>
                                </div>
                                <div class="campo">
                                    <label for="motivo-bloqueo">Motivo</label>
                                    <input id="motivo-bloqueo" name="motivo" type="text" required maxlength="255" placeholder="Actividad sospechosa, mantenimiento…">
                                </div>
                                <div class="formulario__acciones"><button type="submit" class="boton boton--peligro">Bloquear</button></div>
                            </form>
                        </details>
                    @endunless

                    <details class="desplegable" @if ($ee->any()) open @endif>
                        <summary>Eliminar restaurante</summary>
                        <form method="POST" action="{{ route('plataforma.empresas.destroy', $cliente) }}" class="formulario formulario--una">
                            @csrf @method('DELETE')
                            <div class="consecuencias">
                                <p><strong>Qué pasa al eliminar:</strong></p>
                                <ul>
                                    <li>Deja de aparecer en la lista y nadie de su personal puede entrar.</li>
                                    <li>Se cierran todas sus sesiones.</li>
                                    <li><strong>No se borra nada:</strong> su base {{ $cliente->base_datos }}, sus pagos y la auditoría se conservan.</li>
                                    <li>Se puede restaurar desde «Eliminados».</li>
                                </ul>
                            </div>
                            <div class="campo">
                                <label for="motivo-eliminar">Motivo</label>
                                <input id="motivo-eliminar" name="motivo" type="text" required maxlength="255" value="{{ old('motivo') }}" @if ($ee->has('motivo')) aria-invalid="true" @endif>
                                @if ($ee->has('motivo')) <p class="campo__error">{{ $ee->first('motivo') }}</p> @endif
                            </div>
                            <div class="campo">
                                <label for="confirmacion-eliminar">Escriba <strong>{{ $cliente->nombre }}</strong> para confirmar</label>
                                <input id="confirmacion-eliminar" name="confirmacion" type="text" required autocomplete="off" @if ($ee->has('confirmacion')) aria-invalid="true" @endif>
                                @if ($ee->has('confirmacion')) <p class="campo__error">{{ $ee->first('confirmacion') }}</p> @endif
                            </div>
                            <div class="campo">
                                <label for="contrasena-eliminar">Su contraseña de la consola</label>
                                <input id="contrasena-eliminar" name="contrasena" type="password" required autocomplete="current-password" @if ($ee->has('contrasena')) aria-invalid="true" @endif>
                                @if ($ee->has('contrasena')) <p class="campo__error">{{ $ee->first('contrasena') }}</p> @endif
                            </div>
                            <div class="formulario__acciones"><button type="submit" class="boton boton--peligro"><i class="ti ti-trash" aria-hidden="true"></i><span>Eliminar restaurante</span></button></div>
                        </form>
                    </details>
                </section>
            @endif
        </div>
    </div>
@endsection
