@include('errors.plantilla', [
    'codigo' => 401,
    'tono' => 'aviso',
    'ilustracion' => 'llave',
    'titulo' => 'Necesita iniciar sesión',
    'mensaje' => 'Esta página es solo para el personal del restaurante. Inicie sesión con su cuenta para continuar.',
    'sugerencias' => ['Si su sesión se cerró por inactividad, vuelva a entrar con su correo y contraseña.'],
    'principal' => 'login',
])
