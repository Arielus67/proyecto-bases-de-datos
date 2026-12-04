{{-- Lista de datos etiqueta → valor sobre fondo niebla. $filas: [etiqueta => valor]; los valores vacíos se omiten. --}}
@props(['filas' => []])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;border-radius:10px;font-size:15px;margin:0 0 22px;">
    @foreach (array_filter($filas, fn ($v) => filled($v)) as $etiqueta => $valor)
        <tr>
            <td valign="top" style="padding:{{ $loop->first ? '14px' : '5px' }} 8px {{ $loop->last ? '14px' : '5px' }} 18px;width:38%;color:#5a7270;font-size:14px;">{{ $etiqueta }}</td>
            <td valign="top" style="padding:{{ $loop->first ? '14px' : '5px' }} 18px {{ $loop->last ? '14px' : '5px' }} 8px;color:#0f3b3a;font-weight:bold;word-break:break-word;">{{ $valor }}</td>
        </tr>
    @endforeach
</table>
