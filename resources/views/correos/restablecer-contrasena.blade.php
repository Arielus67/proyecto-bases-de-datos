<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color: #1f2933; line-height: 1.5;">
    <p>Hola {{ $empleado->nombre }}:</p>
    <p>Recibimos una solicitud para restablecer la contraseña de tu cuenta en {{ config('app.name') }}.</p>
    <p><a href="{{ $enlace }}" style="display:inline-block;padding:10px 18px;background:#1f3d2b;color:#fff;border-radius:6px;text-decoration:none;">Crear una contraseña nueva</a></p>
    <p>El enlace vence en {{ $minutos }} minutos y sirve una sola vez. Si no fuiste tú, ignora este correo: tu contraseña no cambia.</p>
    <p style="color:#6b7280;font-size:12px;">{{ config('app.name') }}@if (config('restaurante.marca.nombre')) · Enviado por {{ config('restaurante.marca.nombre') }}@endif</p>
</body>
</html>
