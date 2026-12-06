@php
    $canonica = \App\Support\Seo::ruta('legal.contratacion');
    $seo = [
        'titulo' => __('Condiciones de contratación') . ' | ' . $marca,
        'descripcion' => __('Precio, pago, renovación sin cobros automáticos, cancelación y soporte de los planes de :marca para restaurantes en Costa Rica.', ['marca' => $marca]),
        'canonica' => $canonica,
        'datos' => [\App\Support\Seo::migas([[__('Condiciones de contratación'), $canonica]])],
    ];
    $nombreMoneda = $moneda === 'CRC' ? __('colones costarricenses') : ($moneda === 'USD' ? __('dólares estadounidenses') : $moneda);
@endphp
@extends('layouts.comercial')

@section('contenido')
    <nav class="migas" aria-label="{{ __('Ruta de navegación') }}">
        <ol class="contenedor">
            <li><a href="{{ route('inicio') }}">{{ __('Inicio') }}</a></li>
            <li aria-current="page">{{ __('Condiciones de contratación') }}</li>
        </ol>
    </nav>

    <article class="articulo articulo--legal" aria-labelledby="contratacion-titulo">
        <header class="articulo__cabecera contenedor">
            @if (\App\Support\Preferencias::ingles())
                <p class="articulo__meta">{{ __('This translation is provided for convenience; the Spanish version prevails.') }}</p>
            @endif
            <h1 id="contratacion-titulo">{{ __('Condiciones de contratación de :marca', ['marca' => $marca]) }}</h1>
            <p class="articulo__meta">{{ $vendedor }}{{ $cedula ? ' · ' . __('Cédula') . ' ' . $cedula : '' }} · {{ __('Versión vigente desde el 2 de diciembre de 2026') }}</p>
        </header>

        <div class="articulo__cuerpo contenedor">
    <h2>{{ __('1. Quién vende y qué se contrata') }}</h2>
    <p>{{ $vendedor }}{{ $cedula ? ', ' . __('cédula') . ' ' . $cedula . ',' : '' }} {{ __('(en adelante, «:marca») ofrece el uso del sistema de gestión para restaurantes (pedidos, cocina, caja, inventario y reportes) por el plan, el periodo y la cantidad de usuarios que el cliente elige en la página de pago. Lo que incluye cada plan es lo que se describe en la página de planes en el momento de la compra.', ['marca' => $marca]) }}</p>

    <h2>{{ __('2. Precio y pago') }}</h2>
    <ul>
        <li>{{ __('Los precios están en :moneda. Al precio del plan se le suma el IVA (:iva %); el total con IVA se muestra antes de pagar y es el único monto que se cobra.', ['moneda' => $nombreMoneda, 'iva' => rtrim(rtrim(number_format($iva, 2, '.', ''), '0'), '.')]) }}</li>
        @if ($pagoEnLinea)
            <li>{{ __('El pago se hace con tarjeta de débito o crédito por medio de ONVO Pay, una pasarela de pagos autorizada. Los datos de la tarjeta se escriben en el formulario de ONVO: :marca no los recibe ni los guarda; solo conserva los últimos cuatro dígitos y el número de la transacción.', ['marca' => $marca]) }}</li>
        @else
            <li>{{ __('El cliente envía el plan elegido a :marca por WhatsApp o correo, y :marca le indica los medios de pago disponibles. El monto a pagar es el total con IVA que se mostró al elegir el plan.', ['marca' => $marca]) }}</li>
        @endif
        @if ($moneda !== 'CRC')
            <li>{{ __('El banco emisor puede aplicar cargos por compras en otra moneda o en el exterior; esos cargos no dependen de :marca.', ['marca' => $marca]) }}</li>
        @endif
    </ul>

    <h2>{{ __('3. Periodo y renovación') }}</h2>
    <ul>
        <li>{{ __('Cada pago cubre un mes o un año, según el periodo elegido, contado desde la fecha del pago.') }}</li>
        <li><strong>{{ __('No hay cobros automáticos.') }}</strong> {{ __('Al terminar el periodo, el cliente decide si renueva haciendo un nuevo pago desde la página de su plan.') }}</li>
        <li>{{ __('Si no se renueva, el acceso al sistema puede suspenderse al terminar el periodo. Antes de hacerlo, :marca se comunica con el cliente, y este puede pedir una copia de sus datos.', ['marca' => $marca]) }}</li>
    </ul>

    <h2>{{ __('4. Activación') }}</h2>
    <p>{{ __('Cuando se confirma el pago, el cliente recibe un comprobante por correo con los pasos siguientes. :marca se comunica en un plazo de un día hábil para crear las cuentas y, en los planes que la incluyen, coordinar la instalación y la capacitación.', ['marca' => $marca]) }}</p>

    <h2>{{ __('5. Derecho de retracto y devoluciones') }}</h2>
    <ul>
        <li>{{ __('Por tratarse de una compra en línea, el cliente puede desistir dentro de los ocho días hábiles siguientes al pago, conforme a la Ley de Promoción de la Competencia y Defensa Efectiva del Consumidor (Ley N.º 7472) y su reglamento, y recibir la devolución completa.') }}</li>
        <li>{{ __('Después de ese plazo, el periodo pagado no se reembolsa, salvo que el servicio no se haya podido prestar por causas atribuibles a :marca; en ese caso se devuelve la parte proporcional del periodo no prestado.', ['marca' => $marca]) }}</li>
        <li>{{ __('Las devoluciones se hacen por el mismo medio con que se pagó (en pagos con tarjeta, a la misma tarjeta). El tiempo en que se reflejan depende del banco.') }}</li>
        <li>{{ __('Para pedir una devolución, escriba a') }} {{ $correo ?: __('nuestro correo de ventas') }} {{ __('con el número de orden.') }}</li>
    </ul>

    <h2>{{ __('6. Cobros no reconocidos') }}</h2>
    <p>{{ __('Si ve en su estado de cuenta un cobro de :marca que no reconoce, escríbanos antes de presentar un reclamo ante su banco: lo revisamos y, si corresponde, lo devolvemos de inmediato.', ['marca' => $marca]) }}</p>

    <h2>{{ __('7. Datos personales') }}</h2>
    <p>{{ __('Los datos del formulario de pago (restaurante, contacto, correo, teléfono y dirección) se usan para activar el plan, enviar el comprobante, dar soporte y cumplir obligaciones fiscales, conforme al') }} <a href="{{ route('legal.sitio') }}">{{ __('aviso de privacidad') }}</a> {{ __('y la Ley N.º 8968.') }}</p>

    <h2>{{ __('8. Contacto y ley aplicable') }}</h2>
    <p>{{ __('Consultas, soporte y reclamos:') }} {{ $correo ?: __('correo de ventas') }}{{ $whatsapp ? ' · WhatsApp +' . $whatsapp : '' }}. {{ __('Estas condiciones se rigen por las leyes de la República de Costa Rica. El cliente conserva su derecho de acudir a la Comisión Nacional del Consumidor (MEIC).') }}</p>
    </div>
    </article>
@endsection
