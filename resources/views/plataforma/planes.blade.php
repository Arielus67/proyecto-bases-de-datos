@extends('plataforma.marco')

@section('titulo', 'Planes')

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Planes</h1>
            <p>Los planes se definen en <code>config/planes.php</code>. El plan, los usuarios extra y el vencimiento de cada restaurante se cambian en su ficha; aquí no se registra ningún pago.</p>
        </div>
    </header>

    <div class="planes">
        @foreach ($planes as $plan)
            <section class="tarjeta" aria-labelledby="plan-{{ $plan['clave'] }}">
                <header class="tarjeta__cabecera">
                    <div>
                        <h2 id="plan-{{ $plan['clave'] }}">{{ $plan['nombre'] }}</h2>
                        <p><span class="cifra">{{ \App\Support\Formato::monto($plan['mensual']) }}</span> al mes · <span class="cifra">{{ \App\Support\Formato::monto($plan['anual']) }}</span> al año · usuario extra <span class="cifra">{{ \App\Support\Formato::monto($plan['usuario_extra']) }}</span></p>
                    </div>
                    <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.empresas.index', ['plan' => $plan['clave']]) }}"><span class="cifra">{{ $plan['restaurantes']->count() }}</span>&nbsp;{{ $plan['restaurantes']->count() === 1 ? 'restaurante' : 'restaurantes' }}</a>
                </header>
                <div class="tarjeta__cuerpo">
                    <dl class="datos">
                        @foreach ($grupos as $clave => $grupo)
                            <div><dt>{{ $grupo['plural'] }} incluidos</dt><dd class="cifra">{{ $plan['usuarios'][$clave] ?? 0 }}</dd></div>
                        @endforeach
                    </dl>
                    @if ($plan['restricciones'])
                        <p class="formulario__nota plan__restricciones">No incluye: {{ implode(', ', $plan['restricciones']) }}</p>
                    @else
                        <p class="formulario__nota plan__restricciones">Incluye todos los módulos.</p>
                    @endif
                </div>
            </section>
        @endforeach
    </div>

    <section class="tarjeta" aria-labelledby="vencimientos-titulo">
        <header class="tarjeta__cabecera">
            <div>
                <h2 id="vencimientos-titulo">Vencimientos</h2>
                <p>Vencidos, en gracia y los que vencen en los próximos 30 días.</p>
            </div>
        </header>
        <div class="tabla-envoltura">
            <table class="tabla tabla--compacta tabla--apilable">
                <thead><tr><th scope="col">Restaurante</th><th scope="col">Plan</th><th scope="col">Situación</th><th scope="col" class="numero">Vence</th><th scope="col" class="numero">Días</th></tr></thead>
                <tbody>
                    @forelse ($proximos as $fila)
                        @php($dias = $fila['empresa']->diasParaVencer())
                        <tr>
                            <td data-etiqueta="Restaurante"><a class="tabla__principal" href="{{ route('plataforma.empresas.show', $fila['empresa']) }}">{{ $fila['empresa']->nombre }}</a></td>
                            <td data-etiqueta="Plan">{{ $fila['empresa']->nombrePlan() }} <span class="tenue">{{ $fila['empresa']->periodo }}</span></td>
                            <td data-etiqueta="Situación">@include('plataforma.partes.situacion', ['s' => $fila['situacion']])</td>
                            <td data-etiqueta="Vence" class="numero cifra">{{ $fila['empresa']->vence_en->format('d/m/Y') }}</td>
                            <td data-etiqueta="Días" class="numero cifra">{{ $dias >= 0 ? $dias : 'hace ' . abs($dias) }}</td>
                        </tr>
                    @empty
                        <tr class="fila-vacia"><td colspan="5"><div class="vacio"><i class="ti ti-calendar-check" aria-hidden="true"></i>Ningún plan vence en los próximos 30 días.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="ficha ficha--pareja">
        <section class="tarjeta" aria-labelledby="cambios-titulo">
            <header class="tarjeta__cabecera">
                <h2 id="cambios-titulo">Cambios de plan desde la consola</h2>
                <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.auditoria', ['accion' => 'empresa_editada']) }}">Todos <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
            </header>
            @include('plataforma.partes.eventos', ['eventos' => $historial, 'vacio' => 'Todavía no se ha cambiado ningún plan desde la consola.'])
        </section>
        <section class="tarjeta" aria-labelledby="renovaciones-titulo">
            <header class="tarjeta__cabecera">
                <h2 id="renovaciones-titulo">Renovaciones pagadas por los clientes</h2>
                <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.contrataciones') }}">Contrataciones <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
            </header>
            @if ($renovaciones->isEmpty())
                <p class="vacio">Todavía no hay renovaciones.</p>
            @else
                <ul class="eventos eventos--apiladas">
                    @foreach ($renovaciones as $c)
                        <li>
                            <strong>{{ $c->empresa?->nombre ?? $c->nombre_restaurante }} · {{ ucfirst($c->plan) }} {{ $c->periodo }}</strong>
                            <span class="eventos__meta"><span class="estado estado--{{ strtolower($c->estado) }}">{{ ucfirst(strtolower($c->estado)) }}</span> · <span class="cifra">{{ \App\Support\Formato::monto($c->total, $c->moneda) }}</span> · <span class="cifra">{{ ($c->fecha_pago ?? $c->fecha_creacion)?->format('d/m/Y') }}</span></span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
