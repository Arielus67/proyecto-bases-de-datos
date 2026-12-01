@include('errors.plantilla', [
    'codigo' => 404,
    'tono' => 'info',
    'ilustracion' => 'plato',
    'titulo' => 'Esta página no está en el menú',
    'mensaje' => 'La dirección no existe, cambió o el registro que busca fue eliminado.',
    'sugerencias' => ['Revise que la dirección esté bien escrita.', 'Use el menú del sistema para llegar a la sección que necesita.'],
])
