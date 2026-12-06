@extends('contratar.marco')

@php
    $estado = $contratacion->estado;
    $nombrePlan = $plan['nombre'] ?? ucfirst($contratacion->plan);
    $paypal = $contratacion->pasarela === 'PAYPAL';
    $wa = $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode(__('Hola, tengo una consulta sobre mi orden :orden.', ['orden' => $contratacion->numero_orden])) : null;
@endphp

@section('titulo', $estado === 'PAGADA' ? __('Pago recibido') : ($estado === 'RECHAZADA' ? __('Pago no aprobado') : __('Pago en revisión')))

@section('contenido')
    <div class="contenedor contenedor--estrecho">
        <section class="resultado-pago resultado-pago--{{ strtolower($estado) }}" aria-labelledby="resultado-titulo">
            <span class="resultado-pago__icono" aria-hidden="true">
                @include('inicio.icono', ['n' => $estado === 'PAGADA' ? 'check' : ($estado === 'RECHAZADA' ? 'cerrar' : 'reloj')])
            </span>

            @if ($estado === 'PAGADA' && ($contratacion->tipo ?? null) === 'RENOVACION')
                <h1 id="resultado-titulo">{{ __('Pago recibido. ¡Plan renovado!') }}</h1>
                <p class="resultado-pago__bajada">
                    @if (! empty($empresaCliente?->vence_en))
                        {!! __(':empresa queda con el plan :plan vigente hasta el :fecha.', ['empresa' => e($empresaCliente->nombre), 'plan' => e($nombrePlan), 'fecha' => '<strong>' . e($empresaCliente->vence_en->format(__('d/m/Y'))) . '</strong>']) !!}
                    @else
                        {{ __('Estamos aplicando la renovación a su empresa; en unos minutos se verá en «Mi plan».') }}
                    @endif
                </p>
            @elseif ($estado === 'PAGADA' && ! empty($empresaCliente))
                <h1 id="resultado-titulo">{{ __('Pago recibido. ¡Bienvenido a :marca!', ['marca' => $marca]) }}</h1>
                <p class="resultado-pago__bajada">
                    @if (! empty($enlaceAcceso))
                        {!! __('Su sistema ya está listo. Cree la contraseña de su cuenta de administrador (:correo) y empiece a configurarlo.', ['correo' => '<strong>' . e($contratacion->correo) . '</strong>']) !!}
                    @else
                        {!! __('Estamos preparando su sistema. En unos minutos le llegará a :correo el enlace para crear su contraseña; si no, escríbanos.', ['correo' => '<strong>' . e($contratacion->correo) . '</strong>']) !!}
                    @endif
                </p>
            @elseif ($estado === 'PAGADA')
                <h1 id="resultado-titulo">{{ __('Pago recibido. ¡Bienvenido a :marca!', ['marca' => $marca]) }}</h1>
                <p class="resultado-pago__bajada">
                    {!! __('Le escribiremos a :correo en el próximo día hábil para crear su instalación, cargar su menú y entregarle las cuentas de su equipo.', ['correo' => '<strong>' . e($contratacion->correo) . '</strong>']) !!}
                </p>
            @elseif ($estado === 'RECHAZADA')
                <h1 id="resultado-titulo">{{ __('El pago no se aprobó') }}</h1>
                <p class="resultado-pago__bajada">
                    {{ $paypal ? __('No se hizo ningún cobro. Puede intentarlo de nuevo con PayPal o pagar en colones con tarjeta.') : __('No se hizo ningún cobro. Puede intentarlo con otra tarjeta o pedirle a su banco que autorice el pago en línea.') }}
                    @if ($contratacion->respuesta_pasarela)
                        <br><span class="resultado-pago__motivo">{{ $paypal ? __('Respuesta de PayPal: :respuesta', ['respuesta' => $contratacion->respuesta_pasarela]) : __('Respuesta del banco: :respuesta', ['respuesta' => $contratacion->respuesta_pasarela]) }}</span>
                    @endif
                </p>
            @else
                <h1 id="resultado-titulo">{{ __('Estamos confirmando su pago') }}</h1>
                <p class="resultado-pago__bajada">
                    {{ $paypal ? __('PayPal todavía no nos confirma el resultado. No pague de nuevo: revise en un momento.') : __('ONVO todavía no nos confirma el resultado. No pague de nuevo: revise en un momento.') }}
                </p>
            @endif

            <dl class="desglose desglose--recibo">
                <div class="desglose__fila"><dt>{{ __('Orden') }}</dt><dd class="cifra">{{ $contratacion->numero_orden }}</dd></div>
                <div class="desglose__fila"><dt>{{ __('Plan') }}</dt><dd>{{ $nombrePlan }} · {{ $contratacion->periodo === 'anual' ? __('anual') : __('mensual') }}</dd></div>
                @if ($contratacion->usuarios_extra > 0)
                    <div class="desglose__fila"><dt>{{ __('Usuarios extra') }}</dt><dd class="cifra">{{ $contratacion->usuarios_extra }}</dd></div>
                @endif
                <div class="desglose__fila"><dt>{{ __('Restaurante') }}</dt><dd>{{ $contratacion->nombre_restaurante }}</dd></div>
                @if ($paypal)
                    <div class="desglose__fila"><dt>{{ __('Pago') }}</dt><dd>PayPal</dd></div>
                @elseif ($contratacion->ultimos_digitos)
                    <div class="desglose__fila"><dt>{{ __('Tarjeta') }}</dt><dd class="cifra">•••• {{ $contratacion->ultimos_digitos }}</dd></div>
                @endif
                @if ($estado === 'PAGADA' && $contratacion->autorizacion)
                    <div class="desglose__fila"><dt>{{ __('Autorización') }}</dt><dd class="cifra">{{ $contratacion->autorizacion }}</dd></div>
                @endif
                <div class="desglose__fila desglose__fila--total">
                    <dt>{{ $estado === 'PAGADA' ? __('Total pagado') : __('Total') }}</dt>
                    <dd><span class="cifra">{{ \App\Support\Formato::monto($contratacion->total, $contratacion->moneda) }}</span> <small>{{ __(':moneda con IVA', ['moneda' => $contratacion->moneda]) }}</small></dd>
                </div>
            </dl>

            <div class="resultado-pago__acciones">
                @if ($estado === 'RECHAZADA')
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.formulario', ['plan' => $contratacion->plan, 'periodo' => $contratacion->periodo, 'extra' => $contratacion->usuarios_extra]) }}">{{ __('Intentar de nuevo') }}</a>
                @elseif ($estado === 'PENDIENTE')
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.retorno', ['order' => $contratacion->numero_orden]) }}">{{ __('Volver a revisar') }}</a>
                @elseif (! empty($enlaceAcceso))
                    <a class="boton boton--accion boton--grande" href="{{ $enlaceAcceso }}">{{ __('Crear mi contraseña') }}</a>
                @elseif (($contratacion->tipo ?? null) === 'RENOVACION' && auth()->check())
                    <a class="boton boton--accion boton--grande" href="{{ route('mi-cuenta.plan') }}">{{ __('Volver a mi plan') }}</a>
                @else
                    <a class="boton boton--accion boton--grande" href="{{ route('mi-plan') }}">{{ __('Ver mi plan') }}</a>
                @endif
                @if ($wa)
                    <a class="boton boton--borde boton--grande" href="{{ $wa }}" target="_blank" rel="noopener">{{ __('Escribir por WhatsApp') }}<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span></a>
                @elseif ($correoVentas)
                    <a class="boton boton--borde boton--grande" href="mailto:{{ $correoVentas }}?subject={{ rawurlencode(__('Orden :orden', ['orden' => $contratacion->numero_orden])) }}">{{ __('Escribir a ventas') }}</a>
                @endif
            </div>
        </section>
    </div>
@endsection
