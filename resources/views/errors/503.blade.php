@include('errors.plantilla', [
    'codigo' => 503,
    'tono' => 'info',
    'ilustracion' => 'herramientas',
    'titulo' => 'Estamos haciendo mejoras',
    'mensaje' => $mensaje ?? 'El sistema está en mantenimiento por unos minutos. Sus datos están seguros.',
    'sugerencias' => ['Esta página se recargará sola cuando termine la cuenta regresiva.'],
    'principal' => 'reintentar',
    'reintentarEn' => 60,
    'recargarSolo' => true,
])
