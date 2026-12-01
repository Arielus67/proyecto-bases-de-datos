@extends('contratar.marco')

@php
    $c = $contratacion;
    $nombrePlan = $plan['nombre'] ?? ucfirst($c->plan);
    $anual = $c->periodo === 'anual';
    $vence = ($c->fecha_pago ?? $c->fecha_creacion)->copy()->addMonths($anual ? 12 : 1);
    $vigente = $vence->isFuture();
    $cuentas = ($plan['total_usuarios'] ?? 0) + $c->usuarios_extra;
    $wa = $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode("Hola, soy {$c->nombre_contacto} de {$c->nombre_restaurante} (orden {$c->numero_orden}).") : null;
@endphp

@section('titulo', 'Mi plan')
@section('volver')
    <a class="enlace-volver" href="{{ route('inicio', ['planes' => 1]) }}">Ver planes y precios</a>
@endsection

@section('contenido')
    <div class="contenedor contenedor--estrecho">
        <section class="resultado-pago resultado-pago--pagada" aria-labelledby="mi-plan-titulo">
            <span class="resultado-pago__icono" aria-hidden="true">@include('inicio.icono', ['n' => 'check'])</span>

            <h1 id="mi-plan-titulo">Hola, {{ $c->nombre_contacto }}. {{ $c->nombre_restaurante }} tiene el plan {{ $nombrePlan }}.</h1>
            <p class="resultado-pago__bajada">
                @if ($vigente)
                    {{ $anual ? 'Su pago anual cubre' : 'Su pago mensual cubre' }} hasta el <strong>{{ $vence->translatedFormat('j \d\e F \d\e Y') }}</strong>.
                    Si necesita más cuentas o cambiar de plan, escríbanos y lo ajustamos.
                @else
                    El periodo que pagó terminó el <strong>{{ $vence->translatedFormat('j \d\e F \d\e Y') }}</strong>. Renueve para seguir usando el sistema sin interrupciones.
                @endif
            </p>

            <dl class="desglose desglose--recibo">
                <div class="desglose__fila"><dt>Plan</dt><dd>{{ $nombrePlan }} · {{ $anual ? 'anual' : 'mensual' }}</dd></div>
                @if ($cuentas > 0)
                    <div class="desglose__fila"><dt>Cuentas incluidas</dt><dd class="cifra">{{ $cuentas }}</dd></div>
                @endif
                <div class="desglose__fila"><dt>Pagado por</dt><dd>{{ $c->nombre_contacto }} {{ $c->apellido_contacto }}</dd></div>
                <div class="desglose__fila"><dt>Correo</dt><dd>{{ $c->correo }}</dd></div>
                <div class="desglose__fila"><dt>Fecha de pago</dt><dd class="cifra">{{ ($c->fecha_pago ?? $c->fecha_creacion)->format('d/m/Y') }}</dd></div>
                @if ($c->ultimos_digitos)
                    <div class="desglose__fila"><dt>Tarjeta</dt><dd class="cifra">•••• {{ $c->ultimos_digitos }}</dd></div>
                @endif
                <div class="desglose__fila"><dt>Orden</dt><dd class="cifra">{{ $c->numero_orden }}</dd></div>
                <div class="desglose__fila desglose__fila--total">
                    <dt>Total pagado</dt>
                    <dd><span class="cifra">{{ $simbolo }}{{ number_format((float) $c->total, 2, '.', ',') }}</span> <small>{{ $c->moneda }} con IVA</small></dd>
                </div>
            </dl>

            <div class="resultado-pago__acciones">
                @if ($vigente)
                    <a class="boton boton--accion boton--grande" href="{{ route('login') }}">Ingresar al sistema</a>
                @else
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.formulario', ['plan' => $c->plan, 'periodo' => $c->periodo, 'extra' => $c->usuarios_extra]) }}">Renovar el plan</a>
                @endif
                @if ($wa)
                    <a class="boton boton--borde boton--grande" href="{{ $wa }}" target="_blank" rel="noopener">Escribir por WhatsApp<span class="solo-lectores"> (se abre en otra pestaña)</span></a>
                @elseif ($correoVentas)
                    <a class="boton boton--borde boton--grande" href="mailto:{{ $correoVentas }}?subject={{ rawurlencode('Orden ' . $c->numero_orden) }}">Escribir a soporte</a>
                @endif
            </div>

            <form class="mi-plan__olvidar" method="POST" action="{{ route('mi-plan.olvidar') }}">
                @csrf
                <button type="submit" class="enlace-boton">¿No es {{ $c->nombre_contacto }}? Dejar de reconocer este dispositivo</button>
            </form>
        </section>
    </div>
@endsection
