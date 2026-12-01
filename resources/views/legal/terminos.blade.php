@extends('legal.plantilla')

@section('titulo', 'Términos de uso')

@section('contenido')
    <h1>Términos de uso del sistema</h1>
    <p class="legal__fecha">{{ $e->nombre_comercial }}</p>

    <h2>1. Quién puede usarlo</h2>
    <p>El sistema es solo para el personal autorizado de {{ $responsable }}. Cada cuenta es personal: no se comparte la contraseña ni se usa la sesión de otra persona.</p>

    <h2>2. Uso correcto</h2>
    <ul>
        <li>Registrar pedidos, cobros y movimientos de inventario de forma veraz.</li>
        <li>No intentar acceder a funciones o datos fuera de los permisos asignados.</li>
        <li>Cerrar la sesión al terminar el turno en equipos compartidos.</li>
        <li>Tratar los datos de los clientes de acuerdo con la <a href="{{ route('legal.privacidad') }}">política de privacidad</a>.</li>
    </ul>

    <h2>3. Registro de actividad</h2>
    <p>El sistema registra los inicios de sesión y las operaciones realizadas (pedidos, cobros, anulaciones, cambios de configuración) con el usuario y la hora, para fines de control interno y seguridad.</p>

    <h2>4. Comprobantes</h2>
    <p>Los tickets que emite este sistema son comprobantes internos. Los comprobantes electrónicos con validez ante el Ministerio de Hacienda se emiten por el medio que el restaurante tenga autorizado.</p>

    <h2>5. Contacto</h2>
    <p>Dudas sobre estos términos: {{ $e->correo ?: 'administración del restaurante' }}.</p>
@endsection
