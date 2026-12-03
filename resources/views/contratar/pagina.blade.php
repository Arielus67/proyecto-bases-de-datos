@extends('contratar.marco')

@section('titulo', 'Contratar')

@section('contenido')
    <div class="contenedor contenedor--tramite">
        <header class="tramite__cabecera">
            @if (! empty($renovacion))
                <h1 id="pago-pagina-titulo">Renovar o cambiar el plan</h1>
                <p>Elija el plan, la forma de pago y los usuarios extra. La vigencia nueva empieza cuando termina la actual (o hoy, si ya venció).</p>
            @else
                <h1 id="pago-pagina-titulo">Contratar {{ $marca }}</h1>
                <p>{{ $pagoDisponible ? 'Revise su plan, escriba los datos del restaurante y pague con tarjeta en el formulario seguro de ONVO.' : 'Revise su plan y envíelo a nuestro equipo por WhatsApp o correo: le ayudamos a activarlo.' }}</p>
            @endif
        </header>
        <div class="tramite__tarjeta">
            @include('contratar.ventana', ['titulo' => 'pago-pagina-titulo', 'nivelSubtitulo' => 2])
        </div>
    </div>
@endsection
