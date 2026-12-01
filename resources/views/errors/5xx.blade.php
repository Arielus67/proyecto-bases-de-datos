{{-- Cualquier otro error 5xx sin página propia --}}
@include('errors.plantilla', [
    'codigo' => isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500,
    'tono' => 'peligro',
    'ilustracion' => 'olla',
    'titulo' => 'El servidor tuvo un problema',
    'mensaje' => 'La acción no se completó por un problema del servidor. Ya quedó registrado.',
    'sugerencias' => ['Espere unos segundos e intente de nuevo.', 'Si se repite, avise al administrador.'],
    'principal' => 'reintentar',
])
