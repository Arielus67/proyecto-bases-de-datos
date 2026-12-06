{{-- Correo al cliente cuando ONVO confirma el pago de su plan. --}}
@extends('correos.plantilla')

@php
    $c = $contratacion;
    $dinero = fn ($valor) => \App\Support\Formato::monto($valor, $c->moneda);
    $anual = $c->periodo === 'anual';
    $vence = ($c->fecha_pago ?? now())->copy()->addMonths($anual ? 12 : 1);
    $nombrePlan = $plan['nombre'] ?? $c->plan;
    $extras = $c->usuarios_extra * ($plan['usuario_extra'] ?? 0) * ($anual ? 12 : 1);
    $iva = rtrim(rtrim(number_format((float) config('planes.iva_porcentaje', 13), 2), '0'), '.');
@endphp

@section('titulo', __('Su plan :plan está activo', ['plan' => $nombrePlan]))
@section('previa', __('Recibimos el pago de :monto por el plan :plan para :restaurante.', ['monto' => $dinero($c->total), 'plan' => $nombrePlan, 'restaurante' => $c->nombre_restaurante]))

@section('contenido')
    <x-correos.titulo :bajada="__('Recibimos su pago con la tarjeta terminada en :digitos. En el próximo día hábil le escribimos a este correo o al :telefono para crear las cuentas de su equipo y dejar el sistema listo para abrir.', ['digitos' => $c->ultimos_digitos ?: '••••', 'telefono' => $c->telefono])">
        {{ __('¡Gracias, :nombre! :restaurante ya tiene su plan :plan.', ['nombre' => $c->nombre_contacto, 'restaurante' => $c->nombre_restaurante, 'plan' => $nombrePlan]) }}
    </x-correos.titulo>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;border-radius:10px;font-size:15px;margin:0 0 22px;">
        <tr>
            <td style="padding:16px 18px 4px;color:#3f5a58;">{{ __('Plan :plan', ['plan' => $nombrePlan]) }} · {{ $anual ? __('pago anual') : __('pago mensual') }}</td>
            <td align="right" style="padding:16px 18px 4px;white-space:nowrap;color:#0f3b3a;">{{ $dinero($c->subtotal - $extras) }}</td>
        </tr>
        @if ($c->usuarios_extra > 0)
            <tr>
                <td style="padding:4px 18px;color:#3f5a58;">{{ $c->usuarios_extra }} {{ $c->usuarios_extra === 1 ? __('usuario extra') : __('usuarios extra') }}</td>
                <td align="right" style="padding:4px 18px;white-space:nowrap;color:#0f3b3a;">{{ $dinero($extras) }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding:4px 18px 12px;color:#5a7270;">{{ __('IVA (:iva %)', ['iva' => $iva]) }}</td>
            <td align="right" style="padding:4px 18px 12px;white-space:nowrap;color:#5a7270;">{{ $dinero($c->iva) }}</td>
        </tr>
        <tr>
            <td style="padding:12px 18px 16px;border-top:1px solid #dde6e3;font-weight:bold;color:#0f3b3a;">{{ __('Total pagado') }}</td>
            <td align="right" style="padding:12px 18px 16px;border-top:1px solid #dde6e3;font-weight:bold;font-size:18px;white-space:nowrap;color:#05613f;">{{ $dinero($c->total) }} <span style="font-size:13px;font-weight:normal;color:#5a7270;">{{ $c->moneda }}</span></td>
        </tr>
    </table>

    <x-correos.datos :filas="[
        __('Orden') => $c->numero_orden,
        __('Autorización') => $c->autorizacion,
        __('Fecha de pago') => ($c->fecha_pago ?? now())->format('d/m/Y H:i'),
        __('Cubre hasta') => $vence->format('d/m/Y'),
        __('Cuentas incluidas') => ! empty($plan['total_usuarios']) ? $plan['total_usuarios'] + $c->usuarios_extra : null,
    ]" />

    @if (! empty($enlaceAcceso))
        <x-correos.boton :href="$enlaceAcceso">{{ __('Crear mi contraseña') }}</x-correos.boton>
        <p style="margin:6px 0 22px;font-size:13px;color:#5a7270;">{{ __('Su sistema ya está listo. Entre con :correo después de crear la contraseña. El enlace vence en :dias días.', ['correo' => $c->correo, 'dias' => config('restaurante.multiempresa.dias_enlace_bienvenida', 7)]) }}</p>
    @endif

    <h2 style="margin:6px 0 10px;font-size:17px;color:#0f3b3a;">{{ __('Lo que sigue') }}</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;margin:0 0 22px;">
        @foreach ([
            __('Le enviamos el acceso de administrador para :restaurante.', ['restaurante' => $c->nombre_restaurante]),
            __('Juntos cargamos su menú, las mesas y las cuentas de meseros, caja y cocina.'),
            __('Le acompañamos el primer día de servicio.'),
        ] as $paso)
            <tr>
                <td valign="top" style="padding:0 12px 10px 0;width:28px;">
                    <div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#e3f4ed;color:#05613f;font-size:13px;font-weight:bold;text-align:center;">{{ $loop->iteration }}</div>
                </td>
                <td valign="top" style="padding:2px 0 10px;color:#3f5a58;">{{ $paso }}</td>
            </tr>
        @endforeach
    </table>

    @if (! empty($enlace))
        <x-correos.boton :href="$enlace" :tipo="empty($enlaceAcceso) ? 'principal' : 'secundario'">{{ __('Ver mi plan') }}</x-correos.boton>
        <p style="margin:6px 0 22px;font-size:13px;color:#5a7270;">{{ __('Abre su plan en cualquier dispositivo. El enlace vence en 90 días.') }}</p>
    @endif

    @if ($whatsapp || $correoVentas)
        <p style="margin:0 0 12px;font-size:15px;color:#3f5a58;">{{ __('¿Una duda antes de eso? Respondemos rápido:') }}</p>
        @if ($whatsapp)
            <x-correos.boton tipo="secundario" :href="'https://wa.me/' . $whatsapp . '?text=' . rawurlencode(__('Hola, soy :nombre de :restaurante (orden :orden).', ['nombre' => $c->nombre_contacto, 'restaurante' => $c->nombre_restaurante, 'orden' => $c->numero_orden]))">{{ __('Escribir por WhatsApp') }}</x-correos.boton>
        @endif
        @if ($correoVentas)
            <x-correos.boton tipo="secundario" :href="'mailto:' . $correoVentas . '?subject=' . rawurlencode(__('Orden') . ' ' . $c->numero_orden)">{{ __('Responder por correo') }}</x-correos.boton>
        @endif
    @endif
@endsection

@section('nota', __('Recibe este correo porque contrató :marca con :correo. Guárdelo como comprobante de su pago.', ['marca' => $marca, 'correo' => $c->correo]))
