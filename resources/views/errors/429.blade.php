@php
    $espera = (int) (isset($exception) && method_exists($exception, 'getHeaders') ? ($exception->getHeaders()['Retry-After'] ?? 60) : 60);
@endphp
@include('errors.plantilla', [
    'codigo' => 429,
    'tono' => 'aviso',
    'ilustracion' => 'arena',
    'titulo' => 'Demasiados intentos seguidos',
    'mensaje' => 'Por seguridad, el sistema pausó temporalmente esta acción. Es una protección contra accesos indebidos.',
    'sugerencias' => ['Espere a que termine la cuenta regresiva antes de volver a intentarlo.', 'Si olvidó su contraseña, use «¿Olvidaste tu contraseña?» en lugar de seguir probando.'],
    'principal' => 'reintentar',
    'reintentarEn' => max(1, min($espera, 3600)),
])
