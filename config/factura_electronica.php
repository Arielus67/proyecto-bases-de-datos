<?php

/*
| Factura electrónica de Hacienda (Costa Rica), comprobantes v4.4.
|
| Las credenciales de cada restaurante (usuario y clave del ATV, llave .p12 y su PIN) NO van
| aquí: se cargan en Administración → Facturación electrónica y se guardan cifradas en la
| tabla FE_CONFIGURACION. Aquí solo va lo que es igual para todas las instalaciones.
*/

return [

    // Identificación del proveedor del sistema (Arqenta System) que exige la v4.4 en
    // <ProveedorSistemas>: cédula del proveedor, sin guiones. Si queda vacía se usa la
    // identificación del propio emisor (restaurante que factura con un sistema propio).
    'proveedor_sistemas' => env('FE_PROVEEDOR_SISTEMAS', ''),

    'ambientes' => [
        'sandbox' => [
            'idp' => env('FE_SANDBOX_IDP', 'https://idp.comprobanteselectronicos.go.cr/auth/realms/rut-stag/protocol/openid-connect/token'),
            'client_id' => 'api-stag',
            'recepcion' => env('FE_SANDBOX_RECEPCION', 'https://api-sandbox.comprobanteselectronicos.go.cr/recepcion/v1/recepcion/'),
        ],
        'produccion' => [
            'idp' => env('FE_PRODUCCION_IDP', 'https://idp.comprobanteselectronicos.go.cr/auth/realms/rut/protocol/openid-connect/token'),
            'client_id' => 'api-prod',
            'recepcion' => env('FE_PRODUCCION_RECEPCION', 'https://api.comprobanteselectronicos.go.cr/recepcion/v1/recepcion/'),
        ],
    ],

    'http' => [
        'timeout' => (int) env('FE_HTTP_TIMEOUT', 20),
        'connect_timeout' => (int) env('FE_HTTP_CONNECT_TIMEOUT', 8),
    ],

    // Política de firma XAdES-EPES de Hacienda (resolución de disposiciones técnicas)
    'politica_firma' => [
        'url' => 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/Resoluci%C3%B3n_General_sobre_disposiciones_t%C3%A9cnicas_comprobantes_electr%C3%B3nicos_para_efectos_tributarios.pdf',
        'digest_sha256' => 'DWxin1xWOeI8OuWQXazh4VjLWAaCLAA954em7DMh0h8=',
    ],

    // Reintentos del envío a Hacienda (comando fe:procesar, programado cada minuto)
    'reintentos' => [
        'maximo' => 12,
        // Minutos de espera según el número de intento: 1, 2, 4, 8 … hasta el tope
        'espera_maxima_minutos' => 60,
    ],

    // Buscador público del catálogo CABYS de Hacienda (sin credenciales)
    'cabys_url' => env('FE_CABYS_URL', 'https://api.hacienda.go.cr/fe/cabys'),

    // Unidad de medida de las líneas (catálogo de Hacienda). «Unid» = unidad.
    'unidad_medida' => 'Unid',

];
