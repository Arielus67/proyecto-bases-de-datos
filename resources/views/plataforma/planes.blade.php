@extends('plataforma.marco')

@section('titulo', 'Planes')

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Planes</h1>
            <p>Los precios se cambian aquí y rigen de inmediato en la página comercial, al contratar y al renovar; lo ya cobrado no cambia. Lo que incluye cada plan se define en <code>config/planes.php</code>. El plan, los usuarios extra y el vencimiento de cada restaurante se cambian en su ficha.</p>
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
                @php($bolsa = $errors->getBag('precios_' . $plan['clave']))
                @php($propio = old('_plan') === $plan['clave'])
                @php($meses = $plan['mensual'] > 0 ? round($plan['anual'] / $plan['mensual'], 1) : 0)
                <form method="POST" action="{{ route('plataforma.planes.precios', $plan['clave']) }}" class="tarjeta__cuerpo formulario formulario--una plan__precios"
                      data-confirmar="Los precios nuevos se muestran de inmediato en la página comercial y se cobran en las contrataciones y renovaciones que se hagan desde ahora. Lo ya pagado no cambia."
                      data-confirmar-titulo="¿Cambiar los precios de {{ $plan['nombre'] }}?" data-confirmar-boton="Guardar precios">
                    @csrf @method('PUT')
                    <input type="hidden" name="_plan" value="{{ $plan['clave'] }}">
                    <h3 class="plan__subtitulo">Precios <span class="tenue">(colones, sin IVA)</span></h3>
                    @foreach (\App\Support\PreciosPlanes::CAMPOS as $campo => $etiqueta)
                        @php($id = 'p-' . $plan['clave'] . '-' . $campo)
                        <div class="campo">
                            <label for="{{ $id }}">{{ $campo === 'mensual' ? 'Al mes' : ($campo === 'anual' ? 'Al año' : 'Usuario extra, al mes') }}</label>
                            <input id="{{ $id }}" name="{{ $campo }}" type="number" inputmode="numeric" step="1" min="{{ $campo === 'usuario_extra' ? 0 : 100 }}" required
                                   value="{{ $propio ? old($campo) : $plan[$campo] }}" @if ($bolsa->has($campo)) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                            @if ($campo === 'anual')
                                <small>Equivale a <span class="cifra">{{ rtrim(rtrim(number_format($meses, 1, ',', ''), '0'), ',') }}</span> meses del precio mensual.</small>
                            @endif
                            @if ($plan['editado'] && $plan['original'] && (int) $plan['original'][$campo] !== (int) $plan[$campo])
                                <small>De lista: <span class="cifra">{{ \App\Support\Formato::monto($plan['original'][$campo]) }}</span></small>
                            @endif
                            @if ($bolsa->has($campo)) <p class="campo__error" id="{{ $id }}-error">{{ $bolsa->first($campo) }}</p> @endif
                        </div>
                    @endforeach
                    <div class="formulario__acciones">
                        <button type="submit" class="boton boton--accion">Guardar precios</button>
                        @if ($plan['editado'])
                            <button type="submit" form="restablecer-{{ $plan['clave'] }}" class="boton-texto">Volver a los de lista</button>
                        @endif
                    </div>
                </form>
                @if ($plan['editado'])
                    <form id="restablecer-{{ $plan['clave'] }}" method="POST" action="{{ route('plataforma.planes.restablecer', $plan['clave']) }}" hidden
                          data-confirmar="Vuelven los precios de config/planes.php: {{ \App\Support\Formato::monto($plan['original']['mensual']) }} al mes, {{ \App\Support\Formato::monto($plan['original']['anual']) }} al año y {{ \App\Support\Formato::monto($plan['original']['usuario_extra']) }} por usuario extra."
                          data-confirmar-titulo="¿Volver a los precios de lista de {{ $plan['nombre'] }}?" data-confirmar-boton="Volver a los de lista">
                        @csrf @method('DELETE')
                    </form>
                @endif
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
                <h2 id="cambios-titulo">Cambios de planes y precios</h2>
                <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.auditoria', ['accion' => 'empresa_editada']) }}">Todos <i class="ti ti-chevron-right" aria-hidden="true"></i></a>
            </header>
            @include('plataforma.partes.eventos', ['eventos' => $historial, 'vacio' => 'Todavía no se ha cambiado ningún plan ni precio desde la consola.'])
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
