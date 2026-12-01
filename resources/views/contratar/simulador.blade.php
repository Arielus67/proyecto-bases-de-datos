@extends('contratar.marco')

@section('titulo', 'Pasarela simulada')

@section('contenido')
    <div class="contenedor contenedor--estrecho">
        <section class="resultado-pago resultado-pago--simulador" aria-labelledby="simulador-titulo">
            <p class="aviso aviso--prueba">Modo de prueba (TILOPAY_SIMULAR). Aquí iría el formulario seguro de Tilopay; no se pide ni se cobra ninguna tarjeta.</p>
            <h1 id="simulador-titulo">Simular el resultado del pago</h1>

            <dl class="desglose desglose--recibo">
                <div class="desglose__fila"><dt>Orden</dt><dd class="cifra">{{ $contratacion->numero_orden }}</dd></div>
                <div class="desglose__fila"><dt>Plan</dt><dd>{{ $plan['nombre'] ?? $contratacion->plan }} · {{ $contratacion->periodo }}</dd></div>
                <div class="desglose__fila desglose__fila--total">
                    <dt>Total</dt>
                    <dd><span class="cifra">{{ $simbolo }}{{ number_format((float) $contratacion->total, 2, '.', ',') }}</span> <small>{{ $contratacion->moneda }}</small></dd>
                </div>
            </dl>

            <div class="resultado-pago__acciones">
                <a class="boton boton--accion boton--grande" href="{{ route('contratar.retorno', ['order' => $contratacion->numero_orden, 'code' => 1]) }}">Aprobar el pago</a>
                <a class="boton boton--borde boton--grande" href="{{ route('contratar.retorno', ['order' => $contratacion->numero_orden, 'code' => 0]) }}">Rechazar el pago</a>
            </div>
        </section>
    </div>
@endsection
