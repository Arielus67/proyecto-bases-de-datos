@extends('legal.plantilla')

@section('titulo', __('Política de privacidad'))

@section('contenido')
    @if (\App\Support\Preferencias::ingles())
        <p class="legal__fecha">{{ __('This translation is provided for convenience; the Spanish version prevails.') }}</p>
    @endif
    <h1>{{ __('Política de privacidad') }}</h1>
    <p class="legal__fecha">{{ $e->nombre_comercial }}</p>

    <h2>{{ __('1. Responsable de la base de datos') }}</h2>
    @php
        $identidad = array_filter([$responsable, \App\Support\Empresa::identificacionTexto(), \App\Support\Empresa::direccionTexto() ? __('con domicilio en') . ' ' . \App\Support\Empresa::direccionTexto() : null]);
    @endphp
    <p>
        {{ implode(', ', $identidad) }}, {{ __('es responsable de los datos personales tratados en este sistema.') }}
        @if ($e->responsable_datos)
            {{ __('La persona encargada es :nombre.', ['nombre' => $e->responsable_datos]) }}
        @endif
    </p>

    <h2>{{ __('2. Datos que se recogen y para qué') }}</h2>
    <ul>
        <li><strong>{{ __('Clientes que solicitan factura:') }}</strong> {{ __('nombre, apellido, número de identificación, teléfono y correo. Se usan para emitir el comprobante de la compra y atender reclamos.') }}</li>
        <li><strong>{{ __('Personal del restaurante:') }}</strong> {{ __('nombre, correo, rol, registros de inicio de sesión (dirección IP y navegador) y las acciones realizadas, para la seguridad y la auditoría del sistema.') }}</li>
    </ul>
    <p>{{ __('No se venden ni se ceden los datos a terceros, y no se usan para publicidad sin un consentimiento aparte.') }}</p>

    <h2>{{ __('3. Seguridad') }}</h2>
    <p>{{ __('El número de identificación se guarda cifrado. El acceso está limitado por roles y permisos, y queda registrado en una bitácora. Los respaldos se guardan en lugares de acceso restringido.') }}</p>

    <h2>{{ __('4. Conservación') }}</h2>
    <p>
        {{ __('Los datos de facturación se conservan durante el plazo que exige la normativa tributaria. La bitácora de actividad del sistema se conserva :dias días.', ['dias' => $e->dias_retencion_bitacora]) }}
        {{ __('Cuando un cliente pide la supresión de sus datos, se anonimizan y solo se conservan los montos de las compras.') }}
    </p>

    <h2>{{ __('5. Derechos de las personas') }}</h2>
    <p>
        {{ __('Usted puede solicitar el acceso, la rectificación, la actualización o la supresión de sus datos personales, de acuerdo con la Ley 8968 de Protección de la Persona frente al Tratamiento de sus Datos Personales.') }}
        @if ($contacto)
            {{ __('Escriba a') }} <a href="mailto:{{ $contacto }}">{{ $contacto }}</a>{{ $e->telefono ? ' ' . __('o llame al') . ' ' . $e->telefono : '' }}.
        @else
            {{ __('Diríjase al restaurante.') }}
        @endif
        {{ __('Si su solicitud no es atendida, puede acudir a la Agencia de Protección de Datos de los Habitantes (PRODHAB).') }}
    </p>
@endsection
