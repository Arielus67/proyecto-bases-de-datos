<?php

/*
|--------------------------------------------------------------------------
| Páginas de soluciones de la página comercial (una por necesidad de búsqueda)
|--------------------------------------------------------------------------
|
| Cada página tiene su vista en resources/views/soluciones/<clave>.blade.php. Aquí van la
| ruta, los textos para buscadores y los enlaces entre páginas. Al agregar una página nueva
| aparece sola en el sitemap, en el pie y en la sección «Soluciones» de la página inicial.
|
| La palabra clave principal de «software para restaurantes en Costa Rica» la trabaja la
| página inicial («/»): no hay una página aparte para no competir consigo misma.
|
| Solo se afirma lo que el sistema hace hoy (revisado en el código el 2026-12-03).
|
*/

return [
    'paginas' => [
        'punto-venta' => [
            'ruta' => 'sistema-punto-de-venta',
            'menu' => 'Punto de venta',
            'icono' => 'caja',
            'resumen' => 'Cobro con efectivo, tarjeta y SINPE Móvil en una misma cuenta, tiquete térmico y cierre de caja por turno.',
            'titulo' => 'Sistema de punto de venta para restaurantes en Costa Rica',
            'descripcion' => 'Punto de venta para restaurantes: cobre con efectivo, tarjeta y SINPE Móvil, imprima el tiquete con IVA y servicio y cierre la caja por turno.',
            'h1' => 'Punto de venta para restaurantes en Costa Rica',
            'imagen' => 'img/sistema/caja.jpg',
            'imagen_alt' => 'Pantalla de caja de Arqenta System con la cuenta de una mesa, el desglose de IVA y servicio y los métodos de pago',
            'relacionadas' => ['comandas', 'inventario', 'facturacion'],
            'articulos' => ['como-elegir-software-para-restaurante'],
        ],
        'comandas' => [
            'ruta' => 'sistema-comandas-restaurantes',
            'menu' => 'Sistema de comandas',
            'icono' => 'cocina',
            'resumen' => 'El mesero toma el pedido en el celular y la cocina lo ve en su pantalla con las notas de cada plato y los minutos que lleva esperando.',
            'titulo' => 'Sistema de comandas para restaurantes: del celular a la cocina',
            'descripcion' => 'Sistema de comandas digitales: el mesero envía el pedido desde el celular y la cocina lo ve en su pantalla al momento, con notas, rondas y tiempos.',
            'h1' => 'Sistema de comandas para restaurantes',
            'imagen' => 'img/sistema/cocina.jpg',
            'imagen_alt' => 'Pantalla de cocina con las comandas de seis mesas, sus platos, una nota del cliente y los minutos de espera de cada pedido',
            'relacionadas' => ['punto-venta', 'inventario', 'sodas'],
            'articulos' => ['como-organizar-pedidos-de-cocina'],
        ],
        'inventario' => [
            'ruta' => 'control-inventario-restaurantes',
            'menu' => 'Control de inventario',
            'icono' => 'inventario',
            'resumen' => 'Recetas que rebajan los insumos con cada plato pedido, alertas de existencias bajas y proveedores de cada insumo.',
            'titulo' => 'Control de inventario para restaurantes con recetas y alertas',
            'descripcion' => 'Control de inventario para restaurantes: cada plato pedido rebaja los insumos de su receta, avisa cuando algo se acaba y anota a quién comprarlo.',
            'h1' => 'Control de inventario para restaurantes',
            'imagen' => 'img/sistema/inventario.jpg',
            'imagen_alt' => 'Pantalla de inventario con los insumos, su existencia actual, la existencia mínima y las alertas de stock bajo',
            'relacionadas' => ['punto-venta', 'comandas', 'sodas'],
            'articulos' => ['como-controlar-inventario-restaurante'],
        ],
        'facturacion' => [
            'ruta' => 'facturacion-electronica-restaurantes',
            'menu' => 'Factura electrónica',
            'icono' => 'tiquete',
            'resumen' => 'Tiquete, factura y nota de crédito electrónicos versión 4.4 generados desde la caja. En certificación con Hacienda.',
            'titulo' => 'Facturación electrónica para restaurantes en Costa Rica (v4.4)',
            'descripcion' => 'Factura y tiquete electrónicos v4.4 desde la caja del restaurante, con IVA, servicio y CABYS. Cómo funciona y en qué estado está la certificación.',
            'h1' => 'Facturación electrónica para restaurantes en Costa Rica',
            'imagen' => 'img/sistema/caja.jpg',
            'imagen_alt' => 'Pantalla de caja de Arqenta System, desde donde se emite el comprobante al cobrar',
            'relacionadas' => ['punto-venta', 'comandas', 'inventario'],
            'articulos' => ['como-elegir-software-para-restaurante'],
        ],
        'sodas' => [
            'ruta' => 'software-para-sodas',
            'menu' => 'Software para sodas',
            'icono' => 'bandeja',
            'resumen' => 'Para la soda que quiere dejar la libreta: casados y menú del día con precio al instante, SINPE Móvil y pocas personas.',
            'titulo' => 'Software para sodas en Costa Rica: pedidos, caja y SINPE',
            'descripcion' => 'Sistema para sodas: tome pedidos en el celular, cambie el menú del día al instante, cobre con SINPE Móvil y vea cuánto vendió. Desde el plan Esencial.',
            'h1' => 'Software para sodas en Costa Rica',
            'imagen' => 'img/sistema/menu.jpg',
            'imagen_alt' => 'Pantalla del menú con los platos de una soda, sus fotos, categorías y precios',
            'relacionadas' => ['comandas', 'punto-venta', 'inventario'],
            'articulos' => ['como-mejorar-administracion-de-una-soda'],
        ],
    ],
];
