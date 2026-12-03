<?php

/*
| CORS cerrado: el sistema solo se usa desde su propio dominio (las rutas api/* son internas y
| van con la sesión del navegador). Sin rutas en «paths», Laravel no envía cabeceras
| Access-Control-* y el navegador bloquea cualquier lectura desde otro sitio.
| Si algún día otra aplicación necesita consumir una API, agregue aquí solo esa ruta y su origen.
*/
return [
    'paths' => [],
    'allowed_methods' => ['GET', 'POST'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'X-Requested-With', 'X-CSRF-TOKEN'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
