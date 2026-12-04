{{-- Botón de correo. principal: verde de acción; secundario: borde. Tabla para que Outlook respete el relleno. --}}
@props(['href', 'tipo' => 'principal'])
@php
    $principal = $tipo === 'principal';
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" style="display:inline-table;margin:0 8px 8px 0;">
    <tr>
        <td style="border-radius:10px;{{ $principal ? 'background:#077a56;' : 'background:#ffffff;border:1px solid #c3d1cd;' }}">
            <a href="{{ $href }}" target="_blank" rel="noopener" style="display:inline-block;padding:{{ $principal ? '13px 24px' : '12px 20px' }};font-size:15px;font-weight:bold;line-height:1.2;text-decoration:none;border-radius:10px;color:{{ $principal ? '#ffffff' : '#0f3b3a' }};">{{ $slot }}</a>
        </td>
    </tr>
</table>
