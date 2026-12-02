{{-- Consola de la plataforma (desarrollador). Sistema visual de Arqenta (DESIGN.md): blanco y niebla,
     tinta del logo, un solo verde de acción, cifras en Martian Mono. Sin estilos en línea (CSP). --}}
@php
    $operador = auth('plataforma')->user();
    $marca = config('restaurante.marca.nombre') ?: 'Arqenta System';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titulo') · Consola · {{ $marca }}</title>
    <link rel="icon" href="{{ asset('img/marca/arqenta-favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/tabler-icons/tabler-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/plataforma/consola.css') }}?v={{ @filemtime(public_path('css/plataforma/consola.css')) }}">
</head>
<body class="consola">
    <a class="saltar" href="#contenido">Saltar al contenido</a>

    @if ($operador)
        <header class="cabecera">
            <div class="cabecera__interior">
                <a class="cabecera__marca" href="{{ route('plataforma.inicio') }}" aria-label="{{ $marca }}, consola de la plataforma">
                    <img src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="" width="131" height="40">
                    <span class="cabecera__consola">Consola</span>
                </a>

                <nav class="cabecera__nav" aria-label="Secciones de la consola">
                    <a href="{{ route('plataforma.inicio') }}" @if (request()->routeIs('plataforma.inicio', 'plataforma.empresas.*')) aria-current="page" @endif>Restaurantes</a>
                    <a href="{{ route('plataforma.contrataciones') }}" @if (request()->routeIs('plataforma.contrataciones')) aria-current="page" @endif>Contrataciones</a>
                </nav>

                <div class="cabecera__cuenta">
                    <span class="cabecera__operador" title="{{ $operador->correo }}">{{ $operador->nombre }}</span>
                    <form method="POST" action="{{ route('plataforma.salir') }}">
                        @csrf
                        <button type="submit" class="boton boton--borde boton--compacto">Salir</button>
                    </form>
                </div>
            </div>
        </header>
    @endif

    <main id="contenido" class="@yield('clase_main', 'pagina')">
        @if ($operador)
            @if (session('success'))
                <p class="aviso aviso--exito" role="status"><i class="ti ti-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></p>
            @endif
            @if (session('error'))
                <p class="aviso aviso--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ session('error') }}</span></p>
            @endif
            @if (session('enlace'))
                @php($enlace = session('enlace'))
                <section class="enlace-generado" aria-labelledby="enlace-titulo">
                    <h2 id="enlace-titulo">{{ $enlace['titulo'] }}</h2>
                    @if ($enlace['url'])
                        <p>Envíelo a <strong>{{ $enlace['correo'] }}</strong>. Sirve una sola vez y vence en {{ config('restaurante.multiempresa.dias_enlace_bienvenida', 7) }} días.</p>
                        <div class="enlace-generado__fila">
                            <label class="solo-lectores" for="enlace-url">Enlace</label>
                            <input id="enlace-url" type="text" readonly value="{{ $enlace['url'] }}" data-copiable>
                            <button type="button" class="boton boton--accion" data-copiar="enlace-url"><i class="ti ti-copy" aria-hidden="true"></i><span>Copiar</span></button>
                        </div>
                    @else
                        <p>No se pudo generar el enlace. Use «Enlace de contraseña» en la fila de la persona.</p>
                    @endif
                </section>
            @endif
        @endif

        @yield('contenido')
    </main>

    @if ($operador)
        <dialog id="dialogo-confirmar" class="dialogo" aria-labelledby="dialogo-titulo">
            <form method="dialog">
                <h2 id="dialogo-titulo">Confirme la acción</h2>
                <p data-dialogo-mensaje></p>
                <div class="dialogo__acciones">
                    <button type="submit" value="cancelar" class="boton boton--borde" autofocus>Cancelar</button>
                    <button type="submit" value="aceptar" class="boton boton--peligro">Sí, continuar</button>
                </div>
            </form>
        </dialog>
    @endif

    <script src="{{ asset('js/plataforma/consola.js') }}?v={{ @filemtime(public_path('js/plataforma/consola.js')) }}"></script>
</body>
</html>
