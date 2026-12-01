@include('errors.plantilla', [
    'codigo' => 405,
    'tono' => 'aviso',
    'ilustracion' => 'alerta',
    'titulo' => 'Esa acción no se puede hacer así',
    'mensaje' => 'La página recibió una solicitud que no esperaba, por ejemplo al recargar después de enviar un formulario.',
    'sugerencias' => ['Vuelva a la página anterior y use los botones del sistema en lugar de recargar.'],
])
