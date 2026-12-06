@extends('legal.plantilla')

@section('titulo', __('Términos y condiciones de uso'))

@section('contenido')
    @if (\App\Support\Preferencias::ingles())
        <p class="legal__fecha">{{ __('This translation is provided for convenience; the Spanish version prevails.') }}</p>
    @endif
    <h1>{{ __('Términos y condiciones de uso del sistema') }}</h1>
    <p class="legal__fecha">{{ $e->nombre_comercial }}{{ $e->razon_social ? ' · ' . $e->razon_social : '' }} · {{ __('Versión vigente desde el 30 de noviembre de 2026') }}</p>

    <h2>{{ __('1. Objeto y aceptación') }}</h2>
    <p>{{ __('Estos términos regulan el uso del sistema de gestión de pedidos, cocina, caja, inventario y clientes (en adelante, «el sistema») que :responsable (en adelante, «el restaurante») pone a disposición de su personal. Al iniciar sesión, la persona usuaria declara haber leído y aceptado estos términos y la', ['responsable' => $responsable]) }} <a href="{{ route('legal.privacidad') }}">{{ __('política de privacidad') }}</a>. {{ __('Si no está de acuerdo, no debe usar el sistema y debe comunicarlo a la administración.') }}</p>

    <h2>{{ __('2. Personas autorizadas y cuentas') }}</h2>
    <ul>
        <li>{{ __('Solo puede usar el sistema el personal al que el restaurante le haya creado una cuenta, con el rol y los permisos que correspondan a sus funciones.') }}</li>
        <li>{{ __('La cuenta es personal e intransferible. La persona usuaria es responsable de mantener la confidencialidad de su contraseña y de toda operación hecha con su cuenta.') }}</li>
        <li>{{ __('Está prohibido compartir la contraseña, usar la sesión de otra persona o dejar una sesión abierta y desatendida en un equipo compartido.') }}</li>
        <li>{{ __('Si sospecha que su contraseña fue conocida por otra persona, debe cambiarla de inmediato y avisar a la administración.') }}</li>
        <li>{{ __('El restaurante puede suspender o desactivar una cuenta en cualquier momento, en particular al terminar la relación laboral o ante un uso indebido.') }}</li>
    </ul>

    <h2>{{ __('3. Obligaciones de uso') }}</h2>
    <ul>
        <li>{{ __('Registrar pedidos, cobros, anulaciones, descuentos y movimientos de inventario de forma veraz, completa y en el momento en que ocurren.') }}</li>
        <li>{{ __('Aplicar descuentos y anulaciones solo con la autorización y el motivo que exija el restaurante.') }}</li>
        <li>{{ __('Usar el sistema únicamente para las tareas propias del puesto y dentro de los permisos asignados.') }}</li>
        <li>{{ __('Tratar los datos personales de clientes y compañeros con confidencialidad, solo para la finalidad para la que fueron recogidos y conforme a la Ley de Protección de la Persona frente al Tratamiento de sus Datos Personales (Ley N.º 8968).') }}</li>
        <li>{{ __('Cerrar la sesión al terminar el turno.') }}</li>
    </ul>

    <h2>{{ __('4. Conductas prohibidas') }}</h2>
    <ul>
        <li>{{ __('Intentar acceder a funciones, pantallas o datos no autorizados, o eludir los controles de seguridad.') }}</li>
        <li>{{ __('Alterar, borrar o falsear registros de ventas, pagos, inventario o bitácora.') }}</li>
        <li>{{ __('Extraer, copiar o divulgar información del restaurante o de sus clientes fuera de los usos autorizados.') }}</li>
        <li>{{ __('Introducir programas, archivos o imágenes que puedan dañar el sistema, o que infrinjan derechos de terceros.') }}</li>
    </ul>
    <p>{{ __('Estas conductas pueden constituir falta laboral y, según el caso, delito informático conforme al Código Penal de Costa Rica.') }}</p>

    <h2>{{ __('5. Registro de actividad y supervisión') }}</h2>
    <p>{{ __('Por seguridad y control interno, el sistema registra los inicios y cierres de sesión, los intentos fallidos y las operaciones realizadas (pedidos, cobros, anulaciones, cambios de configuración, exportaciones de datos) junto con el usuario, la fecha y la hora. Estos registros pueden usarse para auditorías internas, para resolver diferencias de caja o inventario y como respaldo en procesos laborales o legales. Se conservan durante el plazo indicado en la configuración del restaurante (:dias días) y luego se eliminan, salvo que deban conservarse por una obligación legal o un proceso en curso.', ['dias' => $e->dias_retencion_bitacora ?? 365]) }}</p>

    <h2>{{ __('6. Comprobantes y obligaciones tributarias') }}</h2>
    <p>{{ __('Los tickets que emite el sistema son') }} <strong>{{ __('comprobantes internos') }}</strong> {{ __('y no sustituyen los comprobantes electrónicos exigidos por el Ministerio de Hacienda. El restaurante es responsable de emitir los comprobantes electrónicos por el medio que tenga autorizado y de declarar correctamente sus impuestos. Los porcentajes de impuesto al valor agregado y de servicio los configura el restaurante.') }}</p>

    <h2>{{ __('7. Disponibilidad y respaldos') }}</h2>
    <p>{{ __('El restaurante procurará que el sistema esté disponible durante el horario de operación y mantiene respaldos periódicos de la información. Puede haber interrupciones por mantenimiento, restauración de respaldos, fallas de equipo, de red o de suministro eléctrico. Durante una interrupción, el personal debe seguir el procedimiento manual que indique la administración y registrar luego las operaciones en el sistema.') }}</p>

    <h2>{{ __('8. Propiedad intelectual') }}</h2>
    <p>{{ __('El software') }}{{ config('restaurante.marca.nombre') ? ' (' . config('restaurante.marca.nombre') . ')' : '' }}{{ __(', su diseño y su documentación están protegidos por la Ley de Derechos de Autor y Derechos Conexos (Ley N.º 6683) y se usan bajo licencia. La información registrada (menú, ventas, inventario, clientes) pertenece al restaurante. No está permitido copiar, modificar, descompilar ni redistribuir el software fuera de lo que permita su licencia.') }}</p>

    <h2>{{ __('9. Limitación de responsabilidad') }}</h2>
    <p>{{ __('El sistema es una herramienta de apoyo a la operación. El restaurante es responsable de verificar los cierres de caja, los inventarios y la información que presente a terceros. La persona usuaria responde por los daños que cause por el uso indebido de su cuenta, de acuerdo con la legislación laboral y civil aplicable.') }}</p>

    <h2>{{ __('10. Cambios a estos términos') }}</h2>
    <p>{{ __('El restaurante puede actualizar estos términos. La versión vigente estará siempre disponible en esta página, con su fecha. Los cambios importantes se comunicarán al personal; seguir usando el sistema después de comunicados implica su aceptación.') }}</p>

    <h2>{{ __('11. Ley aplicable y contacto') }}</h2>
    <p>{{ __('Estos términos se rigen por las leyes de la República de Costa Rica. Cualquier consulta o reclamo puede dirigirse a') }} {{ $contacto ?: __('la administración del restaurante') }}{{ $e->telefono ? ' ' . __('o al teléfono') . ' ' . $e->telefono : '' }}{{ $e->direccion ? ', ' . \App\Support\Empresa::direccionTexto() : '' }}.</p>
@endsection
