@php
    $marca = \App\Support\Comercial::marca();
    $canonica = \App\Support\Seo::ruta('demostracion');
    $seo = [
        'titulo' => 'Pedir una demostración de ' . $marca . ' para su restaurante',
        'descripcion' => "Vea {$marca} funcionando con un restaurante de prueba: pedidos, cocina, caja e inventario. Déjenos sus datos y le contactamos para coordinar.",
        'canonica' => $canonica,
        'datos' => [
            [
                '@type' => 'ContactPage',
                '@id' => $canonica . '#pagina',
                'url' => $canonica,
                'name' => 'Pedir una demostración de ' . $marca,
                'inLanguage' => 'es-CR',
                'isPartOf' => ['@id' => \App\Support\Seo::url() . '#sitio'],
            ],
            \App\Support\Seo::migas([['Pedir una demostración', $canonica]]),
        ],
    ];
    $waDemo = \App\Support\Comercial::enlaceWhatsapp("¡Hola, equipo de {$marca}! 👋\nQuiero agendar una demostración del sistema para mi negocio.");
    $enviada = session('demostracion_enviada');
    $fallo = session('demostracion_error');
    $invalido = fn ($campo) => $errors->has($campo) ? 'aria-invalid=true aria-describedby=error-' . $campo : '';
@endphp
@extends('layouts.comercial')

@section('contenido')
    <nav class="migas" aria-label="Ruta de navegación">
        <ol class="contenedor">
            <li><a href="{{ route('inicio') }}">Inicio</a></li>
            <li aria-current="page">Pedir una demostración</li>
        </ol>
    </nav>

    <section class="seccion seccion--demo" aria-labelledby="demo-titulo">
        <div class="contenedor demo">
            <div class="demo__texto">
                <h1 id="demo-titulo" class="titulo-pagina">Pida una demostración</h1>
                <p class="demo__entrada">Le enseñamos {{ $marca }} funcionando con un restaurante de prueba y lo vemos con los casos de su negocio. Sin compromiso.</p>
                <h2 class="demo__subtitulo">En la demostración vemos</h2>
                <ul class="lista-check">
                    <li>@include('inicio.icono', ['n' => 'check']) Cómo el mesero toma un pedido y cómo lo recibe la cocina.</li>
                    <li>@include('inicio.icono', ['n' => 'check']) Un cobro con efectivo, tarjeta y SINPE Móvil, y el tiquete.</li>
                    <li>@include('inicio.icono', ['n' => 'check']) El inventario con recetas y los reportes de ventas.</li>
                    <li>@include('inicio.icono', ['n' => 'check']) Qué plan le sirve según su personal.</li>
                </ul>
                @if ($waDemo)
                    <p class="demo__alternativa">¿Prefiere escribirnos directamente? <a href="{{ $waDemo }}" target="_blank" rel="noopener" data-ubicacion="demostracion">@include('inicio.icono', ['n' => 'whatsapp']) WhatsApp {{ \App\Support\Comercial::whatsappVisible() }}<span class="solo-lectores"> (se abre en otra pestaña)</span></a></p>
                @endif
            </div>

            <div class="demo__tarjeta">
                @if ($enviada)
                    <div class="demo__listo" role="status" data-evento-al-cargar="solicitud_demostracion">
                        <span class="demo__listo-icono">@include('inicio.icono', ['n' => 'check'])</span>
                        <h2>¡Recibimos su solicitud!</h2>
                        <p>Le contactamos en horario hábil para coordinar el día y la hora de la demostración.</p>
                        <a class="boton boton--borde" href="{{ route('inicio') }}#planes">Mientras tanto, vea los planes</a>
                    </div>
                @else
                    @if ($fallo)
                        <div class="aviso aviso--error" role="alert">
                            @include('inicio.icono', ['n' => 'alerta'])
                            <p>No pudimos enviar su solicitud en este momento.
                                @if (is_string($fallo))
                                    <a href="{{ $fallo }}" target="_blank" rel="noopener" data-ubicacion="demostracion-error">Envíela por WhatsApp</a> con los datos que escribió, o inténtelo de nuevo en unos minutos.
                                @else
                                    Inténtelo de nuevo en unos minutos.
                                @endif
                            </p>
                        </div>
                    @endif

                    <form class="formulario-demo" method="POST" action="{{ route('demostracion.enviar') }}" data-formulario-demo novalidate>
                        @csrf
                        <div class="campos">
                            <div class="campo">
                                <label for="demo-nombre">Su nombre</label>
                                <input id="demo-nombre" name="nombre" type="text" autocomplete="name" maxlength="80" required value="{{ old('nombre') }}" {!! $invalido('nombre') !!}>
                                @error('nombre')<p class="campo__error" id="error-nombre">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="demo-restaurante">Nombre del negocio</label>
                                <input id="demo-restaurante" name="restaurante" type="text" autocomplete="organization" maxlength="100" required value="{{ old('restaurante') }}" {!! $invalido('restaurante') !!}>
                                @error('restaurante')<p class="campo__error" id="error-restaurante">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="demo-negocio">Tipo de negocio</label>
                                <select id="demo-negocio" name="negocio" required {!! $invalido('negocio') !!}>
                                    <option value="">Elija una opción</option>
                                    @foreach ($negocios as $opcion)
                                        <option value="{{ $opcion }}" @selected(old('negocio') === $opcion)>{{ $opcion }}</option>
                                    @endforeach
                                </select>
                                @error('negocio')<p class="campo__error" id="error-negocio">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="demo-provincia">Provincia</label>
                                <select id="demo-provincia" name="provincia" required {!! $invalido('provincia') !!}>
                                    <option value="">Elija su provincia</option>
                                    @foreach ($provincias as $opcion)
                                        <option value="{{ $opcion }}" @selected(old('provincia') === $opcion)>{{ $opcion }}</option>
                                    @endforeach
                                </select>
                                @error('provincia')<p class="campo__error" id="error-provincia">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="demo-telefono">Teléfono o WhatsApp</label>
                                <input id="demo-telefono" name="telefono" type="tel" autocomplete="tel" inputmode="tel" maxlength="20" required value="{{ old('telefono') }}" placeholder="8888 8888" {!! $invalido('telefono') !!}>
                                @error('telefono')<p class="campo__error" id="error-telefono">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="demo-correo">Correo <span class="campo__opcional">(opcional)</span></label>
                                <input id="demo-correo" name="correo" type="email" autocomplete="email" maxlength="100" value="{{ old('correo') }}" {!! $invalido('correo') !!}>
                                @error('correo')<p class="campo__error" id="error-correo">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo campo--ancho">
                                <label for="demo-horario">¿Cuándo le queda mejor? <span class="campo__opcional">(opcional)</span></label>
                                <select id="demo-horario" name="horario">
                                    <option value="">Sin preferencia</option>
                                    @foreach ($horarios as $opcion)
                                        <option value="{{ $opcion }}" @selected(old('horario') === $opcion)>{{ $opcion }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="campo campo--ancho">
                                <label for="demo-mensaje">Cuéntenos de su negocio <span class="campo__opcional">(opcional)</span></label>
                                <textarea id="demo-mensaje" name="mensaje" rows="3" maxlength="500" placeholder="Por ejemplo: 12 mesas, 4 meseros, cobramos mucho por SINPE">{{ old('mensaje') }}</textarea>
                            </div>
                            {{-- Campo trampa contra robots: oculto para las personas --}}
                            <div class="campo campo--trampa" aria-hidden="true">
                                <label for="demo-sitio">Sitio web</label>
                                <input id="demo-sitio" name="sitio_web" type="text" tabindex="-1" autocomplete="off">
                            </div>
                            <div class="campo campo--ancho campo--casilla">
                                <input id="demo-acepta" name="acepta" type="checkbox" value="1" required @checked(old('acepta')) {!! $invalido('acepta') !!}>
                                <label for="demo-acepta">Acepto que {{ $marca }} use estos datos solo para contactarme y coordinar la demostración, según el <a href="{{ route('legal.sitio') }}">aviso de privacidad</a>.</label>
                                @error('acepta')<p class="campo__error" id="error-acepta">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <button type="submit" class="boton boton--accion boton--grande boton--ancho">Pedir la demostración</button>
                    </form>
                @endif
            </div>
        </div>
    </section>
@endsection
