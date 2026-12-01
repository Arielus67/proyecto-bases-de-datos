@extends('contratar.marco')

@php
    $c = $contratacion;
    $nombrePlan = $plan['nombre'] ?? ucfirst($c->plan);
    $anual = $c->periodo === 'anual';
    $extraUnitario = (float) ($plan['usuario_extra'] ?? 0) * ($anual ? 12 : 1);
    $precioExtras = $c->usuarios_extra * $extraUnitario;
    $dinero = fn ($v) => $simbolo . number_format((float) $v, 2, '.', ',');
    $prueba = str_starts_with($llavePublica, 'onvo_test_');
@endphp

@section('titulo', 'Pagar con tarjeta')

@push('scripts')
    <script src="{{ $sdk }}" defer></script>
    <script src="{{ asset('js/paginas/onvo-pago.js') }}?v={{ @filemtime(public_path('js/paginas/onvo-pago.js')) }}" defer></script>
@endpush

@section('contenido')
    <div class="contenedor contenedor--tramite">
        <header class="tramite__cabecera">
            <h1>Pagar el plan {{ $nombrePlan }}</h1>
            <p>{{ $c->nombre_restaurante }} · orden <span class="cifra">{{ $c->numero_orden }}</span></p>
        </header>

        <div class="tramite__tarjeta pago-onvo">
            <section class="pago-onvo__resumen" aria-labelledby="resumen-titulo">
                <h2 id="resumen-titulo">Su plan</h2>
                <dl class="desglose">
                    <div class="desglose__fila"><dt>Plan {{ $nombrePlan }} · {{ $anual ? 'pago anual' : 'pago mensual' }}</dt><dd class="cifra">{{ $dinero($c->subtotal - $precioExtras) }}</dd></div>
                    @if ($c->usuarios_extra > 0)
                        <div class="desglose__fila"><dt>{{ $c->usuarios_extra }} {{ $c->usuarios_extra === 1 ? 'usuario extra' : 'usuarios extra' }}</dt><dd class="cifra">{{ $dinero($precioExtras) }}</dd></div>
                    @endif
                    <div class="desglose__fila"><dt>IVA ({{ rtrim(rtrim(number_format($iva, 2), '0'), '.') }} %)</dt><dd class="cifra">{{ $dinero($c->iva) }}</dd></div>
                    <div class="desglose__fila desglose__fila--total">
                        <dt>Total</dt>
                        <dd><span class="cifra">{{ $dinero($c->total) }}</span> <small>{{ $c->moneda }}</small></dd>
                    </div>
                </dl>
                <p class="pago-onvo__comprobante">El comprobante llega a <strong>{{ $c->correo }}</strong>.</p>
                <a class="enlace-volver" href="{{ route('contratar.formulario', ['plan' => $c->plan, 'periodo' => $c->periodo, 'extra' => $c->usuarios_extra]) }}">Cambiar el plan o los datos</a>
            </section>

            <section class="pago-onvo__tarjeta" aria-labelledby="tarjeta-titulo">
                <h2 id="tarjeta-titulo">Datos de la tarjeta</h2>

                @if ($prueba)
                    <p class="aviso aviso--prueba">@include('inicio.icono', ['n' => 'alerta']) <span>Modo de prueba de ONVO: no se cobra de verdad. Use la tarjeta <strong class="cifra">4242 4242 4242 4242</strong>, cualquier fecha futura y cualquier CVV.</span></p>
                @endif

                <p class="aviso aviso--error" id="pago-aviso" role="alert" hidden></p>

                <div class="pago-onvo__formulario"
                    id="formulario-onvo"
                    data-llave="{{ $llavePublica }}"
                    data-intento="{{ $c->sesion_pasarela }}"
                    data-retorno="{{ route('contratar.retorno', ['order' => $c->numero_orden]) }}">
                    <p class="pago-onvo__cargando" data-cargando-onvo role="status">Cargando el formulario seguro de pago…</p>
                    <noscript><p class="aviso aviso--error">Para pagar con tarjeta active JavaScript, o escríbanos y le ayudamos a contratar.</p></noscript>
                </div>

                <p class="pago-onvo__seguridad">@include('inicio.icono', ['n' => 'candado']) Los datos de su tarjeta se escriben en el formulario de ONVO y nunca pasan por nuestro sistema.</p>
            </section>
        </div>
    </div>
@endsection
