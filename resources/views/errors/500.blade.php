@include('errors.plantilla', [
    'codigo' => 500,
    'tono' => 'peligro',
    'ilustracion' => 'olla',
    'titulo' => 'Algo se quemó en la cocina',
    'mensaje' => 'Ocurrió un error inesperado y la acción no se completó. El problema quedó registrado para revisarlo.',
    'sugerencias' => ['Espere unos segundos e intente de nuevo.', 'Si el error se repite, avise al administrador indicando la hora y qué estaba haciendo.'],
    'principal' => 'reintentar',
])
