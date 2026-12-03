@php
    $indice = [
        ['casado', 'Sepa cuánto le cuesta el casado'],
        ['menu', 'Un menú del día que no se improvise'],
        ['caja', 'Cuadre la caja y el SINPE todos los días'],
        ['compras', 'Compre con lista y con proveedores fijos'],
        ['personal', 'Que el día no dependa de una sola persona'],
        ['numeros', 'Tres números para revisar cada semana'],
    ];
@endphp
@extends('blog.articulo')

@section('cuerpo')
    <p>Una soda puede estar llena todos los días y aun así dejar poco al final del mes. Casi nunca es por falta de clientes: es por costos que no se conocen, una caja que no cuadra y un dueño que hace de todo. Estos consejos son para la soda de barrio o de carretera que quiere ordenar la administración sin perder lo que la hace buena: comida casera, rápida y a buen precio.</p>

    <h2 id="casado">Sepa cuánto le cuesta el casado</h2>
    <p>El casado es el plato que más se vende y, muchas veces, el que menos se ha costeado. Para saber si deja ganancia:</p>
    <ol>
        <li>Anote los ingredientes de una porción y su cantidad: arroz, frijoles, la proteína, la ensalada, el maduro, el picadillo.</li>
        <li>Multiplique cada cantidad por lo que le cuesta ese ingrediente por kilo o por unidad.</li>
        <li>Sume todo: ese es el <strong>costo de ingredientes</strong> del plato.</li>
        <li>Divídalo entre el precio de venta sin impuestos y multiplíquelo por 100: es el <strong>porcentaje de costo</strong>.</li>
    </ol>
    <p>Haga lo mismo con cada versión: casado con pollo, con bistec, con pescado. Es común descubrir que el que más se vende no es el que más deja. Con ese dato puede decidir con calma si ajusta un precio, cambia una guarnición o promueve otro plato. Si quiere llevarlo más lejos, la guía <a href="{{ route('blog.articulo', 'como-controlar-inventario-restaurante') }}">cómo controlar el inventario</a> explica cómo usar esas mismas recetas para encontrar faltantes.</p>

    <h2 id="menu">Un menú del día que no se improvise</h2>
    <p>El plato del día es una ventaja de la soda, pero improvisarlo cada mañana cuesta: compras de última hora, porciones que cambian y precios que nadie recuerda.</p>
    <ul>
        <li><strong>Rote un ciclo de platos</strong> por semana o por quincena. Así compra con anticipación y la cocina repite recetas que ya domina.</li>
        <li><strong>Defina el precio una vez</strong> y que todos lo tengan igual. El problema clásico: el precio cambió y la persona nueva sigue cobrando el anterior.</li>
        <li><strong>Saque del menú lo que se acabó</strong> en el momento, para que nadie lo ofrezca.</li>
        <li><strong>Aproveche los sobrantes con reglas claras</strong>: qué se puede reutilizar al día siguiente y qué no, por seguridad de los alimentos.</li>
    </ul>

    <h2 id="caja">Cuadre la caja y el SINPE todos los días</h2>
    <p>En muchas sodas, buena parte de los pagos ya llegan por SINPE Móvil, y revisar uno por uno en el celular al final del día es donde más se pierde tiempo y donde aparecen las diferencias.</p>
    <ul>
        <li><strong>Empiece cada día con un monto fijo</strong> de sencillo en la caja y anótelo.</li>
        <li><strong>Registre cada venta con su método de pago</strong>: efectivo, tarjeta o SINPE. Si es SINPE, anote el nombre o la referencia.</li>
        <li><strong>Al cerrar, compare por separado</strong>: el efectivo contado contra las ventas en efectivo, y los SINPE recibidos en el celular contra los registrados.</li>
        <li><strong>Anote las diferencias</strong> aunque sean pequeñas. Una diferencia de un día no dice mucho; la misma diferencia todas las semanas, sí.</li>
    </ul>
    <p>Si cobra con un sistema, el registro del método de pago y la referencia se hacen en el mismo cobro y el cuadre se reduce a contar el efectivo. Así funciona la caja del <a href="{{ route('soluciones.sodas') }}">software para sodas de {{ \App\Support\Comercial::marca() }}</a>.</p>

    <h2 id="compras">Compre con lista y con proveedores fijos</h2>
    <ul>
        <li><strong>Haga la lista antes de salir</strong>, a partir de lo que falta, no de memoria en el súper o en la feria.</li>
        <li><strong>Tenga proveedores de confianza</strong> para lo principal (pollo, carne, verduras, granos) y anote su teléfono, sus días de entrega y sus precios, en un lugar donde cualquiera del equipo los encuentre.</li>
        <li><strong>Guarde las facturas de compra</strong>: además de servirle al contador, le permiten ver cuándo subió un precio.</li>
        <li><strong>Revise el precio de venta cuando suba un costo importante</strong>. Si el pollo sube y el casado con pollo no, la diferencia sale de su ganancia.</li>
    </ul>

    <h2 id="personal">Que el día no dependa de una sola persona</h2>
    <p>En una soda pequeña, si falta la persona que «sabe cómo se hace», el día se complica. Dos cosas ayudan mucho:</p>
    <ul>
        <li><strong>Escriba lo básico</strong>: las recetas con sus porciones, la lista de proveedores, cómo se abre y se cierra la caja. Una hoja pegada en la cocina vale más que muchas explicaciones.</li>
        <li><strong>Que cada persona tenga su responsabilidad</strong> durante el servicio: quién toma pedidos, quién cocina, quién cobra. Cuando todos hacen de todo, nadie responde por nada.</li>
    </ul>

    <h2 id="numeros">Tres números para revisar cada semana</h2>
    <p>No hace falta un informe largo. Con estos tres ya sabe cómo va la soda:</p>
    <ol>
        <li><strong>Ventas de la semana</strong>, comparadas con la semana anterior y con la misma semana del mes pasado.</li>
        <li><strong>Los cinco platos más vendidos</strong> y cuánto le cuesta cada uno.</li>
        <li><strong>Diferencias de caja</strong> acumuladas en la semana.</li>
    </ol>
    <p>Revisarlos todos los lunes le toma pocos minutos y le avisa a tiempo cuando algo cambia. Si los saca de un sistema en lugar de sumar tiquetes, mejor todavía: el tiempo que se ahorra es tiempo para la cocina y los clientes.</p>
@endsection
