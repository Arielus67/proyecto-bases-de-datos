@include('errors.plantilla', [
    'codigo' => 419,
    'tono' => 'aviso',
    'ilustracion' => 'reloj',
    'titulo' => 'La página venció',
    'mensaje' => 'Por seguridad, los formularios dejan de ser válidos después de un rato sin uso. Sus datos no se guardaron.',
    'sugerencias' => ['Vuelva a la página anterior, recárguela y envíe el formulario otra vez.', 'Si estuvo mucho tiempo sin usar el sistema, inicie sesión de nuevo.'],
    'principal' => 'login',
])
