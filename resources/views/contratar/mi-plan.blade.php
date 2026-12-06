@extends('contratar.marco')

@php
    $c = $contratacion;
    $nombrePlan = $plan['nombre'] ?? ucfirst($c->plan);
    $anual = $c->periodo === 'anual';
    $vence = ($c->fecha_pago ?? $c->fecha_creacion)->copy()->addMonths($anual ? 12 : 1);
    $vigente = $vence->isFuture();
    $cuentas = ($plan['total_usuarios'] ?? 0) + $c->usuarios_extra;
    $wa = $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode(__('Hola, soy :nombre de :restaurante (orden :orden).', ['nombre' => $c->nombre_contacto, 'restaurante' => $c->nombre_restaurante, 'orden' => $c->numero_orden])) : null;
@endphp

@section('titulo', __('Mi plan'))
@section('volver')
    <a class="enlace-volver" href="{{ route('inicio', ['planes' => 1]) }}">{{ __('Ver planes y precios') }}</a>
@endsection

@section('contenido')
    <div class="contenedor contenedor--estrecho">
        <section class="resultado-pago resultado-pago--pagada" aria-labelledby="mi-plan-titulo">
            <span class="resultado-pago__icono" aria-hidden="true">@include('inicio.icono', ['n' => 'check'])</span>

            <h1 id="mi-plan-titulo">{{ __('Hola, :nombre. :restaurante tiene el plan :plan.', ['nombre' => $c->nombre_contacto, 'restaurante' => $c->nombre_restaurante, 'plan' => $nombrePlan]) }}</h1>
            <p class="resultado-pago__bajada">
                @if ($vigente)
                    {!! $anual
                        ? __('Su pago anual cubre hasta el :fecha.', ['fecha' => '<strong>' . e($vence->translatedFormat(__('j \d\e F \d\e Y'))) . '</strong>'])
                        : __('Su pago mensual cubre hasta el :fecha.', ['fecha' => '<strong>' . e($vence->translatedFormat(__('j \d\e F \d\e Y'))) . '</strong>']) !!}
                    {{ __('Si necesita más cuentas o cambiar de plan, escríbanos y lo ajustamos.') }}
                @else
                    {!! __('El periodo que pagó terminó el :fecha. Renueve para seguir usando el sistema sin interrupciones.', ['fecha' => '<strong>' . e($vence->translatedFormat(__('j \d\e F \d\e Y'))) . '</strong>']) !!}
                @endif
            </p>

            <dl class="desglose desglose--recibo">
                <div class="desglose__fila"><dt>{{ __('Plan') }}</dt><dd>{{ $nombrePlan }} · {{ $anual ? __('anual') : __('mensual') }}</dd></div>
                @if ($cuentas > 0)
                    <div class="desglose__fila"><dt>{{ __('Cuentas incluidas') }}</dt><dd class="cifra">{{ $cuentas }}</dd></div>
                @endif
                <div class="desglose__fila"><dt>{{ __('Pagado por') }}</dt><dd>{{ $c->nombre_contacto }} {{ $c->apellido_contacto }}</dd></div>
                <div class="desglose__fila"><dt>{{ __('Correo') }}</dt><dd>{{ $c->correo }}</dd></div>
                <div class="desglose__fila"><dt>{{ __('Fecha de pago') }}</dt><dd class="cifra">{{ ($c->fecha_pago ?? $c->fecha_creacion)->format(__('d/m/Y')) }}</dd></div>
                @if ($c->pasarela === 'PAYPAL')
                    <div class="desglose__fila"><dt>{{ __('Pago') }}</dt><dd>PayPal</dd></div>
                @elseif ($c->ultimos_digitos)
                    <div class="desglose__fila"><dt>{{ __('Tarjeta') }}</dt><dd class="cifra">•••• {{ $c->ultimos_digitos }}</dd></div>
                @endif
                <div class="desglose__fila"><dt>{{ __('Orden') }}</dt><dd class="cifra">{{ $c->numero_orden }}</dd></div>
                <div class="desglose__fila desglose__fila--total">
                    <dt>{{ __('Total pagado') }}</dt>
                    <dd><span class="cifra">{{ \App\Support\Formato::monto($c->total, $c->moneda) }}</span> <small>{{ __(':moneda con IVA', ['moneda' => $c->moneda]) }}</small></dd>
                </div>
            </dl>

            <div class="resultado-pago__acciones">
                @if ($vigente)
                    <a class="boton boton--accion boton--grande" href="{{ route('login') }}">{{ __('Ingresar al sistema') }}</a>
                @else
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.formulario', ['plan' => $c->plan, 'periodo' => $c->periodo, 'extra' => $c->usuarios_extra]) }}">{{ __('Renovar el plan') }}</a>
                @endif
                @if ($wa)
                    <a class="boton boton--borde boton--grande" href="{{ $wa }}" target="_blank" rel="noopener">{{ __('Escribir por WhatsApp') }}<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span></a>
                @elseif ($correoVentas)
                    <a class="boton boton--borde boton--grande" href="mailto:{{ $correoVentas }}?subject={{ rawurlencode(__('Orden :orden', ['orden' => $c->numero_orden])) }}">{{ __('Escribir a soporte') }}</a>
                @endif
            </div>

            <form class="mi-plan__olvidar" method="POST" action="{{ route('mi-plan.olvidar') }}">
                @csrf
                <button type="submit" class="enlace-boton">{{ __('¿No es :nombre? Dejar de reconocer este dispositivo', ['nombre' => $c->nombre_contacto]) }}</button>
            </form>
        </section>
    </div>
@endsection
