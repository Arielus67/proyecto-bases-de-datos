@extends('contratar.marco')

@section('titulo', 'Contratar')

@section('contenido')
    <div class="contenedor contenedor--tramite">
        <header class="tramite__cabecera">
            <h1 id="pago-pagina-titulo">Contratar {{ $marca }}</h1>
            <p>Revise su plan, escriba los datos del restaurante y pague con tarjeta en el formulario seguro de Tilopay.</p>
        </header>
        <div class="tramite__tarjeta">
            @include('contratar.ventana', ['titulo' => 'pago-pagina-titulo'])
        </div>
    </div>
@endsection
