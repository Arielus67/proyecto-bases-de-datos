@extends('plataforma.marco')

@section('titulo', 'Panel')

@php
    $i = $indicadores;
    $dinero = fn ($v) => number_format((float) $v, 2, '.', ',');
    $variacion = $i['altas_mes'] - $i['altas_mes_anterior'];
    $sinIngresos = collect($graficas['ingresos']['valores'])->sum() == 0;
    $sinActividad = collect($graficas['actividad']['valores'])->sum() === 0;
    $tablaGrafica = [
        'restaurantes' => ['Restaurantes registrados al cierre de cada mes', 'Restaurantes'],
        'usuarios' => ['Cuentas del personal al cierre de cada mes', 'Cuentas'],
        'ingresos' => ['Cobrado por mes (USD, con IVA)', 'USD'],
        'actividad' => ['Eventos de la auditoría por día', 'Eventos'],
        'situacion' => ['Restaurantes por situación', 'Restaurantes'],
    ];
@endphp

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Panel</h1>
            <p>Estado de todos los restaurantes, sus cuentas y sus pagos. Cifras calculadas al momento desde la base central y la base de cada restaurante.</p>
        </div>
        <div class="encabezado__acciones">
            <a href="{{ route('plataforma.empresas.create') }}" class="boton boton--accion"><i class="ti ti-plus" aria-hidden="true"></i><span>Nuevo restaurante</span></a>
        </div>
    </header>

    {{-- Indicadores: tres grupos en una sola banda, sin tarjetas sueltas --}}
    <section class="resumen" aria-label="Indicadores">
        <dl class="resumen__grupo">
            <dt class="resumen__titulo"><a href="{{ route('plataforma.empresas.index') }}">Restaurantes</a></dt>
            <dd>
                <dl class="resumen__cifras">
                    <div class="resumen__principal"><dt>Total</dt><dd class="cifra">{{ $i['restaurantes'] }}</dd></div>
                    <div><dt>Con acceso</dt><dd class="cifra">{{ $i['activos'] }}</dd></div>
                    <div><dt>Desactivados</dt><dd class="cifra">{{ $i['inactivos'] }}</dd></div>
                    <div @class(['resumen--atencion' => $i['suspendidos'] > 0])><dt>Suspendidos o bloqueados</dt><dd class="cifra">{{ $i['suspendidos'] }}</dd></div>
                    <div><dt>Nuevos en 30 días</dt><dd class="cifra">{{ $i['nuevos30'] }}</dd></div>
                    <div><dt>Altas este mes</dt><dd><span class="cifra">{{ $i['altas_mes'] }}</span> <span class="tenue variacion">{{ $variacion === 0 ? 'igual que el mes pasado' : ($variacion > 0 ? '+' . $variacion : $variacion) . ' vs. mes pasado' }}</span></dd></div>
                </dl>
            </dd>
        </dl>
        <dl class="resumen__grupo">
            <dt class="resumen__titulo"><a href="{{ route('plataforma.usuarios') }}">Cuentas del personal</a></dt>
            <dd>
                <dl class="resumen__cifras">
                    <div class="resumen__principal"><dt>Total</dt><dd class="cifra">{{ $i['usuarios'] }}</dd></div>
                    <div><dt>Activas</dt><dd class="cifra">{{ $i['usuarios_activos'] }}</dd></div>
                    <div @class(['resumen--atencion' => $i['usuarios_bloqueados'] > 0])><dt>Bloqueadas</dt><dd class="cifra">{{ $i['usuarios_bloqueados'] }}</dd></div>
                    <div><dt>Propietarios</dt><dd class="cifra">{{ $i['propietarios'] }}</dd></div>
                    <div><dt><a href="{{ route('plataforma.sesiones', ['estado' => 'vigente']) }}">En línea ahora</a></dt><dd class="cifra">{{ $i['en_linea'] }}</dd></div>
                </dl>
            </dd>
        </dl>
        <dl class="resumen__grupo">
            <dt class="resumen__titulo"><a href="{{ route('plataforma.planes') }}">Suscripciones</a></dt>
            <dd>
                <dl class="resumen__cifras">
                    <div class="resumen__principal"><dt>Vigentes</dt><dd class="cifra">{{ $i['vigentes'] }}</dd></div>
                    <div @class(['resumen--atencion' => $i['gracia'] > 0])><dt>En gracia</dt><dd class="cifra">{{ $i['gracia'] }}</dd></div>
                    <div @class(['resumen--error' => $i['vencidas'] > 0])><dt>Vencidas</dt><dd class="cifra">{{ $i['vencidas'] }}</dd></div>
                    <div><dt>Valor mensual (sin IVA)</dt><dd class="cifra">${{ $dinero($i['mensual']) }}</dd></div>
                    <div><dt>Cobrado en 30 días</dt><dd class="cifra">${{ $dinero($i['cobrado30']) }}</dd></div>
                </dl>
            </dd>
        </dl>
    </section>

    @if ($alertas)
        <section class="tarjeta alertas" aria-labelledby="alertas-titulo">
            <header class="tarjeta__cabecera"><h2 id="alertas-titulo">Requiere atención</h2></header>
            <ul>
                @foreach ($alertas as $alerta)
                    <li class="alerta alerta--{{ $alerta['tipo'] }}">
                        <i class="ti ti-{{ $alerta['icono'] }}" aria-hidden="true"></i>
                        <div>
                            <strong>{{ $alerta['texto'] }} <span class="cifra">({{ $alerta['total'] }})</span></strong>
                            <p>
                                @if (isset($alerta['ips']))
                                    @foreach ($alerta['ips'] as $ip)
                                        <span class="cifra">{{ $ip->direccion_ip ?? 'IP desconocida' }}</span>: {{ $ip->intentos }} {{ $ip->intentos == 1 ? 'intento' : 'intentos' }}@if (! $loop->last) · @endif
                                    @endforeach
                                @else
                                    @foreach ($alerta['filas'] as $fila)
                                        <a href="{{ route('plataforma.empresas.show', $fila['empresa']) }}">{{ $fila['empresa']->nombre }}</a>@if (! $loop->last), @endif
                                    @endforeach
                                    @if ($alerta['total'] > $alerta['filas']->count()) y {{ $alerta['total'] - $alerta['filas']->count() }} más @endif
                                @endif
                            </p>
                        </div>
                        @if ($alerta['filtro'])
                            <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.empresas.index', ['estado' => $alerta['filtro']]) }}">Ver <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                        @else
                            <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.auditoria', ['accion' => 'sospechosa']) }}">Ver <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="graficas">
        @foreach (['restaurantes', 'usuarios', 'ingresos', 'situacion', 'actividad'] as $clave)
            @php
                $vacia = ($clave === 'ingresos' && $sinIngresos) || ($clave === 'actividad' && $sinActividad) || collect($graficas[$clave]['valores'])->isEmpty();
            @endphp
            <section @class(['tarjeta', 'grafica', 'grafica--ancha' => in_array($clave, ['actividad'], true)]) aria-labelledby="g-{{ $clave }}">
                <header class="tarjeta__cabecera">
                    <div>
                        <h2 id="g-{{ $clave }}">{{ $tablaGrafica[$clave][0] }}</h2>
                        <p>
                            @switch($clave)
                                @case('restaurantes') Últimos 12 meses, por fecha de alta (incluye eliminados) @break
                                @case('usuarios') Últimos 12 meses, por fecha de ingreso de cada cuenta @break
                                @case('ingresos') Contrataciones pagadas, por fecha de pago @break
                                @case('actividad') Últimos 30 días: accesos y cambios hechos desde la consola @break
                                @case('situacion') Situación actual de cada restaurante @break
                            @endswitch
                        </p>
                    </div>
                </header>
                <div class="tarjeta__cuerpo">
                    @if ($vacia)
                        <p class="vacio"><i class="ti ti-chart-bar-off" aria-hidden="true"></i>{{ $clave === 'ingresos' ? 'Todavía no hay contrataciones pagadas en estos 12 meses.' : 'Sin datos en este periodo.' }}</p>
                    @else
                        <div class="grafica__lienzo"><canvas data-grafica="{{ $clave }}" role="img" aria-label="{{ $tablaGrafica[$clave][0] }}"></canvas></div>
                        <details class="grafica__datos">
                            <summary>Ver los datos</summary>
                            <div class="tabla-envoltura">
                                <table class="tabla tabla--compacta">
                                    <thead><tr><th scope="col">{{ $clave === 'situacion' ? 'Situación' : ($clave === 'actividad' ? 'Día' : 'Mes') }}</th><th scope="col" class="numero">{{ $tablaGrafica[$clave][1] }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($graficas[$clave]['etiquetas'] as $n => $etiqueta)
                                            <tr><td>{{ $etiqueta }}</td><td class="numero cifra">{{ $clave === 'ingresos' ? $dinero($graficas[$clave]['valores'][$n]) : $graficas[$clave]['valores'][$n] }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif
                </div>
            </section>
        @endforeach
    </div>

    <section class="tarjeta" aria-labelledby="bitacora-titulo">
        <header class="tarjeta__cabecera">
            <h2 id="bitacora-titulo">Actividad reciente en la consola</h2>
            <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.auditoria') }}">Toda la auditoría <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
        </header>
        @include('plataforma.partes.eventos', ['eventos' => $bitacora, 'vacio' => 'Aquí aparecerán los accesos y los cambios hechos desde la consola.'])
    </section>
@endsection

@push('scripts')
    <script type="application/json" id="datos-graficas">@json($graficas)</script>
    <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
    <script src="{{ asset('js/plataforma/panel.js') }}?v={{ @filemtime(public_path('js/plataforma/panel.js')) }}"></script>
@endpush
