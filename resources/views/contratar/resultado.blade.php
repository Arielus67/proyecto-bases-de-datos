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

            @if ($estado === 'PAGADA' && ($contratacion->tipo ?? null) === 'RENOVACION')
                <h1 id="resultado-titulo">Pago recibido. ¡Plan renovado!</h1>
                <p class="resultado-pago__bajada">
                    @if (! empty($empresaCliente?->vence_en))
                        {{ $empresaCliente->nombre }} queda con el plan {{ $nombrePlan }} vigente hasta el <strong>{{ $empresaCliente->vence_en->format('d/m/Y') }}</strong>.
                    @else
                        Estamos aplicando la renovación a su empresa; en unos minutos se verá en «Mi plan».
                    @endif
                </p>
            @elseif ($estado === 'PAGADA' && ! empty($empresaCliente))
                <h1 id="resultado-titulo">Pago recibido. ¡Bienvenido a {{ $marca }}!</h1>
                <p class="resultado-pago__bajada">
                    @if (! empty($enlaceAcceso))
                        Su sistema ya está listo. Cree la contraseña de su cuenta de administrador
                        (<strong>{{ $contratacion->correo }}</strong>) y empiece a configurarlo.
                    @else
                        Estamos preparando su sistema. En unos minutos le llegará a <strong>{{ $contratacion->correo }}</strong>
                        el enlace para crear su contraseña; si no, escríbanos.
                    @endif
                </p>
            @elseif ($estado === 'PAGADA')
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
                    ONVO todavía no nos confirma el resultado. No pague de nuevo: revise en un momento.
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
                    <dd><span class="cifra">{{ \App\Support\Formato::monto($contratacion->total, $contratacion->moneda) }}</span> <small>{{ $contratacion->moneda }} con IVA</small></dd>
                </div>
            </dl>

            <div class="resultado-pago__acciones">
                @if ($estado === 'RECHAZADA')
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.formulario', ['plan' => $contratacion->plan, 'periodo' => $contratacion->periodo, 'extra' => $contratacion->usuarios_extra]) }}">Intentar de nuevo</a>
                @elseif ($estado === 'PENDIENTE')
                    <a class="boton boton--accion boton--grande" href="{{ route('contratar.retorno', ['order' => $contratacion->numero_orden]) }}">Volver a revisar</a>
                @elseif (! empty($enlaceAcceso))
                    <a class="boton boton--accion boton--grande" href="{{ $enlaceAcceso }}">Crear mi contraseña</a>
                @elseif (($contratacion->tipo ?? null) === 'RENOVACION' && auth()->check())
                    <a class="boton boton--accion boton--grande" href="{{ route('mi-cuenta.plan') }}">Volver a mi plan</a>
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
