@php
    $mensajeWhatsapp = __('Hola, quiero saber más del punto de venta de :marca para mi restaurante.', ['marca' => \App\Support\Comercial::marca()]);
    $preguntas = [
        ['¿Necesito comprar una caja registradora o una computadora especial?', 'No. La caja funciona en el navegador de una computadora, una tablet o un celular. Para el tiquete se usa una impresora térmica conectada por Bluetooth o USB; en iPhone y iPad se imprime con AirPrint.'],
        ['¿Puedo cobrar una cuenta con varios métodos de pago?', 'Sí. En un mismo cobro puede combinar efectivo, tarjeta y SINPE Móvil. El sistema suma lo pagado y calcula el vuelto del efectivo.'],
        ['¿Qué pasa si se va el internet mientras cobro?', 'Puede seguir cobrando en efectivo. La caja imprime un comprobante provisional y la factura se emite sola cuando vuelve la conexión.'],
        ['¿El IVA y el 10 % de servicio se calculan solos?', 'Sí. Las tasas se configuran una vez en la administración y la caja las aplica en cada cobro, junto con el descuento si lo hay.'],
        ['¿Puedo saber cuánto debería haber en la caja al cerrar?', 'Sí, en los planes Profesional y Premium. Cada cajero abre su turno con un monto inicial y lo cierra con el monto contado; el administrador ve los turnos y lo vendido en cada uno.'],
        ['¿Se puede anular una factura?', 'Sí, con el permiso correspondiente y escribiendo el motivo. Queda registrado quién la anuló y cuándo.'],
    ];
@endphp
@extends('comercial.solucion')

@section('introduccion')
    <p>{{ __('La caja de :marca cobra la cuenta que el mesero ya anotó, con el IVA y el 10 % de servicio sumados, y acepta efectivo, tarjeta y SINPE Móvil en el mismo cobro. Sin volver a digitar el pedido y sin sacar cuentas en la calculadora.', ['marca' => \App\Support\Comercial::marca()]) }}</p>
@endsection

@section('cuerpo')
    <section class="seccion seccion--niebla" aria-labelledby="problema-titulo">
        <div class="contenedor bloque">
            <header class="seccion__cabecera">
                <h2 id="problema-titulo">{{ __('El problema de cobrar a mano') }}</h2>
                <p>{{ __('En la mayoría de restaurantes la cuenta se arma dos veces: el mesero la anota en la comanda y la caja la vuelve a sumar. Cada paso a mano es una oportunidad de error.') }}</p>
            </header>
            <ul class="lista-check">
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Platos que se sirvieron pero no se cobraron, o que se cobraron dos veces.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('IVA y servicio calculados distinto según quién esté en la caja.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Pagos por SINPE Móvil que hay que buscar en el celular para saber si entraron.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Un cierre de caja que no cuadra y nadie sabe por qué.') }}</li>
            </ul>
        </div>
    </section>

    <section class="seccion" aria-labelledby="beneficios-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="beneficios-titulo">{{ __('Qué gana con un punto de venta hecho para restaurantes') }}</h2>
                <p>{{ __('Un punto de venta de tienda cobra productos sueltos. El de un restaurante tiene que cobrar mesas, con lo que se pidió en varias rondas.') }}</p>
            </header>
            @include('comercial.partials.tarjetas', ['tarjetas' => [
                ['bandeja', 'La cuenta ya está hecha', 'Lo que el mesero envía a la cocina queda en la cuenta de la mesa. La caja solo la abre y cobra.'],
                ['tarjeta', 'Efectivo, tarjeta y SINPE Móvil', 'Combine métodos en un mismo cobro y deje la referencia del SINPE o del datáfono para encontrarla después.'],
                ['tiquete', 'Tiquete con todo el desglose', 'Subtotal, descuento, IVA, servicio, total y vuelto, impreso en papel térmico o enviado a la impresora del equipo.'],
                ['reloj', 'Turnos de caja', 'Apertura con monto inicial, cierre con monto contado y lo vendido en el turno de cada cajero (planes Profesional y Premium).'],
                ['grafico', 'Ventas claras', 'Reportes por día, por producto, por mesero y por método de pago, que se descargan para abrir en Excel.'],
                ['escudo', 'Cada quien con su usuario', 'Los cajeros solo ven la caja. Anular una factura pide permiso y motivo, y queda registrado.'],
            ]])
        </div>
    </section>

    <section class="seccion seccion--niebla" aria-labelledby="funciona-titulo">
        <div class="contenedor acompanamiento">
            <header class="seccion__cabecera">
                <h2 id="funciona-titulo">{{ __('Cómo funciona el cobro') }}</h2>
                <p>{{ __('Desde que la mesa pide la cuenta hasta que sale el tiquete.') }}</p>
            </header>
            @include('comercial.partials.pasos', ['pasos' => [
                ['Elija el pedido', 'La caja muestra los pedidos que la cocina ya marcó como listos, con su mesa y su subtotal.'],
                ['Registre el pago', 'Agregue uno o varios pagos: efectivo, tarjeta o SINPE Móvil. Si hay descuento, se aplica antes de calcular el IVA y el servicio.'],
                ['Imprima y libere la mesa', 'Sale el tiquete, la mesa queda libre para el siguiente cliente y la venta aparece en los reportes.'],
            ]])
        </div>
    </section>

    <section class="seccion" aria-labelledby="pantalla-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="pantalla-titulo">{{ __('Lo que ve el dueño al final del día') }}</h2>
                <p>{{ __('Cada cobro alimenta los reportes de ventas sin que nadie pase datos a una hoja.') }}</p>
            </header>
            @include('comercial.partials.captura', [
                'imagen' => 'reportes',
                'alt' => 'Pantalla de reportes con las ventas del período, los productos más vendidos y lo cobrado por método de pago',
                'leyenda' => 'Reporte de ventas real del sistema, con un restaurante de prueba.',
            ])
        </div>
    </section>

    <section class="seccion seccion--niebla" aria-labelledby="manual-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="manual-titulo">{{ __('Cobrar a mano frente a cobrar con el sistema') }}</h2>
            </header>
            @include('comercial.partials.comparativa', ['filas' => [
                ['Armar la cuenta', 'Se suma la comanda en la calculadora', 'Ya está armada con lo que se envió a cocina'],
                ['IVA y servicio', 'Depende de quién cobre', 'Se aplican siempre las mismas tasas'],
                ['Pagos combinados', 'Se anotan aparte, si se anotan', 'Quedan en la misma factura, con su referencia'],
                ['Cierre de caja', 'Se cuenta y se compara con la libreta', 'El sistema muestra lo vendido en el turno'],
                ['Ventas del mes', 'Hay que sumar tiquetes', 'Reporte listo, descargable para Excel'],
            ]])
        </div>
    </section>
@endsection
