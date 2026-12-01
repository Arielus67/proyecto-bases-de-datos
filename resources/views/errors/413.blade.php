@include('errors.plantilla', [
    'codigo' => 413,
    'tono' => 'aviso',
    'ilustracion' => 'caja',
    'titulo' => 'El archivo es demasiado grande',
    'mensaje' => 'El archivo que intentó subir supera el tamaño permitido por el servidor.',
    'sugerencias' => ['Reduzca el tamaño de la imagen (por ejemplo, a menos de 2 MB) y vuelva a intentarlo.', 'Use fotos en formato JPG o WebP, que pesan menos que PNG.'],
])
