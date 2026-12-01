@php
    // Los mensajes propios (abort(403, '…')) se muestran; los genéricos en inglés de Laravel no
    $genericos = ['', 'This action is unauthorized.', 'Forbidden', 'Invalid signature.', 'Unauthorized.'];
    $propio = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $firma = $propio === 'Invalid signature.';
    // Solo se muestran mensajes escritos para personas: nada técnico (SQL, clases, rutas) ni demasiado largo
    $tecnico = $propio !== '' && (mb_strlen($propio) > 180 || preg_match('/SQLSTATE|Exception|\\\\|::|\/[a-z_]+\/|\.php/i', $propio));
    if ($tecnico) {
        $propio = '';
    }
@endphp
@include('errors.plantilla', [
    'codigo' => 403,
    'tono' => 'aviso',
    'ilustracion' => 'candado',
    'titulo' => $firma ? 'El enlace ya no es válido' : 'No tiene permiso para entrar aquí',
    'mensaje' => $firma
        ? 'El enlace venció o fue modificado. Por seguridad, los enlaces del sistema solo funcionan durante un tiempo limitado.'
        : (in_array($propio, $genericos, true) ? 'Su usuario no tiene el permiso necesario para ver esta página o hacer esta acción.' : $propio),
    'sugerencias' => $firma
        ? ['Solicite un enlace nuevo desde la pantalla de inicio de sesión.']
        : ['Si necesita este acceso, pídale a un administrador que lo agregue a su rol.', 'Si comparte el equipo, revise que esté usando su propia cuenta.'],
])
