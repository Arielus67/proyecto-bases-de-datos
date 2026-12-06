@extends('plataforma.marco')

@section('titulo', 'Planes')

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Planes</h1>
            <p>Edite todo lo de cada plan: precios en colones y en dólares, nombre, beneficios (también en inglés), usuarios incluidos, si se muestra y promociones por tiempo limitado. Rige de inmediato en la página comercial, al contratar y al renovar; lo ya cobrado no cambia. El plan de cada restaurante se cambia en su ficha.</p>
        </div>
        <div class="encabezado__acciones">
            <a class="boton boton--accion" href="{{ route('plataforma.planes.crear') }}"><i class="ti ti-plus" aria-hidden="true"></i> Nuevo plan</a>
        </div>
    </header>

    <div class="planes">
        @foreach ($planes as $plan)
            @php($promo = \App\Support\PreciosPlanes::promocionVigente($plan) ? $plan['promocion'] : null)
            @php($lista = $plan['precio_lista'] ?? null)
            <section class="tarjeta" aria-labelledby="plan-{{ $plan['clave'] }}">
                <header class="tarjeta__cabecera">
                    <div>
                        <h2 id="plan-{{ $plan['clave'] }}">{{ $plan['nombre'] }}</h2>
                        <p class="plan__marcas">
                            @unless ($plan['visible'] ?? true) <span class="insignia">Oculto</span> @endunless
                            @if (! empty($plan['destacado'])) <span class="insignia insignia--profesional">Recomendado</span> @endif
                            @if ($promo) <span class="insignia insignia--premium">−{{ $promo['porcentaje'] }} % hasta {{ \Illuminate\Support\Carbon::parse($promo['hasta'])->format('d/m/Y') }}</span> @endif
                            @unless ($plan['de_lista']) <span class="insignia">Creado en la consola</span> @endunless
                        </p>
                    </div>
                    <a class="boton-texto boton-texto--accion" href="{{ route('plataforma.empresas.index', ['plan' => $plan['clave']]) }}"><span class="cifra">{{ $plan['restaurantes']->count() }}</span>&nbsp;{{ $plan['restaurantes']->count() === 1 ? 'restaurante' : 'restaurantes' }}</a>
                </header>
                <div class="tarjeta__cuerpo">
                    <dl class="datos">
                        <div>
                            <dt>Al mes</dt>
                            <dd>
                                @if ($lista) <s class="tenue cifra">{{ \App\Support\Formato::monto($lista['CRC']['mensual'], 'CRC') }}</s> @endif
                                <span class="cifra">{{ \App\Support\Formato::monto($plan['mensual'], 'CRC') }}</span> ·
                                <span class="cifra">{{ \App\Support\Formato::monto($plan['usd']['mensual'] ?? 0, 'USD') }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt>Al año</dt>
                            <dd><span class="cifra">{{ \App\Support\Formato::monto($plan['anual'], 'CRC') }}</span> · <span class="cifra">{{ \App\Support\Formato::monto($plan['usd']['anual'] ?? 0, 'USD') }}</span></dd>
                        </div>
                        <div>
                            <dt>Usuario extra</dt>
                            <dd><span class="cifra">{{ \App\Support\Formato::monto($plan['usuario_extra'], 'CRC') }}</span> · <span class="cifra">{{ \App\Support\Formato::monto($plan['usd']['usuario_extra'] ?? 0, 'USD') }}</span></dd>
                        </div>
                        <div>
                            <dt>Usuarios incluidos</dt>
                            <dd>{{ collect($grupos)->map(fn ($g, $clave) => ($plan['usuarios'][$clave] ?? 0) . ' ' . mb_strtolower($g['plural']))->implode(', ') }}</dd>
                        </div>
                    </dl>
                    @if ($plan['restricciones'])
                        <p class="formulario__nota plan__restricciones">No incluye: {{ implode(', ', $plan['restricciones']) }}</p>
                    @else
                        <p class="formulario__nota plan__restricciones">Incluye todos los módulos.</p>
                    @endif
                </div>
                <div class="tarjeta__pie plan__acciones">
                    <a class="boton boton--borde boton--compacto" href="{{ route('plataforma.planes.editar', $plan['clave']) }}"><i class="ti ti-pencil" aria-hidden="true"></i> Editar plan</a>
                    @if (! $plan['de_lista'])
                        <form method="POST" action="{{ route('plataforma.planes.restablecer', $plan['clave']) }}"
                              data-confirmar="{{ $plan['restaurantes']->isNotEmpty() ? 'Lo usan restaurantes: no se podrá eliminar mientras tanto.' : 'El plan deja de existir. Las contrataciones ya hechas con él se conservan.' }}"
                              data-confirmar-titulo="¿Eliminar el plan {{ $plan['nombre'] }}?" data-confirmar-boton="Eliminar plan">
                            @csrf @method('DELETE')
                            <button type="submit" class="boton-texto boton-texto--peligro">Eliminar</button>
                        </form>
                    @elseif ($plan['editado'])
                        <form method="POST" action="{{ route('plataforma.planes.restablecer', $plan['clave']) }}"
                              data-confirmar="Vuelve todo lo de config/planes.php: precios, textos, usuarios incluidos y visibilidad. La promoción, si hay, se quita."
                              data-confirmar-titulo="¿Volver a los valores de lista de {{ $plan['nombre'] }}?" data-confirmar-boton="Volver a los de lista">
                            @csrf @method('DELETE')
                            <button type="submit" class="boton-texto">Volver a los de lista</button>
                        </form>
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
