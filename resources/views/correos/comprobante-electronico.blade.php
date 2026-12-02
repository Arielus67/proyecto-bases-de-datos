{{-- Comprobante electrónico aceptado por Hacienda, enviado al cliente con el XML adjunto.
     Estilos en línea: los clientes de correo no cargan hojas de estilo. --}}
@php
    $c = $comprobante;
    $dinero = fn ($valor) => '₡' . number_format((float) $valor, 2, ',', '.');
    $identificacion = \App\Support\Empresa::identificacionTexto();
    $direccion = \App\Support\Empresa::direccionTexto();
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo }} {{ $c->consecutivo }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f8f7;font-family:Arial,Helvetica,sans-serif;color:#0f3b3a;line-height:1.5;">
    <div style="display:none;max-height:0;overflow:hidden;">{{ $titulo }} de {{ $empresa->nombre_comercial }} por {{ $dinero($resumen['total_comprobante']) }}, aceptado por Hacienda.</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #dde6e3;border-radius:12px;">
                    <tr>
                        <td style="padding:28px 32px 8px;">
                            <p style="margin:0;font-size:18px;font-weight:bold;color:#0f3b3a;">{{ $empresa->nombre_comercial }}</p>
                            @if ($empresa->razon_social)<p style="margin:0;font-size:13px;color:#3d5a58;">{{ $empresa->razon_social }}</p>@endif
                            @if ($identificacion)<p style="margin:0;font-size:13px;color:#3d5a58;">{{ $identificacion }}</p>@endif
                            @if ($direccion)<p style="margin:0;font-size:13px;color:#3d5a58;">{{ $direccion }}</p>@endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px 0;">
                            <h1 style="margin:0 0 4px;font-size:22px;line-height:1.25;color:#0f3b3a;">{{ $titulo }}</h1>
                            <p style="margin:0 0 16px;font-size:15px;color:#3d5a58;">
                                @if ($c->receptor_nombre)Para {{ $c->receptor_nombre }} · @endif{{ $fecha->format('d/m/Y H:i') }}
                                @if ($c->ambiente === 'sandbox')<br><strong style="color:#b45309;">Comprobante de pruebas, sin validez fiscal.</strong>@endif
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border-collapse:collapse;">
                                @foreach ($lineas as $l)
                                    <tr>
                                        <td style="padding:6px 0;border-bottom:1px solid #eef2f1;">{{ (float) $l['cantidad'] }} × {{ $l['detalle'] }}<br><span style="color:#6b7c7a;font-size:12px;">CABYS {{ $l['cabys'] }}</span></td>
                                        <td align="right" style="padding:6px 0;border-bottom:1px solid #eef2f1;white-space:nowrap;">{{ $dinero((float) $l['cantidad'] * (float) $l['precio_unitario']) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:12px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;border-radius:8px;font-size:14px;">
                                <tr><td style="padding:12px 16px 2px;">Venta</td><td align="right" style="padding:12px 16px 2px;">{{ $dinero($resumen['total_venta']) }}</td></tr>
                                @if ((float) $resumen['total_descuentos'] > 0)
                                    <tr><td style="padding:2px 16px;">Descuento</td><td align="right" style="padding:2px 16px;">-{{ $dinero($resumen['total_descuentos']) }}</td></tr>
                                @endif
                                <tr><td style="padding:2px 16px;">IVA</td><td align="right" style="padding:2px 16px;">{{ $dinero($resumen['total_impuesto']) }}</td></tr>
                                @if ($servicio)
                                    <tr><td style="padding:2px 16px;">Servicio ({{ rtrim(rtrim($servicio['porcentaje'], '0'), '.') }} %)</td><td align="right" style="padding:2px 16px;">{{ $dinero($resumen['total_otros_cargos']) }}</td></tr>
                                @endif
                                <tr><td style="padding:8px 16px 12px;font-weight:bold;font-size:16px;">Total</td><td align="right" style="padding:8px 16px 12px;font-weight:bold;font-size:16px;">{{ $dinero($resumen['total_comprobante']) }}</td></tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:4px 32px 8px;font-size:13px;color:#3d5a58;">
                            <p style="margin:0;">Consecutivo: <strong>{{ $c->consecutivo }}</strong></p>
                            <p style="margin:0;word-break:break-all;">Clave numérica: <strong>{{ $c->clave }}</strong></p>
                            @if ($referencia)
                                <p style="margin:8px 0 0;">Anula el comprobante con clave <span style="word-break:break-all;">{{ $referencia['numero'] }}</span>. Motivo: {{ $referencia['razon'] }}</p>
                            @endif
                            <p style="margin:8px 0 0;">Comprobante interno de caja: {{ $factura }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:12px 32px 28px;font-size:12px;color:#6b7c7a;">
                            Adjuntamos el comprobante en XML firmado y la respuesta de aceptación del Ministerio de Hacienda. Consérvelos para su contabilidad.
                            Emitido conforme a la resolución MH-DGT-RES-0027-2024 del Ministerio de Hacienda.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
