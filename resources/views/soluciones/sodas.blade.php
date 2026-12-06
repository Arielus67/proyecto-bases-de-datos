@php
    $esencial = config('planes.lista.esencial');
    $precioEsencial = \App\Support\Formato::monto($esencial['mensual']);
    $mensajeWhatsapp = __('Hola, tengo una soda y quiero saber si :marca me sirve.', ['marca' => \App\Support\Comercial::marca()]);
    $preguntas = [
        ['¿Qué plan le sirve a una soda?', __('El plan Esencial (:precio al mes más IVA) trae una cuenta de administrador, un mesero, un cajero y una de cocina, con pedidos, caja, pantalla de cocina, menú con fotos y el reporte de ventas del día. Si quiere controlar inventario con recetas, el plan Profesional lo incluye.', ['precio' => $precioEsencial])],
        ['Somos dos personas: ¿alguien tiene que ser solo mesero?', 'No. La cuenta de administrador puede tomar pedidos y cobrar, además de ver los reportes. Así el dueño puede atender y cobrar con la misma cuenta.'],
        ['¿Cómo cambio el casado o el plato del día?', 'Desde el menú: cambie el precio o active y desactive platos. Los meseros ven el cambio de inmediato en su pantalla.'],
        ['¿Puedo cobrar con SINPE Móvil?', 'Sí. Al cobrar elija SINPE Móvil y anote la referencia, para encontrar el pago después. También puede combinarlo con efectivo en la misma cuenta.'],
        ['¿Necesito una computadora en la soda?', 'No es obligatorio. El sistema funciona en el navegador de un celular o una tablet. Para el tiquete, una impresora térmica por Bluetooth o USB.'],
        ['¿Y si se va el internet?', 'Puede seguir cobrando en efectivo: la caja imprime un comprobante provisional y la venta se registra cuando vuelve la conexión.'],
    ];
@endphp
@extends('comercial.solucion')

@section('introduccion')
    <p>{{ __('Una soda se mueve rápido: casados, platos del día, clientes de siempre que pagan por SINPE y pocas manos para todo. :marca le ayuda a dejar la libreta sin complicarse: los pedidos van del celular a la cocina, la caja suma sola y al final del día sabe cuánto vendió.', ['marca' => \App\Support\Comercial::marca()]) }}</p>
@endsection

@section('cuerpo')
    <section class="seccion seccion--niebla" aria-labelledby="problema-titulo">
        <div class="contenedor bloque">
            <header class="seccion__cabecera">
                <h2 id="problema-titulo">{{ __('Lo que complica el día en una soda') }}</h2>
                <p>{{ __('No es falta de clientes: es que todo pasa por la cabeza del dueño o de la persona de la caja.') }}</p>
            </header>
            <ul class="lista-check">
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('La libreta de pedidos que solo entiende quien la escribió.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Pagos por SINPE que hay que revisar uno por uno en el celular.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Precios que cambiaron y la persona nueva todavía cobra el anterior.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('No saber al cerrar cuánto se vendió ni qué plato salió más.') }}</li>
            </ul>
        </div>
    </section>

    <section class="seccion" aria-labelledby="beneficios-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="beneficios-titulo">{{ __('Hecho para el ritmo de una soda') }}</h2>
                <p>{{ __('Lo necesario para dejar la libreta, en el plan más económico.') }}</p>
            </header>
            @include('comercial.partials.tarjetas', ['tarjetas' => [
                ['celular', 'Pedidos en el celular', 'Se anota la mesa y los platos con sus notas, y la cocina lo ve en su pantalla.'],
                ['bandeja', 'Menú del día al instante', 'Cambie precios o active y desactive platos, y todos lo ven de inmediato.'],
                ['tarjeta', 'SINPE Móvil, efectivo y tarjeta', 'Combine métodos en un mismo cobro y anote la referencia del SINPE.'],
                ['tiquete', 'Tiquete con IVA y servicio', 'La caja suma el IVA y el servicio, calcula el vuelto e imprime el tiquete.'],
                ['grafico', 'Ventas del día', 'Al cerrar, vea cuánto vendió hoy desde el panel, en el celular o la computadora.'],
                ['usuarios', 'Pocas cuentas, bien usadas', 'El plan Esencial trae cuatro cuentas, y la del administrador también toma pedidos y cobra.'],
            ]])
        </div>
    </section>

    <section class="seccion seccion--niebla" aria-labelledby="funciona-titulo">
        <div class="contenedor acompanamiento">
            <header class="seccion__cabecera">
                <h2 id="funciona-titulo">{{ __('Cómo se ve un día con el sistema') }}</h2>
                <p>{{ __('Sin cambiar la forma en que ya trabaja.') }}</p>
            </header>
            @include('comercial.partials.pasos', ['pasos' => [
                ['En la mañana, el menú', 'Revise el plato del día y sus precios. Si algo no hay, se desactiva y nadie lo ofrece.'],
                ['Durante el servicio', 'Los pedidos llegan a la cocina en segundos y la caja cobra con efectivo, tarjeta o SINPE Móvil.'],
                ['Al cerrar', 'Revise cuánto vendió y qué salió más, sin sumar tiquetes ni revisar el celular.'],
            ]])
        </div>
    </section>

    <section class="seccion" aria-labelledby="manual-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="manual-titulo">{{ __('La soda con libreta frente a la soda con sistema') }}</h2>
            </header>
            @include('comercial.partials.comparativa', ['filas' => [
                ['Tomar el pedido', 'Libreta y memoria', 'Celular, con notas por plato'],
                ['Cambiar un precio', 'Avisarle a cada persona', 'Se cambia una vez y todos lo ven'],
                ['Cobrar por SINPE', 'Revisar el celular', 'Queda en la factura con su referencia'],
                ['Saber cuánto se vendió', 'Sumar tiquetes al cerrar', 'Se ve en el panel'],
            ]])
            <p class="nota-centro">{{ __('Más ideas en la guía') }} <a href="{{ route('blog.articulo', 'como-mejorar-administracion-de-una-soda') }}">{{ __('cómo mejorar la administración de una soda') }}</a>.</p>
        </div>
    </section>
@endsection
