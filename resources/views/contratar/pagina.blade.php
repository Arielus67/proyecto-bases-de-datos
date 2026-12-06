@extends('contratar.marco')

@section('titulo', __('Contratar'))

@section('contenido')
    <div class="contenedor contenedor--tramite">
        <header class="tramite__cabecera">
            @if (! empty($renovacion))
                <h1 id="pago-pagina-titulo">{{ __('Renovar o cambiar el plan') }}</h1>
                <p>{{ __('Elija el plan, la forma de pago y los usuarios extra. La vigencia nueva empieza cuando termina la actual (o hoy, si ya venció).') }}</p>
            @else
                <h1 id="pago-pagina-titulo">{{ __('Contratar :marca', ['marca' => $marca]) }}</h1>
                <p>{{ $pagoDisponible
                    ? (($pasarela ?? null) === 'PAYPAL'
                        ? __('Revise su plan, escriba los datos del restaurante y pague con PayPal (con su cuenta o con tarjeta).')
                        : __('Revise su plan, escriba los datos del restaurante y pague con tarjeta en el formulario seguro de ONVO.'))
                    : __('Revise su plan y envíelo a nuestro equipo por WhatsApp o correo: le ayudamos a activarlo.') }}</p>
            @endif
        </header>
        <div class="tramite__tarjeta">
            @include('contratar.ventana', ['titulo' => 'pago-pagina-titulo', 'nivelSubtitulo' => 2])
        </div>
    </div>
@endsection
