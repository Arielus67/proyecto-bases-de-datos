{{-- Comprobante electrónico aceptado por Hacienda, enviado al cliente con el XML adjunto.
     Es del restaurante: su nombre encabeza el correo y Arqenta System solo firma el pie. --}}
@extends('correos.plantilla')

@php
    $c = $comprobante;
    $dinero = fn ($valor) => '₡' . number_format((float) $valor, 2, ',', '.');
    $identificacion = \App\Support\Empresa::identificacionTexto();
    $direccion = \App\Support\Empresa::direccionTexto();
@endphp

@section('titulo', $titulo . ' ' . $c->consecutivo)
@section('previa', $titulo . ' de ' . $empresa->nombre_comercial . ' por ' . $dinero($resumen['total_comprobante']) . ', aceptado por Hacienda.')

@section('encabezado')
    <p style="margin:0;font-size:20px;font-weight:bold;line-height:1.25;color:#0f3b3a;">{{ $empresa->nombre_comercial }}</p>
    @if ($empresa->razon_social)<p style="margin:2px 0 0;font-size:13px;color:#5a7270;">{{ $empresa->razon_social }}</p>@endif
    @if ($identificacion)<p style="margin:0;font-size:13px;color:#5a7270;">{{ $identificacion }}</p>@endif
    @if ($direccion)<p style="margin:0;font-size:13px;color:#5a7270;">{{ $direccion }}</p>@endif
@endsection

@section('contenido')
    <x-correos.titulo :bajada="($c->receptor_nombre ? 'Para ' . $c->receptor_nombre . ' · ' : '') . $fecha->format('d/m/Y H:i')">
        {{ $titulo }}
    </x-correos.titulo>

    @if ($c->ambiente === 'sandbox')
        <p style="margin:-10px 0 20px;padding:10px 14px;background:#fbf3e4;border-radius:8px;font-size:14px;font-weight:bold;color:#8a5a12;">Comprobante de pruebas, sin validez fiscal.</p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;border-collapse:collapse;margin:0 0 12px;">
        @foreach ($lineas as $l)
            <tr>
                <td style="padding:10px 0;border-bottom:1px solid #eaf0ee;color:#0f3b3a;">
                    {{ (float) $l['cantidad'] }} × {{ $l['detalle'] }}<br>
                    <span style="color:#5a7270;font-size:12px;">CABYS {{ $l['cabys'] }}</span>
                </td>
                <td align="right" valign="top" style="padding:10px 0 10px 12px;border-bottom:1px solid #eaf0ee;white-space:nowrap;color:#0f3b3a;">{{ $dinero((float) $l['cantidad'] * (float) $l['precio_unitario']) }}</td>
            </tr>
        @endforeach
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;border-radius:10px;font-size:15px;margin:0 0 22px;">
        <tr><td style="padding:14px 18px 3px;color:#3f5a58;">Venta</td><td align="right" style="padding:14px 18px 3px;color:#0f3b3a;">{{ $dinero($resumen['total_venta']) }}</td></tr>
        @if ((float) $resumen['total_descuentos'] > 0)
            <tr><td style="padding:3px 18px;color:#3f5a58;">Descuento</td><td align="right" style="padding:3px 18px;color:#0f3b3a;">-{{ $dinero($resumen['total_descuentos']) }}</td></tr>
        @endif
        <tr><td style="padding:3px 18px;color:#3f5a58;">IVA</td><td align="right" style="padding:3px 18px;color:#0f3b3a;">{{ $dinero($resumen['total_impuesto']) }}</td></tr>
        @if ($servicio)
            <tr><td style="padding:3px 18px;color:#3f5a58;">Servicio ({{ rtrim(rtrim($servicio['porcentaje'], '0'), '.') }} %)</td><td align="right" style="padding:3px 18px;color:#0f3b3a;">{{ $dinero($resumen['total_otros_cargos']) }}</td></tr>
        @endif
        <tr>
            <td style="padding:12px 18px 16px;border-top:1px solid #dde6e3;font-weight:bold;color:#0f3b3a;">Total</td>
            <td align="right" style="padding:12px 18px 16px;border-top:1px solid #dde6e3;font-weight:bold;font-size:18px;color:#05613f;white-space:nowrap;">{{ $dinero($resumen['total_comprobante']) }}</td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;border-radius:10px;margin:0 0 22px;">
        <tr><td style="padding:14px 18px 4px;font-size:13px;color:#5a7270;">Consecutivo · comprobante de caja {{ $factura }}</td></tr>
        <tr><td style="padding:0 18px 10px;font-family:Consolas,'Courier New',monospace;font-size:15px;font-weight:bold;color:#0f3b3a;">{{ $c->consecutivo }}</td></tr>
        <tr><td style="padding:0 18px 4px;font-size:13px;color:#5a7270;">Clave numérica</td></tr>
        <tr><td style="padding:0 18px 14px;font-family:Consolas,'Courier New',monospace;font-size:13px;color:#0f3b3a;word-break:break-all;">{{ $c->clave }}</td></tr>
    </table>

    @if ($referencia)
        <p style="margin:0 0 18px;font-size:14px;color:#3f5a58;">Anula el comprobante con clave <span style="word-break:break-all;">{{ $referencia['numero'] }}</span>. Motivo: {{ $referencia['razon'] }}</p>
    @endif

    <p style="margin:0;font-size:13px;color:#5a7270;">
        Adjuntamos el comprobante en XML firmado y la respuesta de aceptación del Ministerio de Hacienda. Consérvelos para su contabilidad.
        Emitido conforme a la resolución MH-DGT-RES-0027-2024 del Ministerio de Hacienda.
    </p>
@endsection

@section('pie')
    <p style="margin:0 0 4px;color:#d3e6e2;font-weight:bold;">{{ $empresa->nombre_comercial }}</p>
    <p style="margin:0;">Comprobante emitido con Arqenta System, el sistema de pedidos, caja y factura electrónica del restaurante.</p>
@endsection
