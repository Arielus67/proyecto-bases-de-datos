<?php

/*
|--------------------------------------------------------------------------
| Países donde opera el sistema (Centroamérica hispanohablante)
|--------------------------------------------------------------------------
| Al elegir el país en la bienvenida, el restaurante queda con su moneda, sus tasas de impuesto y
| servicio, y sus formas de pago más comunes. La facturación electrónica (Hacienda) y SINPE Móvil
| son solo de Costa Rica.
|
| formato: [separador decimal, separador de miles]. Costa Rica usa coma decimal y espacio de miles;
| el resto de la región, punto decimal y coma de miles.
| billetes: billetes rápidos de la venta de mostrador.
| impuesto: nombre del impuesto al consumo en ese país (aparece en caja, tiquetes y facturas).
*/

return [
    'CR' => [
        'nombre' => 'Costa Rica',
        'moneda' => 'CRC',
        'simbolo' => '₡',
        'nombre_moneda' => 'colones',
        'formato' => [',', ' '],
        'impuesto' => 'IVA',
        'tasa_iva' => 13,
        'tasa_servicio' => 10,
        'metodos_pago' => ['Efectivo', 'Tarjeta', 'SINPE Móvil', 'Transferencia'],
        'billetes' => [1000, 2000, 5000, 10000, 20000],
        'facturacion_electronica' => true,
    ],
    'PA' => [
        'nombre' => 'Panamá',
        'moneda' => 'USD',
        'simbolo' => '$',
        'nombre_moneda' => 'dólares',
        'formato' => ['.', ','],
        'impuesto' => 'ITBMS',
        'tasa_iva' => 7,
        'tasa_servicio' => 10,
        'metodos_pago' => ['Efectivo', 'Tarjeta', 'Yappy', 'Nequi', 'Transferencia ACH'],
        'billetes' => [1, 5, 10, 20, 50],
        'facturacion_electronica' => false,
    ],
    'NI' => [
        'nombre' => 'Nicaragua',
        'moneda' => 'NIO',
        'simbolo' => 'C$',
        'nombre_moneda' => 'córdobas',
        'formato' => ['.', ','],
        'impuesto' => 'IVA',
        'tasa_iva' => 15,
        'tasa_servicio' => 10,
        'metodos_pago' => ['Efectivo', 'Tarjeta', 'Transferencia', 'Tigo Money'],
        'billetes' => [50, 100, 200, 500, 1000],
        'facturacion_electronica' => false,
    ],
    'HN' => [
        'nombre' => 'Honduras',
        'moneda' => 'HNL',
        'simbolo' => 'L',
        'nombre_moneda' => 'lempiras',
        'formato' => ['.', ','],
        'impuesto' => 'ISV',
        'tasa_iva' => 15,
        'tasa_servicio' => 10,
        'metodos_pago' => ['Efectivo', 'Tarjeta', 'Transferencia', 'Tigo Money'],
        'billetes' => [50, 100, 200, 500],
        'facturacion_electronica' => false,
    ],
    'SV' => [
        'nombre' => 'El Salvador',
        'moneda' => 'USD',
        'simbolo' => '$',
        'nombre_moneda' => 'dólares',
        'formato' => ['.', ','],
        'impuesto' => 'IVA',
        'tasa_iva' => 13,
        'tasa_servicio' => 10,
        'metodos_pago' => ['Efectivo', 'Tarjeta', 'Transferencia', 'Tigo Money'],
        'billetes' => [1, 5, 10, 20, 50],
        'facturacion_electronica' => false,
    ],
    'GT' => [
        'nombre' => 'Guatemala',
        'moneda' => 'GTQ',
        'simbolo' => 'Q',
        'nombre_moneda' => 'quetzales',
        'formato' => ['.', ','],
        'impuesto' => 'IVA',
        'tasa_iva' => 12,
        'tasa_servicio' => 10,
        'metodos_pago' => ['Efectivo', 'Tarjeta', 'Transferencia'],
        'billetes' => [10, 20, 50, 100, 200],
        'facturacion_electronica' => false,
    ],
];
