{{-- Correo al cliente cuando ONVO confirma el pago de su plan. Estilos en línea: los clientes de correo no cargan hojas de estilo. --}}
@php
    $c = $contratacion;
    $simbolo = config('planes.simbolo', '$');
    $dinero = fn ($valor) => $simbolo . number_format((float) $valor, 2, '.', ',');
    $anual = $c->periodo === 'anual';
    $vence = ($c->fecha_pago ?? now())->copy()->addMonths($anual ? 12 : 1);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Su plan {{ $plan['nombre'] ?? $c->plan }} está activo</title>
</head>
<body style="margin:0;padding:0;background:#f5f8f7;font-family:Arial,Helvetica,sans-serif;color:#0f3b3a;line-height:1.5;">
    <div style="display:none;max-height:0;overflow:hidden;">Recibimos el pago de {{ $dinero($c->total) }} por el plan {{ $plan['nombre'] ?? $c->plan }} para {{ $c->nombre_restaurante }}.</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #dde6e3;border-radius:12px;">
                    <tr>
                        <td style="padding:28px 32px 8px;">
                            <p style="margin:0;font-size:15px;font-weight:bold;letter-spacing:.04em;color:#0e9f6e;">{{ $marca }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:8px 32px 0;">
                            <h1 style="margin:0 0 12px;font-size:24px;line-height:1.25;color:#0f3b3a;">¡Gracias, {{ $c->nombre_contacto }}! {{ $c->nombre_restaurante }} ya tiene su plan {{ $plan['nombre'] ?? $c->plan }}.</h1>
                            <p style="margin:0 0 16px;font-size:16px;color:#3d5a58;">
                                Recibimos su pago con la tarjeta terminada en {{ $c->ultimos_digitos ?: '••••' }}.
                                En el próximo día hábil le escribimos a este correo o al {{ $c->telefono }} para crear las cuentas de su equipo y dejar el sistema listo para abrir.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:8px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;border-radius:8px;font-size:15px;">
                                <tr><td style="padding:14px 16px 4px;">Plan {{ $plan['nombre'] ?? $c->plan }} · {{ $anual ? 'pago anual' : 'pago mensual' }}</td><td align="right" style="padding:14px 16px 4px;white-space:nowrap;">{{ $dinero($c->subtotal - ($c->usuarios_extra * ($plan['usuario_extra'] ?? 0) * ($anual ? 12 : 1))) }}</td></tr>
                                @if ($c->usuarios_extra > 0)
                                    <tr><td style="padding:4px 16px;">{{ $c->usuarios_extra }} {{ $c->usuarios_extra === 1 ? 'usuario extra' : 'usuarios extra' }}</td><td align="right" style="padding:4px 16px;white-space:nowrap;">{{ $dinero($c->usuarios_extra * ($plan['usuario_extra'] ?? 0) * ($anual ? 12 : 1)) }}</td></tr>
                                @endif
                                <tr><td style="padding:4px 16px;color:#3d5a58;">IVA ({{ rtrim(rtrim(number_format((float) config('planes.iva_porcentaje', 13), 2), '0'), '.') }} %)</td><td align="right" style="padding:4px 16px;color:#3d5a58;white-space:nowrap;">{{ $dinero($c->iva) }}</td></tr>
                                <tr><td style="padding:10px 16px 14px;border-top:1px solid #dde6e3;font-weight:bold;">Total pagado</td><td align="right" style="padding:10px 16px 14px;border-top:1px solid #dde6e3;font-weight:bold;white-space:nowrap;">{{ $dinero($c->total) }} {{ $c->moneda }}</td></tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px 0;font-size:14px;color:#3d5a58;">
                            <p style="margin:0 0 4px;"><strong style="color:#0f3b3a;">Orden:</strong> {{ $c->numero_orden }}</p>
                            @if ($c->autorizacion)<p style="margin:0 0 4px;"><strong style="color:#0f3b3a;">Autorización:</strong> {{ $c->autorizacion }}</p>@endif
                            <p style="margin:0 0 4px;"><strong style="color:#0f3b3a;">Fecha de pago:</strong> {{ ($c->fecha_pago ?? now())->format('d/m/Y H:i') }}</p>
                            <p style="margin:0 0 4px;"><strong style="color:#0f3b3a;">Cubre hasta:</strong> {{ $vence->format('d/m/Y') }}</p>
                            @if (! empty($plan['total_usuarios']))
                                <p style="margin:0;"><strong style="color:#0f3b3a;">Cuentas incluidas:</strong> {{ $plan['total_usuarios'] + $c->usuarios_extra }}</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 32px 8px;">
                            <h2 style="margin:0 0 8px;font-size:17px;color:#0f3b3a;">Lo que sigue</h2>
                            <ol style="margin:0;padding-left:20px;font-size:15px;color:#3d5a58;">
                                <li style="margin-bottom:6px;">Le enviamos el acceso de administrador para {{ $c->nombre_restaurante }}.</li>
                                <li style="margin-bottom:6px;">Juntos cargamos su menú, las mesas y las cuentas de meseros, caja y cocina.</li>
                                <li>Le acompañamos el primer día de servicio.</li>
                            </ol>
                        </td>
                    </tr>
                    @if (! empty($enlaceAcceso))
                        <tr><td style="padding:20px 32px 0;">
                            <a href="{{ $enlaceAcceso }}" style="display:inline-block;padding:12px 20px;background:#077a56;color:#ffffff;border-radius:8px;text-decoration:none;font-weight:bold;font-size:15px;">Crear mi contraseña</a>
                            <p style="margin:8px 0 0;font-size:13px;color:#6b8280;">Su sistema ya está listo. Entre con {{ $contratacion->correo }} después de crear la contraseña. El enlace vence en {{ config('restaurante.multiempresa.dias_enlace_bienvenida', 7) }} días.</p>
                        </td></tr>
                    @endif
                    @if (! empty($enlace))
                        <tr>
                            <td style="padding:20px 32px 0;">
                                <a href="{{ $enlace }}" style="display:inline-block;padding:12px 20px;background:#077a56;color:#ffffff;border-radius:8px;text-decoration:none;font-weight:bold;font-size:15px;">Ver mi plan</a>
                                <p style="margin:8px 0 0;font-size:13px;color:#6b8280;">Abre su plan en cualquier dispositivo. El enlace vence en 90 días.</p>
                            </td>
                        </tr>
                    @endif
                    @if ($whatsapp || $correoVentas)
                        <tr>
                            <td style="padding:20px 32px 0;">
                                <p style="margin:0 0 12px;font-size:15px;color:#3d5a58;">¿Una duda antes de eso? Respondemos rápido:</p>
                                @if ($whatsapp)
                                    <a href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Hola, soy ' . $c->nombre_contacto . ' de ' . $c->nombre_restaurante . ' (orden ' . $c->numero_orden . ').') }}" style="display:inline-block;margin:0 8px 8px 0;padding:10px 17px;border:1px solid #dde6e3;color:#0f3b3a;border-radius:8px;text-decoration:none;font-weight:bold;font-size:15px;">Escribir por WhatsApp</a>
                                @endif
                                @if ($correoVentas)
                                    <a href="mailto:{{ $correoVentas }}?subject={{ rawurlencode('Orden ' . $c->numero_orden) }}" style="display:inline-block;margin:0 0 8px;padding:10px 17px;border:1px solid #dde6e3;color:#0f3b3a;border-radius:8px;text-decoration:none;font-weight:bold;font-size:15px;">{{ $correoVentas }}</a>
                                @endif
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding:24px 32px 28px;font-size:12px;color:#6b8280;">
                            Recibe este correo porque contrató {{ $marca }} con {{ $c->correo }}. Guárdelo como comprobante de su pago.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
