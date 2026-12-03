@php
    $indice = [
        ['antes', 'Antes de ver sistemas: escriba cómo trabaja hoy'],
        ['preguntas', 'Diez preguntas para cualquier sistema'],
        ['costos', 'Cómo comparar precios sin llevarse sorpresas'],
        ['prueba', 'Cómo aprovechar una demostración'],
        ['senales', 'Señales de alerta'],
    ];
@endphp
@extends('blog.articulo')

@section('cuerpo')
    <p>Elegir un sistema para el restaurante se parece a contratar a alguien que va a estar en todos los turnos: si no encaja con la forma en que trabaja su gente, termina estorbando. Esta guía no le dice qué marca comprar. Le da las preguntas para que cualquier sistema, incluido el nuestro, tenga que demostrarle que le sirve.</p>

    <h2 id="antes">Antes de ver sistemas: escriba cómo trabaja hoy</h2>
    <p>La mayoría de las malas compras empiezan por una demostración bonita y no por el problema. Antes de llamar a nadie, tome media hora y anote:</p>
    <ul>
        <li><strong>Cuántas personas trabajan por turno</strong> y qué hace cada una: quién toma pedidos, quién cocina, quién cobra.</li>
        <li><strong>Cómo llega hoy un pedido a la cocina</strong>: comanda de papel, a gritos, por WhatsApp interno.</li>
        <li><strong>Cómo le pagan sus clientes</strong>: efectivo, tarjeta, SINPE Móvil, y en qué proporción aproximada.</li>
        <li><strong>Qué le quita más tiempo o dinero</strong>: el cierre de caja, los faltantes de inventario, las comandas perdidas, los precios desactualizados.</li>
    </ul>
    <p>Con esa hoja en la mano, cada demostración se convierte en una prueba: «muéstreme cómo resuelve esto».</p>

    <h2 id="preguntas">Diez preguntas para cualquier sistema</h2>

    <h3>1. ¿Está hecho para restaurantes o para tiendas?</h3>
    <p>Un punto de venta de tienda cobra productos sueltos. Un restaurante cobra mesas, con pedidos que llegan en varias rondas, notas para la cocina («sin cebolla») e impuestos como el 10&nbsp;% de servicio. Pida ver una mesa completa: abrirla, agregar platos, enviar a cocina, agregar el postre después y cobrar.</p>

    <h3>2. ¿Cómo llega el pedido a la cocina?</h3>
    <p>Si el mesero sigue escribiendo una comanda en papel después de anotar en el sistema, el sistema solo duplicó el trabajo. Lo ideal es que el pedido aparezca en una pantalla de cocina, con su hora de llegada y sus notas, y que la cocina pueda marcar qué está preparando y qué está listo. Lea más en <a href="{{ route('blog.articulo', 'como-organizar-pedidos-de-cocina') }}">cómo organizar los pedidos de cocina</a>.</p>

    <h3>3. ¿Qué equipo necesito comprar?</h3>
    <p>Pregunte si funciona en el celular o la tablet que ya tiene, o si exige terminales propias. Pregunte también por la impresora de tiquetes: qué modelos sirven y cómo se conectan (Bluetooth, USB o red).</p>

    <h3>4. ¿Qué pasa si se va el internet?</h3>
    <p>En Costa Rica pasa, sobre todo fuera del Valle Central. Pregunte qué se puede seguir haciendo sin conexión y qué pasa con lo que se cobró mientras tanto. La respuesta honesta casi nunca es «todo funciona igual»; lo importante es que la caja no se detenga.</p>

    <h3>5. ¿Cómo maneja los pagos de aquí?</h3>
    <p>Que acepte efectivo, tarjeta y SINPE Móvil en la misma cuenta, que calcule el vuelto y que guarde la referencia del SINPE para encontrarlo después. Pida ver un cobro mixto: parte en efectivo y parte por SINPE.</p>

    <h3>6. ¿Cómo está la factura electrónica?</h3>
    <p>Es obligatoria para la mayoría de negocios, así que pregunte en qué estado está la del sistema: si ya emite comprobantes aceptados por Hacienda, qué versión usa, si sale directamente del cobro o hay que hacerla aparte y qué necesita usted (usuario del ATV, llave criptográfica, códigos CABYS de cada producto). Desconfíe de un «sí» sin detalles y consulte con su contador las obligaciones de su negocio.</p>

    <h3>7. ¿Controla el inventario con recetas?</h3>
    <p>Un inventario que solo se actualiza a mano es un cuaderno digital. El que ayuda de verdad rebaja los insumos según las recetas de lo que se vende y avisa cuando algo llega a su mínimo. Si hoy tiene faltantes que no sabe explicar, esta pregunta pesa más que casi todas las otras. Le puede servir la guía <a href="{{ route('blog.articulo', 'como-controlar-inventario-restaurante') }}">cómo controlar el inventario de un restaurante</a>.</p>

    <h3>8. ¿Cada persona entra con su usuario?</h3>
    <p>Si todos comparten una sola clave, no hay forma de saber quién anuló una factura o cambió un precio. Pida ver cómo se limita lo que ve cada puesto: el mesero no debería ver los reportes ni la caja.</p>

    <h3>9. ¿Qué reportes me da sin trabajo extra?</h3>
    <p>Como mínimo: ventas por día, por producto y por método de pago, y que se puedan descargar para abrir en Excel. Pregunte también si puede verlos desde el celular cuando no está en el local.</p>

    <h3>10. ¿Quién me ayuda a arrancar y quién me contesta después?</h3>
    <p>La primera semana define si el sistema se queda. Pregunte quién carga el menú, quién capacita a su gente y por qué canal le contestan cuando algo falla en pleno servicio: correo, teléfono o WhatsApp, y en qué horario.</p>

    <h2 id="costos">Cómo comparar precios sin llevarse sorpresas</h2>
    <p>Dos precios mensuales no se comparan hasta que sume todo lo que paga en un año:</p>
    <ul>
        <li><strong>Usuarios:</strong> ¿el precio incluye a todo su personal o cobra por cada usuario adicional?</li>
        <li><strong>Módulos:</strong> ¿el inventario, los reportes o la factura electrónica vienen incluidos o se pagan aparte?</li>
        <li><strong>Instalación y capacitación:</strong> ¿tienen costo?</li>
        <li><strong>Equipo:</strong> terminales, impresoras o tabletas que exija el proveedor.</li>
        <li><strong>Permanencia:</strong> ¿puede cancelar cuando quiera o firma por un año? ¿Qué pasa con sus datos si se va?</li>
        <li><strong>Impuestos:</strong> ¿el precio publicado incluye IVA?</li>
    </ul>
    <p>Haga la cuenta con su equipo real. Si tiene tres meseros, un cajero y dos personas en cocina, ese es el número que importa, no el plan más barato de la lista.</p>

    <h2 id="prueba">Cómo aprovechar una demostración</h2>
    <p>Lleve su hoja del primer paso y pida que le muestren sus casos, no los del vendedor:</p>
    <ol>
        <li>Una mesa de cuatro personas que pide en dos rondas y paga una parte en efectivo y otra por SINPE.</li>
        <li>Un plato con una nota para la cocina y lo que ve la cocina cuando llega.</li>
        <li>Cambiar el precio de un plato y ver si el mesero lo ve de inmediato.</li>
        <li>El cierre de caja de un cajero y el reporte del día.</li>
        <li>Anular un plato que ya se envió y ver qué queda registrado.</li>
    </ol>
    <p>Si es posible, haga que la persona que más cobra en su restaurante vea la demostración con usted. Ella va a notar cosas que usted no.</p>

    <h2 id="senales">Señales de alerta</h2>
    <ul>
        <li>No le dejan ver el sistema real, solo videos o capturas.</li>
        <li>El precio cambia mucho según lo que pregunte, o no está publicado.</li>
        <li>No queda claro qué pasa con sus datos si deja de pagar.</li>
        <li>Le prometen funciones «para el próximo mes» como si ya existieran.</li>
        <li>Nadie puede decirle cómo funciona la factura electrónica ni en qué estado está.</li>
    </ul>
    <p>Un buen sistema aguanta preguntas difíciles. Si quiere hacerle estas diez al nuestro, en la página de <a href="{{ route('soluciones.punto-venta') }}">punto de venta para restaurantes</a> está cómo funciona la caja y en la de <a href="{{ route('soluciones.facturacion') }}">facturación electrónica</a>, el estado real de la certificación con Hacienda.</p>
@endsection
