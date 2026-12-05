@extends('plataforma.marco')

@section('titulo', $usuario['nombre_completo'])

@php
    $u = $usuario;
    $sesion = $u['sesion'];
    $bloqueo = $u['bloqueo'];
    $grupoTexto = fn ($g) => $gruposPlan[$g]['nombre'] ?? ucfirst($g);
    $rolElegido = (int) old('id_rol', $u['id_rol']);
    $sinCupo = $errors->has('id_rol') && str_contains($errors->first('id_rol'), 'límite');
    $editable = ! in_array($cliente->estado, [\App\Models\EmpresaCliente::ELIMINADA, \App\Models\EmpresaCliente::CREANDO], true);
@endphp

@section('contenido')
    <a class="volver" href="{{ route('plataforma.empresas.show', $cliente) }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ $cliente->nombre }}</a>

    <header class="encabezado">
        <div>
            <div class="encabezado__titulo">
                <h1>{{ $u['nombre_completo'] }}</h1>
                @include('plataforma.partes.cuenta', ['u' => $u])
                @if ($sesion?->vigente) <span class="insignia">En línea</span> @endif
            </div>
            <p>{{ $u['correo'] }} · {{ $u['rol'] }} en <a href="{{ route('plataforma.empresas.show', $cliente) }}">{{ $cliente->nombre }}</a></p>
        </div>
        <div class="encabezado__acciones">
            @if ($sesion)
                <form method="POST" action="{{ route('plataforma.personal.sesion', [$cliente, $u['id']]) }}" data-confirmar="Tendrá que volver a entrar. No se pierde ningún dato." data-confirmar-titulo="¿Cerrar la sesión de {{ $u['nombre_completo'] }}?" data-confirmar-boton="Cerrar sesión">
                    @csrf
                    <button type="submit" class="boton boton--borde"><i class="ti ti-logout" aria-hidden="true"></i><span>Cerrar sesión</span></button>
                </form>
            @endif
            @if ($u['activo'] && $editable)
                <form method="POST" action="{{ route('plataforma.personal.enlace', [$cliente, $u['id']]) }}">
                    @csrf
                    <button type="submit" class="boton boton--borde" title="Enlace de un solo uso para que la persona cree o cambie su contraseña"><i class="ti ti-key" aria-hidden="true"></i><span>Enlace de contraseña</span></button>
                </form>
            @endif
        </div>
    </header>

    @if ($nueva = session('contrasena_nueva'))
        <section class="enlace-generado" aria-labelledby="clave-titulo">
            <h2 id="clave-titulo">Contraseña nueva de {{ $nueva['nombre'] }}</h2>
            @if ($nueva['clave'])
                <p>Désela a la persona: entra con <strong>{{ $nueva['correo'] }}</strong> y esta contraseña. No se volverá a mostrar.</p>
                <div class="enlace-generado__fila">
                    <label class="solo-lectores" for="clave-nueva">Contraseña</label>
                    <input id="clave-nueva" type="text" readonly value="{{ $nueva['clave'] }}" class="cifra" data-copiable>
                    <button type="button" class="boton boton--accion" data-copiar="clave-nueva"><i class="ti ti-copy" aria-hidden="true"></i><span>Copiar</span></button>
                </div>
            @else
                <p>Ya puede entrar con <strong>{{ $nueva['correo'] }}</strong> y la contraseña que escribió.</p>
            @endif
            <p class="tenue">Se cerró la sesión que tuviera abierta.</p>
        </section>
    @endif

    @if ($bloqueo)
        <p class="aviso aviso--prueba" role="status"><i class="ti ti-lock" aria-hidden="true"></i><span>
            Bloqueado {{ \App\Support\Plataforma\EstadoCuenta::esIndefinido($bloqueo) ? 'sin fecha de fin' : 'hasta el ' . \Carbon\Carbon::parse($bloqueo->bloqueado_hasta)->format('d/m/Y H:i') }}. Motivo: {{ $bloqueo->motivo_bloqueo ?? '—' }}.
        </span></p>
    @endif

    <dl class="hechos">
        <div><dt>Ingreso</dt><dd class="cifra">{{ $u['fecha_ingreso']?->format('d/m/Y') ?? '—' }}</dd></div>
        <div><dt>Último acceso</dt><dd><span class="cifra">{{ $u['ultimo_acceso']?->format('d/m/Y H:i') ?? '—' }}</span>@if ($u['ultima_ip']) <span class="tabla__secundario cifra">{{ $u['ultima_ip'] }}</span>@endif</dd></div>
        <div><dt>Sesión</dt><dd>
            @if ($sesion)
                {{ $sesion->dispositivo }} <span class="tabla__secundario">desde <span class="cifra">{{ \Carbon\Carbon::parse($sesion->fecha_inicio)->format('d/m/Y H:i') }}</span> · IP <span class="cifra">{{ $sesion->direccion_ip ?? '—' }}</span></span>
            @else
                <span class="tenue">Sin sesión abierta</span>
            @endif
        </dd></div>
        <div><dt>Cuenta como</dt><dd>{{ $grupoTexto($u['grupo']) }}</dd></div>
    </dl>

    <div class="ficha">
        <div>
            @if ($editable)
                <section class="tarjeta" aria-labelledby="datos-titulo">
                    <header class="tarjeta__cabecera">
                        <div>
                            <h2 id="datos-titulo">Datos y rol</h2>
                            <p>La contraseña se cambia en «Acceso» → «Restablecer contraseña».</p>
                        </div>
                    </header>
                    <form method="POST" action="{{ route('plataforma.personal.update', [$cliente, $u['id']]) }}" class="tarjeta__cuerpo formulario" data-confirmar-si-cambia="id_rol" data-confirmar="Cambiar el rol cambia lo que la persona puede hacer en el sistema y cierra su sesión." data-confirmar-titulo="¿Cambiar el rol de {{ $u['nombre_completo'] }}?" data-confirmar-boton="Cambiar rol">
                        @csrf @method('PUT')
                        <div class="campo">
                            <label for="p-nombre">Nombre</label>
                            <input id="p-nombre" name="nombre" type="text" required maxlength="50" value="{{ old('nombre', $u['nombre']) }}" @error('nombre') aria-invalid="true" @enderror>
                            @error('nombre') <p class="campo__error">{{ $message }}</p> @enderror
                        </div>
                        <div class="campo">
                            <label for="p-apellido">Apellidos</label>
                            <input id="p-apellido" name="apellido" type="text" required maxlength="50" value="{{ old('apellido', $u['apellido']) }}" @error('apellido') aria-invalid="true" @enderror>
                            @error('apellido') <p class="campo__error">{{ $message }}</p> @enderror
                        </div>
                        <div class="campo">
                            <label for="p-correo">Correo</label>
                            <input id="p-correo" name="correo" type="email" required maxlength="100" value="{{ old('correo', $u['correo']) }}" @error('correo') aria-invalid="true" @enderror>
                            <small>Es su usuario para entrar. Si lo cambia, se cierra su sesión.</small>
                            @error('correo') <p class="campo__error">{{ $message }}</p> @enderror
                        </div>
                        <div class="campo">
                            <label for="p-rol">Rol</label>
                            <select id="p-rol" name="id_rol" required data-rol-selector data-valor-original="{{ $u['id_rol'] }}" @error('id_rol') aria-invalid="true" @enderror>
                                @foreach ($roles as $rol)
                                    <option value="{{ $rol['id'] }}" data-puesto="{{ $rol['puesto'] }}" @selected($rolElegido === $rol['id'])>{{ $rol['nombre'] }} · {{ mb_strtolower($grupoTexto($rol['grupo'])) }}</option>
                                @endforeach
                            </select>
                            @error('id_rol') <p class="campo__error">{{ $message }}</p> @enderror
                        </div>
                        @include('plataforma.partes.puesto', ['e' => $errors, 'valores' => $puesto])
                        @if ($sinCupo)
                            <label class="casilla campo--ancho"><input type="checkbox" name="ignorar_limite" value="1"><span>Aunque pase el límite de usuarios del plan.</span></label>
                        @endif
                        <div class="formulario__acciones">
                            <button type="submit" class="boton boton--accion">Guardar cambios</button>
                        </div>
                    </form>
                </section>
            @endif

            <section class="tarjeta" aria-labelledby="historial-titulo">
                <header class="tarjeta__cabecera">
                    <h2 id="historial-titulo">Historial en la consola</h2>
                    <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.auditoria', ['usuario' => $cliente->id_empresa . ':' . $u['id']]) }}">Completo <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                </header>
                @include('plataforma.partes.eventos', ['eventos' => $bitacora, 'conEmpresa' => false, 'vacio' => 'Nadie de la consola ha cambiado esta cuenta.'])
            </section>

            <section class="tarjeta" aria-labelledby="sistema-titulo">
                <header class="tarjeta__cabecera">
                    <div>
                        <h2 id="sistema-titulo">Actividad en el restaurante</h2>
                        <p>Últimos eventos de la bitácora del propio restaurante.</p>
                    </div>
                </header>
                @if ($actividad->isEmpty())
                    <p class="vacio">Sin eventos registrados.</p>
                @else
                    <ul class="eventos">
                        @foreach ($actividad as $evento)
                            <li><strong>{{ $evento->detalles }}</strong><span>{{ $evento->evento }} · <span class="cifra">{{ \Carbon\Carbon::parse($evento->fecha_hora)->format('d/m/Y H:i') }}</span></span></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        @if ($editable)
            <div class="ficha__lateral">
                <section class="tarjeta tarjeta--peligro" aria-labelledby="acceso-titulo">
                    <header class="tarjeta__cabecera">
                        <div>
                            <h2 id="acceso-titulo">Acceso</h2>
                            <p>Todo queda en la auditoría.</p>
                        </div>
                    </header>
                    <div class="tarjeta__cuerpo pila">
                        @if ($u['activo'])
                            <form method="POST" action="{{ route('plataforma.personal.activo', [$cliente, $u['id']]) }}" data-confirmar="No podrá entrar y se cerrará su sesión. Sus pedidos, turnos y facturas se conservan." data-confirmar-titulo="¿Desactivar a {{ $u['nombre_completo'] }}?" data-confirmar-boton="Desactivar">
                                @csrf @method('PATCH')
                                <input type="hidden" name="activo" value="0">
                                <button type="submit" class="boton boton--peligro boton--bloque"><i class="ti ti-user-off" aria-hidden="true"></i><span>Desactivar cuenta</span></button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('plataforma.personal.activo', [$cliente, $u['id']]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="activo" value="1">
                                @if ((int) session('forzar_activar') === $u['id'])
                                    <input type="hidden" name="ignorar_limite" value="1">
                                    <button type="submit" class="boton boton--accion boton--bloque"><i class="ti ti-user-check" aria-hidden="true"></i><span>Activar de todos modos</span></button>
                                @else
                                    <button type="submit" class="boton boton--accion boton--bloque"><i class="ti ti-user-check" aria-hidden="true"></i><span>Activar cuenta</span></button>
                                @endif
                            </form>
                        @endif

                        <details class="desplegable desplegable--suelto" @if ($errors->has('contrasena')) open @endif>
                            <summary>Restablecer contraseña</summary>
                            <form method="POST" action="{{ route('plataforma.personal.contrasena', [$cliente, $u['id']]) }}" class="formulario formulario--una" data-confirmar="La contraseña anterior deja de servir y se cierra su sesión." data-confirmar-titulo="¿Cambiar la contraseña de {{ $u['nombre_completo'] }}?" data-confirmar-boton="Cambiar contraseña">
                                @csrf @method('PUT')
                                <fieldset class="grupo campo">
                                    <legend>Contraseña nueva</legend>
                                    <label class="casilla"><input type="radio" name="modo" value="generar" @checked(old('modo', 'generar') === 'generar')><span>Generar una (se muestra una vez para dársela)</span></label>
                                    <label class="casilla"><input type="radio" name="modo" value="escribir" @checked(old('modo') === 'escribir')><span>Escribirla yo</span></label>
                                </fieldset>
                                <div class="campo">
                                    <label for="clave">Contraseña <span class="tenue">(si la escribe)</span></label>
                                    <input id="clave" name="contrasena" type="password" autocomplete="new-password" maxlength="100" @error('contrasena') aria-invalid="true" aria-describedby="clave-error" @enderror>
                                    <small>Al menos 12 caracteres, con mayúsculas, minúsculas y números.</small>
                                    @error('contrasena') <p class="campo__error" id="clave-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="campo">
                                    <label for="clave-confirmacion">Repítala</label>
                                    <input id="clave-confirmacion" name="contrasena_confirmation" type="password" autocomplete="new-password" maxlength="100">
                                </div>
                                <div class="formulario__acciones"><button type="submit" class="boton boton--accion"><i class="ti ti-key" aria-hidden="true"></i><span>Cambiar contraseña</span></button></div>
                            </form>
                        </details>

                        @if ($bloqueo)
                            <form method="POST" action="{{ route('plataforma.personal.desbloquear', [$cliente, $u['id']]) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="boton boton--borde boton--bloque"><i class="ti ti-lock-open" aria-hidden="true"></i><span>Quitar bloqueo</span></button>
                            </form>
                        @else
                            <details class="desplegable desplegable--suelto">
                                <summary>Bloquear el acceso</summary>
                                <form method="POST" action="{{ route('plataforma.personal.bloquear', [$cliente, $u['id']]) }}" class="formulario formulario--una" data-confirmar="No podrá entrar mientras dure el bloqueo y se cierra su sesión. La cuenta y sus datos no cambian." data-confirmar-titulo="¿Bloquear a {{ $u['nombre_completo'] }}?" data-confirmar-boton="Bloquear">
                                    @csrf @method('PATCH')
                                    <div class="campo">
                                        <label for="horas">Durante</label>
                                        <select id="horas" name="horas">
                                            <option value="1">1 hora</option><option value="24" selected>24 horas</option><option value="72">3 días</option><option value="168">7 días</option><option value="0">Hasta que lo quite</option>
                                        </select>
                                    </div>
                                    <div class="campo">
                                        <label for="motivo-bloqueo">Motivo</label>
                                        <input id="motivo-bloqueo" name="motivo" type="text" required maxlength="255" @error('motivo') aria-invalid="true" @enderror>
                                        @error('motivo') <p class="campo__error">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="formulario__acciones"><button type="submit" class="boton boton--peligro">Bloquear</button></div>
                                </form>
                            </details>
                        @endif

                        <details class="desplegable desplegable--suelto">
                            <summary>Eliminar cuenta</summary>
                            <form method="POST" action="{{ route('plataforma.personal.destroy', [$cliente, $u['id']]) }}" class="formulario formulario--una">
                                @csrf @method('DELETE')
                                <div class="consecuencias">
                                    <ul>
                                        <li>Solo se puede eliminar una cuenta <strong>sin pedidos, turnos ni facturas</strong>. Si los tiene, el sistema lo impide para no perder el historial: desactívela en su lugar.</li>
                                        <li>Tampoco se elimina al único administrador del restaurante.</li>
                                        <li>No se puede deshacer.</li>
                                    </ul>
                                </div>
                                <label class="casilla"><input type="checkbox" name="confirmacion" value="1" required><span>Entiendo que la cuenta de {{ $u['nombre_completo'] }} se eliminará.</span></label>
                                @error('confirmacion') <p class="campo__error">{{ $message }}</p> @enderror
                                <div class="formulario__acciones"><button type="submit" class="boton boton--peligro"><i class="ti ti-trash" aria-hidden="true"></i><span>Eliminar cuenta</span></button></div>
                            </form>
                        </details>
                    </div>
                </section>
            </div>
        @endif
    </div>
@endsection
