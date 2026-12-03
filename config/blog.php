<?php

/*
|--------------------------------------------------------------------------
| Blog de la página comercial
|--------------------------------------------------------------------------
|
| Cada artículo tiene su texto en resources/views/blog/articulos/<slug>.blade.php y sus datos
| aquí. Para publicar uno nuevo: escriba la vista, agréguelo a esta lista (el más reciente
| primero) y aparece solo en /blog, en el sitemap y en los enlaces relacionados.
|
| publicado / actualizado   AAAA-MM-DD. «actualizado» cambia solo con cambios reales de contenido.
| imagen                    Captura real del sistema (public/img/sistema), 1440×900.
| soluciones                Páginas de soluciones a las que enlaza el artículo.
|
*/

return [
    'autor' => 'Equipo de Arqenta System',

    'articulos' => [
        'como-elegir-software-para-restaurante' => [
            'titulo' => 'Cómo elegir un software para administrar un restaurante',
            'titulo_seo' => 'Cómo elegir un software para restaurantes: guía práctica',
            'descripcion' => 'Qué revisar antes de pagar un sistema para su restaurante en Costa Rica: pedidos, caja, inventario, factura electrónica, equipo, costos y soporte.',
            'resumen' => 'Diez preguntas para hacerle a cualquier sistema antes de contratarlo, pensadas para restaurantes, sodas y cafeterías de Costa Rica.',
            'publicado' => '2026-12-03',
            'actualizado' => '2026-12-03',
            'lectura' => 8,
            'imagen' => 'img/sistema/salon.jpg',
            'imagen_alt' => 'Pantalla del salón de un sistema para restaurantes con las mesas y el pedido de una mesa',
            'soluciones' => ['punto-venta', 'comandas', 'facturacion'],
        ],
        'como-controlar-inventario-restaurante' => [
            'titulo' => 'Cómo controlar el inventario de un restaurante',
            'titulo_seo' => 'Cómo controlar el inventario de un restaurante paso a paso',
            'descripcion' => 'Método práctico para controlar el inventario de un restaurante: insumos, recetas estándar, existencias mínimas, conteos y cómo detectar faltantes.',
            'resumen' => 'Un método que puede empezar esta semana, con o sin sistema: qué contar, cada cuánto y cómo usar las recetas para saber cuánto debería quedar.',
            'publicado' => '2026-12-03',
            'actualizado' => '2026-12-03',
            'lectura' => 9,
            'imagen' => 'img/sistema/inventario.jpg',
            'imagen_alt' => 'Pantalla de inventario con insumos, existencia actual, existencia mínima y alertas',
            'soluciones' => ['inventario'],
        ],
        'como-organizar-pedidos-de-cocina' => [
            'titulo' => 'Cómo organizar los pedidos de cocina en un restaurante',
            'titulo_seo' => 'Cómo organizar los pedidos de cocina sin perder comandas',
            'descripcion' => 'Cómo ordenar el paso de los pedidos del salón a la cocina: comandas claras, estaciones, orden de salida, notas de los clientes y tiempos de espera.',
            'resumen' => 'Del papelito en el clavo a una cola ordenada: cómo deben viajar los pedidos del salón a la cocina para que nada se pierda en la hora pico.',
            'publicado' => '2026-12-03',
            'actualizado' => '2026-12-03',
            'lectura' => 7,
            'imagen' => 'img/sistema/cocina.jpg',
            'imagen_alt' => 'Pantalla de cocina con las comandas en cola, ordenadas por llegada, con notas y minutos de espera',
            'soluciones' => ['comandas'],
        ],
        'como-mejorar-administracion-de-una-soda' => [
            'titulo' => 'Cómo mejorar la administración de una soda',
            'titulo_seo' => 'Cómo mejorar la administración de una soda en Costa Rica',
            'descripcion' => 'Consejos prácticos para administrar una soda: precio del casado, menú del día, control de la caja y del SINPE, compras, inventario y personal.',
            'resumen' => 'Lo que más pesa en el día a día de una soda: el costo del casado, la caja al final del día, las compras y el tiempo del dueño.',
            'publicado' => '2026-12-03',
            'actualizado' => '2026-12-03',
            'lectura' => 8,
            'imagen' => 'img/sistema/menu.jpg',
            'imagen_alt' => 'Pantalla del menú con platos típicos, sus fotos y precios',
            'soluciones' => ['sodas', 'punto-venta'],
        ],
    ],
];
