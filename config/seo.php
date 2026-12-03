<?php

/*
|--------------------------------------------------------------------------
| SEO de la página comercial (solo con PAGINA_COMERCIAL=true)
|--------------------------------------------------------------------------
|
| url               Dominio principal, sin barra final. Las URL canónicas, el sitemap y las
|                   etiquetas Open Graph se arman siempre con él, aunque la página se abra por
|                   www, por IP o por un túnel: así Google no ve contenido duplicado.
| ga4               ID de medición de Google Analytics 4 (G-XXXXXXXXXX). Vacío = sin analítica.
|                   Solo se carga después de que el visitante la acepta en el aviso de cookies.
| verificacion      Código de la etiqueta meta de Google Search Console (si no se verifica por DNS).
|
*/

return [
    'url' => rtrim((string) (env('SEO_URL_CANONICA') ?: env('APP_URL', 'http://localhost')), '/'),
    'ga4' => env('GOOGLE_ANALYTICS_ID'),
    'verificacion' => env('GOOGLE_SITE_VERIFICATION'),
    // Imagen para compartir en redes (1200×630, la proporción que usan Facebook, WhatsApp y X).
    // Las páginas con imagen propia usan la suya; el ancho y el alto se leen del archivo.
    'imagen' => 'img/sistema/social.jpg',
    'locale' => 'es_CR',
];
