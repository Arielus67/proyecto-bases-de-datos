@php
    $indice = [
        ['por-que', 'Por qué el inventario de un restaurante es distinto'],
        ['insumos', 'Paso 1: haga la lista de insumos que importan'],
        ['recetas', 'Paso 2: escriba la receta estándar de cada plato'],
        ['minimos', 'Paso 3: defina existencias mínimas'],
        ['conteos', 'Paso 4: cuente siempre igual'],
        ['diferencias', 'Paso 5: compare lo que debería haber con lo que hay'],
        ['compras', 'Paso 6: ordene las compras y los proveedores'],
    ];
@endphp
@extends('blog.articulo')

@section('cuerpo')
    <p>El inventario de un restaurante no falla por falta de ganas: falla porque se vende una cosa (el plato) y se compra otra (los ingredientes), y casi nunca hay un puente entre las dos. Este método construye ese puente en seis pasos. Puede empezarlo esta semana con una hoja de cálculo, y si más adelante usa un sistema, el trabajo le sirve igual.</p>

    <h2 id="por-que">Por qué el inventario de un restaurante es distinto</h2>
    <p>En una tienda, si se vendieron diez botellas, faltan diez botellas. En un restaurante, un casado con pollo se lleva arroz, frijoles, pollo, ensalada, plátano y aceite, cada uno en su cantidad. Si no sabe cuánto lleva cada plato, no puede saber cuánto debería quedar en la bodega. Por eso el centro del control no es el conteo, sino la <strong>receta estándar</strong>.</p>

    <h2 id="insumos">Paso 1: haga la lista de insumos que importan</h2>
    <p>No empiece contando la sal. Empiece por los insumos que más dinero representan o que más le duele que se acaben:</p>
    <ul>
        <li>Proteínas: pollo, res, cerdo, pescado.</li>
        <li>Lo que más gasta en volumen: arroz, frijoles, aceite, queso.</li>
        <li>Bebidas y lo que se vende embotellado.</li>
    </ul>
    <p>Para cada uno anote la <strong>unidad</strong> en que lo va a contar (kilos, litros, unidades) y su <strong>costo por unidad</strong>. Use siempre la misma unidad: si el pollo se compra por caja pero se usa por kilo, cuéntelo en kilos.</p>

    <h2 id="recetas">Paso 2: escriba la receta estándar de cada plato</h2>
    <p>Para los platos que más vende, escriba cuánto lleva una porción de cada insumo importante. Por ejemplo, para un casado con pollo podría ser algo así (las cantidades son solo de ejemplo; use las suyas):</p>
    <div class="tabla-simple" tabindex="0" role="region" aria-label="Ejemplo de receta estándar">
        <table>
            <caption class="solo-lectores">Ejemplo de receta estándar de un casado con pollo</caption>
            <thead><tr><th scope="col">Insumo</th><th scope="col">Cantidad por porción</th></tr></thead>
            <tbody>
                <tr><th scope="row">Pollo</th><td>0,20 kg</td></tr>
                <tr><th scope="row">Arroz</th><td>0,12 kg</td></tr>
                <tr><th scope="row">Frijoles</th><td>0,08 kg</td></tr>
                <tr><th scope="row">Aceite</th><td>0,02 L</td></tr>
            </tbody>
        </table>
    </div>
    <p>Para sacar las cantidades, pese lo que de verdad sirve su cocina durante unos días, no lo que «debería» llevar. La receta estándar tiene dos usos: saber cuánto debería gastarse y que todos sirvan la misma porción.</p>

    <h2 id="minimos">Paso 3: defina existencias mínimas</h2>
    <p>La existencia mínima es la cantidad por debajo de la cual tiene que pedir, porque si no, se queda sin el insumo antes de que llegue la próxima compra. Una forma sencilla de calcularla:</p>
    <p><strong>Existencia mínima = lo que gasta en un día normal × los días que tarda el proveedor en entregar + un margen para los días fuertes.</strong></p>
    <p>Si gasta 6 kg de pollo en un día normal, el proveedor entrega en dos días y los viernes se vende el doble, un mínimo razonable podría estar cerca de 18 kg. Ajuste el número después de unas semanas, cuando vea si se quedó corto o le sobra.</p>

    <h2 id="conteos">Paso 4: cuente siempre igual</h2>
    <p>Un conteo sirve si se puede comparar con el anterior. Para eso:</p>
    <ul>
        <li><strong>Misma hora:</strong> por ejemplo, al cerrar o antes de abrir, nunca a mitad del servicio.</li>
        <li><strong>Misma frecuencia:</strong> los insumos caros, cada semana o incluso a diario; el resto, cada quincena o cada mes.</li>
        <li><strong>Mismo orden:</strong> recorra la bodega y la cámara siempre en el mismo orden, con la lista impresa.</li>
        <li><strong>Dos personas si se puede:</strong> una cuenta y la otra anota.</li>
    </ul>

    <h2 id="diferencias">Paso 5: compare lo que debería haber con lo que hay</h2>
    <p>Aquí está el valor de todo lo anterior. Para cada insumo importante:</p>
    <ol>
        <li>Tome la existencia del conteo anterior.</li>
        <li>Súmele lo que compró en el período.</li>
        <li>Réstele lo que se debió gastar: platos vendidos × cantidad de la receta.</li>
        <li>Compare el resultado con lo que contó hoy.</li>
    </ol>
    <p>Si contó menos de lo que debería haber, la diferencia tiene una causa: porciones más grandes que la receta, desperdicio, producto que se dañó, errores al anotar compras o pérdidas. No saque conclusiones con un solo conteo; mire la tendencia de varias semanas y converse con la cocina antes de buscar culpables.</p>
    <p>Hacer esta resta a mano con muchos platos cansa rápido. Es justo lo que hace un sistema con recetas: cada plato pedido rebaja sus insumos, y usted solo compara la existencia en pantalla con el conteo. Así funciona el <a href="{{ route('soluciones.inventario') }}">control de inventario de {{ \App\Support\Comercial::marca() }}</a>.</p>

    <h2 id="compras">Paso 6: ordene las compras y los proveedores</h2>
    <p>Con mínimos definidos, las compras dejan de ser «por si acaso»:</p>
    <ul>
        <li>Haga la lista de compras con lo que está en su mínimo o por debajo, no de memoria.</li>
        <li>Anote cada compra el mismo día en que llega, con su cantidad real (no la que pidió).</li>
        <li>Tenga a la mano el proveedor habitual de cada insumo, con su teléfono, su correo y sus días de entrega. Si esa información vive en el celular de una sola persona, el día que esa persona falte nadie sabe a quién pedir.</li>
        <li>Revise los precios: si el costo de un insumo sube, el costo de sus platos sube también, y quizá le toque revisar el precio de venta.</li>
    </ul>

    <h3>Un plan para el primer mes</h3>
    <ol>
        <li><strong>Semana 1:</strong> lista de los 15 a 20 insumos más importantes, con unidad y costo.</li>
        <li><strong>Semana 2:</strong> recetas estándar de los 10 platos que más vende.</li>
        <li><strong>Semana 3:</strong> existencias mínimas y primer conteo completo.</li>
        <li><strong>Semana 4:</strong> segundo conteo y primera comparación entre lo que debería haber y lo que hay.</li>
    </ol>
    <p>No necesita controlar todo para empezar a ganar. Con los insumos caros bajo control ya va a notar la diferencia en las compras y en las sorpresas del fin de semana.</p>
@endsection
