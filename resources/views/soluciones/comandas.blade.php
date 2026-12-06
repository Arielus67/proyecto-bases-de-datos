@php
    $mensajeWhatsapp = __('Hola, quiero saber más del sistema de comandas de :marca.', ['marca' => \App\Support\Comercial::marca()]);
    $preguntas = [
        ['¿Qué necesito para la pantalla de la cocina?', 'Cualquier equipo con navegador: una tablet, un televisor con computadora o una laptop. La pantalla se actualiza sola cada pocos segundos, sin que nadie toque nada.'],
        ['¿Los meseros tienen que comprar algo?', 'No. Toman los pedidos en su propio celular o en una tablet del restaurante, con su usuario. No hay que instalar aplicaciones de tienda.'],
        ['¿Se pueden agregar platos a una mesa que ya pidió?', 'Sí. Cada envío nuevo llega a la cocina como otra ronda del mismo pedido, y la cocina ve qué ronda está preparando.'],
        ['¿Cómo se entera el mesero de que el pedido está listo?', 'Cuando la cocina lo marca como listo, la pantalla del mesero muestra el aviso con el número de pedido y la mesa, para que lo entregue.'],
        ['¿Qué pasa si un plato no tiene ingredientes suficientes?', 'Si el plato tiene receta y el inventario no alcanza, el sistema no deja enviarlo y dice qué insumo falta. Así la cocina no recibe algo que no puede preparar (planes Profesional y Premium, con inventario).'],
        ['¿Pueden dos cocineros tomar el mismo pedido?', 'No por error: cuando uno lo pasa a «en preparación» o a «listo», el otro ve el cambio y el sistema no lo avanza dos veces.'],
    ];
@endphp
@extends('comercial.solucion')

@section('introduccion')
    <p>{{ __('El mesero anota el pedido en el celular y la cocina lo ve en su pantalla al momento, con las notas de cada plato («sin cebolla», «término medio») y los minutos que lleva esperando. Se acaban los papelitos perdidos y las comandas que nadie entiende.') }}</p>
@endsection

@section('cuerpo')
    <section class="seccion seccion--niebla" aria-labelledby="problema-titulo">
        <div class="contenedor bloque">
            <header class="seccion__cabecera">
                <h2 id="problema-titulo">{{ __('Lo que se pierde con la comanda de papel') }}</h2>
                <p>{{ __('La comanda escrita a mano depende de la letra del mesero, del clavo donde se cuelga y de que nadie la bote. En la hora pico, cualquiera de esas cosas falla.') }}</p>
            </header>
            <ul class="lista-check">
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Pedidos que llegan tarde porque el mesero tuvo que caminar hasta la cocina.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Notas de alergias o gustos que no se leen o se olvidan.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Mesas que esperan sin que la cocina sepa desde hace cuánto.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Platos listos que se enfrían porque nadie avisó al mesero.') }}</li>
            </ul>
        </div>
    </section>

    <section class="seccion" aria-labelledby="beneficios-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="beneficios-titulo">{{ __('Qué cambia con las comandas digitales') }}</h2>
                <p>{{ __('Salón y cocina trabajan sobre el mismo pedido. Lo que uno cambia, el otro lo ve.') }}</p>
            </header>
            @include('comercial.partials.tarjetas', ['tarjetas' => [
                ['celular', 'Pedido desde el celular', 'El mesero elige la mesa, agrega los platos con su cantidad y sus notas, y lo envía. No hay que repetirlo en la cocina.'],
                ['cocina', 'Cola de cocina ordenada', 'Cada comanda muestra la mesa, la hora en que llegó y su estado: nuevo, en preparación o listo.'],
                ['reloj', 'Tiempos a la vista', 'Los minutos de espera cambian de color a los 10 y a los 20 minutos, para atender primero lo que más se ha atrasado.'],
                ['bandeja', 'Rondas en la misma mesa', 'Si la mesa pide el postre después, llega como otra ronda del mismo pedido y no como una cuenta aparte.'],
                ['alerta', 'Aviso al mesero', 'Cuando cocina marca el pedido como listo, el mesero recibe el aviso en su pantalla con la mesa.'],
                ['inventario', 'Conectado al inventario', 'En los planes con inventario, cada plato enviado rebaja los insumos de su receta.'],
            ]])
        </div>
    </section>

    <section class="seccion seccion--niebla" aria-labelledby="funciona-titulo">
        <div class="contenedor acompanamiento">
            <header class="seccion__cabecera">
                <h2 id="funciona-titulo">{{ __('Cómo viaja un pedido') }}</h2>
                <p>{{ __('Del salón a la cocina y de vuelta a la mesa, sin papel.') }}</p>
            </header>
            @include('comercial.partials.pasos', ['pasos' => [
                ['El mesero toma el pedido', 'En la pantalla de mesas ve cuáles están libres u ocupadas, abre la mesa y agrega los platos del menú con sus notas.'],
                ['La cocina lo prepara', 'La comanda aparece en la pantalla de cocina en segundos. Con un toque pasa a «en preparación» y luego a «listo».'],
                ['El mesero lo entrega y la caja cobra', 'El mesero recibe el aviso, entrega el pedido y la caja lo encuentra listo para cobrar.'],
            ]])
        </div>
    </section>

    <section class="seccion" aria-labelledby="pantalla-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="pantalla-titulo">{{ __('El menú en la mano del mesero') }}</h2>
                <p>{{ __('Los platos con su foto, su categoría y su precio. Si el precio cambia en la administración, el mesero lo ve de inmediato.') }}</p>
            </header>
            @include('comercial.partials.captura', [
                'imagen' => 'menu',
                'alt' => 'Pantalla del menú con los platos del restaurante, sus fotos, categorías y precios',
                'leyenda' => 'Menú real del sistema, con un restaurante de prueba.',
            ])
        </div>
    </section>

    <section class="seccion seccion--niebla" aria-labelledby="manual-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="manual-titulo">{{ __('Comanda de papel frente a comanda digital') }}</h2>
            </header>
            @include('comercial.partials.comparativa', ['filas' => [
                ['Llevar el pedido a la cocina', 'El mesero camina y lo cuelga', 'Llega solo a la pantalla de cocina'],
                ['Notas del cliente', 'Dependen de la letra', 'Escritas en cada plato'],
                ['Saber cuánto lleva esperando', 'Nadie lo sabe', 'Minutos visibles y en color'],
                ['Avisar que está listo', 'Gritar o tocar la campana', 'Aviso en la pantalla del mesero'],
                ['Pasar el pedido a la caja', 'Se vuelve a escribir', 'Ya está en la cuenta de la mesa'],
            ]])
        </div>
    </section>
@endsection
