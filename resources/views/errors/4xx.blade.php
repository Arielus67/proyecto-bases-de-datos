{{-- Cualquier otro error 4xx sin página propia --}}
@include('errors.plantilla', [
    'codigo' => isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 400,
    'tono' => 'aviso',
    'ilustracion' => 'alerta',
    'titulo' => 'No se pudo completar la solicitud',
    'mensaje' => 'La solicitud no es válida o ya no está disponible.',
    'sugerencias' => ['Vuelva a la página anterior e inténtelo de nuevo.'],
])
