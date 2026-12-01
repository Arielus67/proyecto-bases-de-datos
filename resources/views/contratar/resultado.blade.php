@extends('contratar.marco')

@php
    $estado = $contratacion->estado;
    $nombrePlan = $plan['nombre'] ?? ucfirst($contratacion->plan);
    $wa = $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode("Hola, tengo una consulta sobre mi orden {$contratacion->numero_orden}.") : null;
@endphp

@section('titulo', $estado === 'PAGADA' ? 'Pago recibido' : ($estado === 'RECHAZADA' ? 'Pago no aprobado' : 'Pago en revisión'))

@section('contenido')
    <div class="contenedor contenedor--estrecho">
        <section class="resultado-pago resultado-pago--{{ strtolower($estado) }}" aria-labelledby="resultado-titulo">
            <span class="resultado-pago__icono" aria-hidden="true">
                @include('inicio.icono', ['n' => $estado === 'PAGADA' ? 'check' : ($estado === 'RECHAZADA' ? 'cerrar' : 'reloj')])
            </span>

            @if ($estado === 'PAGADA')
                <h1 id="resultado-titulo">Pago recibido. ¡Bienvenido a {{ $marca }}!</h1>
                <p class="resultado-pago__bajada">
                    Le escribiremos a <strong>{{ $contratacion->correo }}</strong> en el próximo día hábil para crear su
                    instalación, cargar su menú y entregarle las cuentas de su equipo.
                </p>
            @elseif ($estado === 'RECHAZADA')
                <h1 id="resultado-titulo">El pago no se aprobó</h1>
                <p class="resultado-pago__bajada">
                    No se hizo ningún cobro. Puede intentarlo con otra tarjeta o pedirle a su banco que autorice el pago en línea.
                    @if ($contratacion->respuesta_pasarela)
                        <br><span class="resultado-pago__motivo">Respuesta del banco: {{ $contratacion->respuesta_pasarela }}</span>
                    @endif
                </p>
            @else
                <h1 id="resultado-titulo">Estamos confirmando su pago</h1>
                <p class="resultado-pago__bajada">
                    Tilopay todavía no nos confirma el resultado. No pague de nuevo: revise en un momento.
                </p>
            @endif

            <dl class="desglose desglose--recibo">
                <div class="desglose__fila"><dt>Orden</dt><dd class="cifra">{{ $contratacion->numero_orden }}</dd></div>
                <div class="desglose__fila"><dt>Plan</dt><dd>{{ $nombrePlan }} · {{ $contratacion->periodo === 'anual' ? 'anual' : 'mensual' }}</dd></div>
                @if ($contratacion->usuarios_extra > 0)
                    <div class="desglose__fila"><dt>Usuarios extra</dt><dd class="cifra">{{ $contratacion->usuarios_extra }}</dd></div>
                @endif
                <div class="desglose__fila"><dt>Restaurante</dt><dd>{{ $contratacion->nombre_restaurante }}</dd></div>
                @if ($contratacion->ultimos_digitos)
                    <div class="desglose__fila"><dt>Tarjeta</dt><dd class="cifra">•••• {{ $contratacion->ultimos_digitos }}</dd></div>
                @endif
                @if ($estado === 'PAGADA' && $contratacion->autorizacion)
                    <div class="desglose__fila"><dt>Autorización</dt><dd class="cifra">{{ $contratacion->autorizacion }}</dd></div>
                @endif
                <div class="desglose__fila desglose__fila--total">
                    <dt>{{ $estado === 'PAGADA' ? 'Total pagado' : 'Total' }}</dt>
                    <dd><span class="cifra">{{ $simbolo }}{{ number_format((float) $contratacion->total, 2, '.', ',') }}</span> <small>{{ $contratacion->moneda }} con IVA</small></dd>
                </div>
            </dl>

            <div class="resultado-pago__acciones">
                @if ($estado === 'RECHAZADA')
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.formulario', ['plan' => $contratacion->plan, 'periodo' => $contratacion->periodo, 'extra' => $contratacion->usuarios_extra]) }}">Intentar de nuevo</a>
                @elseif ($estado === 'PENDIENTE')
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.retorno', ['order' => $contratacion->numero_orden]) }}">Volver a revisar</a>
                @else
                    <a class="boton boton--accion boton--grande" href="{{ route('mi-plan') }}">Ver mi plan</a>
                @endif
                @if ($wa)
                    <a class="boton boton--borde boton--grande" href="{{ $wa }}" target="_blank" rel="noopener">Escribir por WhatsApp<span class="solo-lectores"> (se abre en otra pestaña)</span></a>
                @elseif ($correoVentas)
                    <a class="boton boton--borde boton--grande" href="mailto:{{ $correoVentas }}?subject={{ rawurlencode('Orden ' . $contratacion->numero_orden) }}">Escribir a ventas</a>
                @endif
            </div>
        </section>
    </div>
@endsection
