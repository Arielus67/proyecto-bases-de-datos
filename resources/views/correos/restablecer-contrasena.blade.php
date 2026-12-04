{{-- Enlace para restablecer la contraseña de una cuenta del personal. --}}
@extends('correos.plantilla')

@php
    $restaurante = \App\Support\Empresa::nombre();
@endphp

@section('titulo', 'Restablecer tu contraseña')
@section('previa', 'Crea una contraseña nueva para tu cuenta de ' . $restaurante . '. El enlace vence en ' . $minutos . ' minutos.')

@section('contenido')
    <x-correos.titulo :bajada="'Hola ' . $empleado->nombre . ': recibimos una solicitud para cambiar la contraseña de tu cuenta en ' . $restaurante . '.'">
        Restablece tu contraseña
    </x-correos.titulo>

    <x-correos.boton :href="$enlace">Crear una contraseña nueva</x-correos.boton>

    <p style="margin:18px 0 22px;font-size:14px;color:#5a7270;">
        El enlace vence en <strong style="color:#0f3b3a;">{{ $minutos }} minutos</strong> y sirve una sola vez.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;border-radius:10px;">
        <tr>
            <td style="padding:14px 18px;font-size:14px;color:#3f5a58;">
                <strong style="color:#0f3b3a;">¿No fuiste tú?</strong> Ignora este correo: tu contraseña no cambia y nadie puede entrar sin este enlace.
            </td>
        </tr>
    </table>

    <p style="margin:22px 0 0;font-size:13px;color:#5a7270;">
        Si el botón no abre, copia esta dirección en el navegador:<br>
        <a href="{{ $enlace }}" style="color:#077a56;word-break:break-all;">{{ $enlace }}</a>
    </p>
@endsection

@section('nota', 'Recibes este correo porque alguien pidió restablecer la contraseña de ' . $empleado->correo . ' en ' . $restaurante . '.')
