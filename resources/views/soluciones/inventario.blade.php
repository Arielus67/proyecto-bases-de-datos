@php
    $mensajeWhatsapp = __('Hola, quiero saber más del control de inventario de :marca.', ['marca' => \App\Support\Comercial::marca()]);
    $preguntas = [
        ['¿En qué planes está el control de inventario?', 'En los planes Profesional y Premium. El plan Esencial cubre pedidos, cocina, caja y reportes del día, sin inventario ni recetas.'],
        ['¿En qué momento se rebajan los insumos?', 'Cuando el mesero envía el pedido a la cocina. Si después se anula un pedido que la cocina todavía no empezó, los insumos de esos platos se devuelven al inventario.'],
        ['¿Qué pasa si no alcanza un ingrediente?', 'El sistema no deja enviar el plato y le dice al mesero qué insumo falta. Así no se promete algo que la cocina no puede preparar.'],
        ['¿Cómo registro lo que compré?', 'Al recibir una compra, actualice la existencia del insumo en el inventario. Cada insumo puede tener anotado su proveedor habitual, con teléfono y correo, para saber a quién pedirle.'],
        ['¿Tengo que crear receta para todos los platos?', 'No. Solo los platos con receta rebajan inventario. Puede empezar por los que más se venden o los que llevan los insumos más caros, y agregar el resto con el tiempo.'],
        ['¿El sistema hace el conteo físico por mí?', 'No. El sistema le dice cuánto debería haber según lo vendido; el conteo en la bodega lo sigue haciendo una persona. La diferencia entre los dos es lo que conviene revisar.'],
    ];
@endphp
@extends('comercial.solucion')

@section('introduccion')
    <p>{{ __('Cada plato tiene su receta: cuánto lleva de arroz, de pollo o de aceite. Cuando el mesero envía el pedido, el sistema rebaja esos insumos del inventario y le avisa cuando algo llega a su existencia mínima, antes de que se acabe en pleno servicio.') }}</p>
@endsection

@section('aviso')
    <p class="heroe__nota">{{ __('Incluido en los planes Profesional y Premium.') }}</p>
@endsection

@section('cuerpo')
    <section class="seccion seccion--niebla" aria-labelledby="problema-titulo">
        <div class="contenedor bloque">
            <header class="seccion__cabecera">
                <h2 id="problema-titulo">{{ __('Por qué el inventario de un restaurante se descuadra') }}</h2>
                <p>{{ __('En un restaurante no se vende el insumo: se vende el plato. Si nadie relaciona una cosa con la otra, el inventario solo se conoce cuando se cuenta, y para entonces ya es tarde.') }}</p>
            </header>
            <ul class="lista-check">
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Insumos que se acaban a media noche de viernes sin aviso.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Compras de más «por si acaso» que terminan vencidas.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Faltantes que nadie sabe si son merma, porciones grandes o pérdidas.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('El número del proveedor guardado en el celular de una sola persona.') }}</li>
            </ul>
        </div>
    </section>

    <section class="seccion" aria-labelledby="beneficios-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="beneficios-titulo">{{ __('Lo que hace el control de inventario') }}</h2>
                <p>{{ __('Insumos, recetas, alertas y proveedores, conectados con lo que se vende.') }}</p>
            </header>
            @include('comercial.partials.tarjetas', ['tarjetas' => [
                ['inventario', 'Insumos con su unidad', 'Kilos, litros o unidades, con la existencia actual, la existencia mínima y el costo unitario de cada uno.'],
                ['bandeja', 'Recetas por plato', 'Indique cuánto de cada insumo lleva un plato. Con eso, cada pedido enviado rebaja lo que corresponde.'],
                ['alerta', 'Alertas de existencias bajas', 'Cuando un insumo llega a su mínimo aparece una alerta; se cierra sola cuando vuelve a tener existencias.'],
                ['escudo', 'Pedidos sin sorpresas', 'Si un insumo no alcanza para un plato, el sistema no deja enviarlo y dice cuál falta.'],
                ['usuarios', 'Proveedores de cada insumo', 'Anote el proveedor habitual con su contacto, teléfono y correo, y vea qué insumos le compra a cada uno.'],
                ['respaldo', 'Anulaciones que devuelven', 'Si se anula un pedido que la cocina no empezó, sus insumos regresan al inventario.'],
            ]])
        </div>
    </section>

    <section class="seccion seccion--niebla" aria-labelledby="funciona-titulo">
        <div class="contenedor acompanamiento">
            <header class="seccion__cabecera">
                <h2 id="funciona-titulo">{{ __('Cómo empezar a controlar el inventario') }}</h2>
                <p>{{ __('No hace falta tenerlo todo el primer día.') }}</p>
            </header>
            @include('comercial.partials.pasos', ['pasos' => [
                ['Cargue sus insumos', 'Nombre, unidad, existencia actual, existencia mínima, costo y, si quiere, el proveedor que se los vende.'],
                ['Arme las recetas de sus platos', 'Empiece por los que más vende. Para cada uno, indique la cantidad de cada insumo que lleva una porción.'],
                ['Atienda las alertas', 'Revise las alertas de existencias bajas para hacer sus pedidos a tiempo y actualice la existencia al recibir la compra.'],
            ]])
        </div>
    </section>

    <section class="seccion" aria-labelledby="manual-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="manual-titulo">{{ __('Inventario en cuaderno frente a inventario con recetas') }}</h2>
            </header>
            @include('comercial.partials.comparativa', ['filas' => [
                ['Saber cuánto queda', 'Hay que ir a contar', 'Se ve en pantalla, según lo vendido'],
                ['Saber qué comprar', 'Se nota cuando ya se acabó', 'Alerta al llegar a la existencia mínima'],
                ['Relacionar ventas e insumos', 'No se hace', 'Cada plato rebaja su receta'],
                ['Encontrar faltantes', 'Solo se ve que «no cuadra»', 'Se compara lo que debería haber con lo contado'],
                ['Contactar al proveedor', 'El número lo tiene alguien', 'Queda anotado en cada insumo'],
            ]])
            <p class="nota-centro">{{ __('¿Quiere un método para empezar aunque todavía no use un sistema? Lea la guía') }} <a href="{{ route('blog.articulo', 'como-controlar-inventario-restaurante') }}">{{ __('cómo controlar el inventario de un restaurante') }}</a>.</p>
        </div>
    </section>
@endsection
