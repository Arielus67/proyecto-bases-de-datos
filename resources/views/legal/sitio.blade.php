@php
    $canonica = \App\Support\Seo::ruta('legal.sitio');
    $seo = [
        'titulo' => 'Aviso de privacidad del sitio web | ' . $marca,
        'descripcion' => "Qué datos recoge el sitio de {$marca} (demostraciones, contacto, contratación y analítica), para qué los usa y cómo ejercer sus derechos.",
        'canonica' => $canonica,
        'datos' => [\App\Support\Seo::migas([['Aviso de privacidad', $canonica]])],
    ];
@endphp
@extends('layouts.comercial')

@section('contenido')
    <nav class="migas" aria-label="Ruta de navegación">
        <ol class="contenedor">
            <li><a href="{{ route('inicio') }}">Inicio</a></li>
            <li aria-current="page">Aviso de privacidad</li>
        </ol>
    </nav>

    <article class="articulo articulo--legal" aria-labelledby="aviso-titulo">
        <header class="articulo__cabecera contenedor">
            <h1 id="aviso-titulo">Aviso de privacidad del sitio web de {{ $marca }}</h1>
            <p class="articulo__meta">{{ $responsable }}{{ $cedula ? ' · Cédula ' . $cedula : '' }} · Versión vigente desde el 3 de diciembre de 2026</p>
        </header>

        <div class="articulo__cuerpo contenedor">
            <p>Este aviso explica qué datos personales recoge este sitio web y para qué. No aplica a los datos que cada restaurante guarda dentro del sistema sobre sus propios clientes: de esos es responsable cada restaurante, según su propia política de privacidad.</p>

            <h2>1. Responsable</h2>
            <p>{{ $responsable }}{{ $cedula ? ', cédula ' . $cedula . ',' : '' }} es responsable de los datos que se recogen en este sitio. Para cualquier consulta sobre privacidad: {{ $correo ?: 'el correo de ventas que aparece en el sitio' }}.</p>

            <h2>2. Qué datos recogemos y para qué</h2>
            <ul>
                <li><strong>Solicitud de demostración:</strong> nombre, nombre y tipo de negocio, provincia, teléfono, correo (si lo da), horario preferido y el mensaje que escriba. Los usamos solo para contactarle y coordinar la demostración. Se envían por correo a nuestro equipo de ventas; no se guardan en una base de datos del sitio.</li>
                <li><strong>Contacto por WhatsApp o correo:</strong> los datos que usted decida enviarnos, para responder su consulta.</li>
                <li><strong>Contratación de un plan:</strong> los datos del formulario de pago, según las <a href="{{ route('legal.contratacion') }}">condiciones de contratación</a>. Los datos de la tarjeta los recibe la pasarela de pagos, no este sitio.</li>
            </ul>
            <p>No vendemos ni cedemos sus datos a terceros para publicidad.</p>

            <h2 id="cookies">3. Cookies y analítica</h2>
            <p>El sitio usa las cookies necesarias para funcionar (por ejemplo, la sesión y la protección de los formularios). Si está activada, usamos además <strong>Google Analytics</strong> para saber qué páginas se visitan y qué botones se usan, de forma agregada. Esas cookies solo se cargan si usted las acepta en el aviso del sitio, y puede cambiar su decisión en cualquier momento con «Preferencias de cookies», al pie de la página. Google procesa esos datos según su propia política de privacidad.</p>

            <h2>4. Cuánto tiempo los conservamos</h2>
            <p>Los datos de una solicitud de demostración o de una consulta se conservan mientras dure la conversación comercial y, si no contrata, se eliminan cuando ya no sean necesarios para ese fin. Los datos de una contratación se conservan lo que exijan las obligaciones contables y fiscales.</p>

            <h2>5. Sus derechos</h2>
            <p>Conforme a la Ley N.º 8968 de Protección de la Persona frente al Tratamiento de sus Datos Personales, puede pedir el acceso, la rectificación o la eliminación de sus datos escribiendo a {{ $correo ?: 'nuestro correo de ventas' }}. Si considera que no atendimos su solicitud, puede acudir a la Agencia de Protección de Datos de los Habitantes (PRODHAB).</p>

            <h2>6. Cambios</h2>
            <p>Si este aviso cambia, publicaremos la versión nueva en esta misma página con su fecha.</p>
        </div>
    </article>
@endsection
