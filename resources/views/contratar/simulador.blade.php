@extends('contratar.marco')

@section('titulo', __('Pasarela simulada'))

@section('contenido')
    <div class="contenedor contenedor--estrecho">
        <section class="resultado-pago resultado-pago--simulador" aria-labelledby="simulador-titulo">
            @if ($contratacion->pasarela === 'PAYPAL')
                <p class="aviso aviso--prueba">{{ __('Modo de prueba (PAYPAL_SIMULAR). Aquí iría la aprobación del pago en PayPal; no se cobra nada.') }}</p>
            @else
                <p class="aviso aviso--prueba">{{ __('Modo de prueba (ONVO_SIMULAR). Aquí iría el formulario seguro de ONVO; no se pide ni se cobra ninguna tarjeta.') }}</p>
            @endif
            <h1 id="simulador-titulo">{{ __('Simular el resultado del pago') }}</h1>

            <dl class="desglose desglose--recibo">
                <div class="desglose__fila"><dt>{{ __('Orden') }}</dt><dd class="cifra">{{ $contratacion->numero_orden }}</dd></div>
                <div class="desglose__fila"><dt>{{ __('Plan') }}</dt><dd>{{ $plan['nombre'] ?? $contratacion->plan }} · {{ $contratacion->periodo === 'anual' ? __('anual') : ($contratacion->periodo === 'mensual' ? __('mensual') : $contratacion->periodo) }}</dd></div>
                <div class="desglose__fila desglose__fila--total">
                    <dt>{{ __('Total') }}</dt>
                    <dd><span class="cifra">{{ \App\Support\Formato::monto($contratacion->total, $contratacion->moneda) }}</span> <small>{{ $contratacion->moneda }}</small></dd>
                </div>
            </dl>

            <div class="resultado-pago__acciones">
                <a class="boton boton--accion boton--grande" href="{{ route('contratar.retorno', ['order' => $contratacion->numero_orden, 'code' => 1]) }}">{{ __('Aprobar el pago') }}</a>
                <a class="boton boton--borde boton--grande" href="{{ route('contratar.retorno', ['order' => $contratacion->numero_orden, 'code' => 0]) }}">{{ __('Rechazar el pago') }}</a>
            </div>
        </section>
    </div>
@endsection
