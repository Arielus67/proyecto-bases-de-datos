@php
    $mensajeWhatsapp = __('Hola, quiero saber cuándo estará lista la factura electrónica de :marca.', ['marca' => \App\Support\Comercial::marca()]);
    $preguntas = [
        ['¿Ya puedo emitir facturas electrónicas válidas con el sistema?', 'Todavía no. El sistema genera, firma y envía los comprobantes, pero estamos terminando la certificación con el ambiente de pruebas de Hacienda. Le avisamos antes de activarla en su restaurante; mientras tanto, la caja emite comprobantes internos.'],
        ['¿Qué comprobantes va a emitir?', 'Tiquete electrónico en cada cobro, factura electrónica cuando el cliente da su cédula y nota de crédito cuando se anula una factura. Todos en la versión 4.4 que exige Hacienda.'],
        ['¿Qué necesito tener para usarla?', 'Estar inscrito en Hacienda como contribuyente, su usuario y contraseña del ATV y su llave criptográfica (archivo .p12 con su PIN). Si no sabe dónde sacarlos, le explicamos.'],
        ['¿Qué es el código CABYS y quién lo pone?', 'Es el código del catálogo de bienes y servicios de Hacienda que debe llevar cada línea del comprobante. Se asigna una vez a cada producto del menú, con un buscador del catálogo dentro del mismo sistema.'],
        ['¿Qué pasa si Hacienda no responde o se va el internet?', 'La caja sigue cobrando. Los comprobantes quedan pendientes y el sistema los envía solo cuando vuelve la conexión, reintentando con espera creciente.'],
        ['¿Tiene costo adicional?', 'No. La factura electrónica forma parte de todos los planes.'],
    ];
@endphp
@extends('comercial.solucion')

@section('introduccion')
    <p>{{ __('Al cobrar, la caja arma el comprobante electrónico versión 4.4 con el IVA, el servicio y el código CABYS de cada plato, lo firma con su llave criptográfica y lo envía a Hacienda. Usted no tiene que pasar las ventas a otro sistema ni volver a digitar nada.') }}</p>
@endsection

@section('aviso')
    <div class="aviso-certificacion" role="note">
        <span class="aviso-certificacion__icono">@include('inicio.icono', ['n' => 'reloj'])</span>
        <p><strong>{{ __('En certificación.') }}</strong> {{ __('La emisión está programada y probada con los esquemas oficiales, y estamos terminando las pruebas con el ambiente de Hacienda. Todavía no la activamos en restaurantes: le avisamos cuando esté lista.') }}</p>
    </div>
@endsection

@section('cuerpo')
    <section class="seccion seccion--niebla" aria-labelledby="problema-titulo">
        <div class="contenedor bloque">
            <header class="seccion__cabecera">
                <h2 id="problema-titulo">{{ __('Por qué conviene que la factura salga de la caja') }}</h2>
                <p>{{ __('Muchos restaurantes cobran en un lado y facturan en otro: un portal aparte, una aplicación del contador o el sitio de Hacienda. Eso significa digitar dos veces y conciliar al final del mes.') }}</p>
            </header>
            <ul class="lista-check">
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Montos del comprobante que no coinciden con lo que se cobró.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Clientes que piden la factura y esperan mientras alguien la hace aparte.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Comprobantes que no se enviaron porque no había internet y nadie se acordó.') }}</li>
                <li>@include('inicio.icono', ['n' => 'check']) {{ __('Productos sin su código CABYS que obligan a corregir después.') }}</li>
            </ul>
        </div>
    </section>

    <section class="seccion" aria-labelledby="beneficios-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="beneficios-titulo">{{ __('Lo que hace el sistema') }}</h2>
                <p>{{ __('Programado sobre los esquemas de la versión 4.4 de Hacienda.') }}</p>
            </header>
            @include('comercial.partials.tarjetas', ['tarjetas' => [
                ['tiquete', 'Tiquete, factura y nota de crédito', 'Tiquete electrónico en cada cobro, factura si el cliente da su cédula y nota de crédito al anular.'],
                ['caja', 'Montos iguales a la caja', 'El IVA, el 10 % de servicio, el descuento y los medios de pago del comprobante salen del mismo cobro.'],
                ['candado', 'Firma con su llave', 'El comprobante se firma con su llave criptográfica (.p12). La llave y la contraseña del ATV se guardan cifradas.'],
                ['reloj', 'Envío y reintentos', 'Se envía a Hacienda y se consulta su respuesta. Si no hay conexión, se reintenta solo y la caja no se detiene.'],
                ['correo', 'Copia al cliente', 'Cuando Hacienda lo acepta y el cliente dio su correo, le llega el comprobante con sus archivos.'],
                ['usuarios', 'Clientes desde la caja', 'Para la factura, el cajero busca al cliente por nombre o cédula, o lo registra sin salir del cobro.'],
            ]])
        </div>
    </section>

    <section class="seccion seccion--niebla" aria-labelledby="funciona-titulo">
        <div class="contenedor acompanamiento">
            <header class="seccion__cabecera">
                <h2 id="funciona-titulo">{{ __('Cómo se va a activar en su restaurante') }}</h2>
                <p>{{ __('Cuando termine la certificación, la configuración se hace una sola vez.') }}</p>
            </header>
            @include('comercial.partials.pasos', ['pasos' => [
                ['Datos del emisor', 'Nombre, cédula, actividad económica y dirección de su negocio, tal como están inscritos en Hacienda.'],
                ['Credenciales del ATV y llave', 'Su usuario y contraseña del ATV y su llave criptográfica con el PIN. El sistema revisa la llave al subirla y le muestra su vencimiento.'],
                ['Códigos CABYS del menú', 'Asigne a cada producto su código con el buscador del catálogo. Desde ese momento, cada cobro genera su comprobante.'],
            ]])
        </div>
    </section>

    <section class="seccion" aria-labelledby="manual-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="manual-titulo">{{ __('Facturar aparte frente a facturar desde la caja') }}</h2>
            </header>
            @include('comercial.partials.comparativa', ['filas' => [
                ['Hacer el comprobante', 'Se digita en otro sistema', 'Sale del mismo cobro'],
                ['Montos e impuestos', 'Se copian a mano', 'Iguales a lo cobrado'],
                ['Sin internet', 'Se queda pendiente de recordar', 'Se envía solo al volver la conexión'],
                ['Estado ante Hacienda', 'Hay que entrar a revisar', 'Cada comprobante muestra si fue aceptado o rechazado'],
                ['Anular una venta', 'Nota de crédito aparte', 'Se genera al anular la factura'],
            ]])
            <p class="nota-centro">{{ __('Esta página describe el sistema; no es asesoría tributaria. Consulte con su contador las obligaciones de su negocio.') }}</p>
        </div>
    </section>
@endsection
