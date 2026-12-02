{{-- Consola de la plataforma (desarrollador). Sistema visual de Arqenta (DESIGN.md): blanco y niebla,
     tinta del logo, un solo verde de acción, cifras en Martian Mono. Sin estilos en línea (CSP). --}}
@php
    $operador = auth('plataforma')->user();
    $marca = config('restaurante.marca.nombre') ?: 'Arqenta System';
    // Sin el segundo paso hecho, la consola solo muestra la pantalla para configurarlo
    $enlace = session('enlace');
    $seccionesVisibles = $operador && session(\App\Http\Middleware\VerificarOperador::VERIFICADO);
    $secciones = [
        ['plataforma.inicio', ['plataforma.inicio'], 'layout-dashboard', 'Panel'],
        ['plataforma.empresas.index', ['plataforma.empresas.*', 'plataforma.personal.*'], 'building-store', 'Restaurantes'],
        ['plataforma.usuarios', ['plataforma.usuarios*'], 'users', 'Usuarios'],
        ['plataforma.sesiones', ['plataforma.sesiones*'], 'device-desktop', 'Sesiones'],
        ['plataforma.planes', ['plataforma.planes'], 'stack-2', 'Planes'],
        ['plataforma.contrataciones', ['plataforma.contrataciones'], 'receipt', 'Contrataciones'],
        ['plataforma.auditoria', ['plataforma.auditoria*'], 'history', 'Auditoría'],
        ['plataforma.operadores', ['plataforma.operadores*'], 'shield-lock', 'Operadores'],
    ];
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

    @if ($operador && $seccionesVisibles)
        <header class="cabecera">
            <div class="cabecera__interior">
                <button type="button" class="cabecera__menu" aria-controls="lateral" aria-expanded="false" data-menu>
                    <i class="ti ti-menu-2" aria-hidden="true"></i><span class="solo-lectores">Menú</span>
                </button>
                <a class="cabecera__marca" href="{{ route('plataforma.inicio') }}" aria-label="{{ $marca }}, consola de la plataforma">
                    <img src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="" width="131" height="40">
                    <span class="cabecera__consola">Consola</span>
                </a>

                <form method="GET" action="{{ route('plataforma.buscar') }}" class="cabecera__buscar" role="search">
                    <label class="solo-lectores" for="busqueda-global">Buscar en toda la plataforma</label>
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input id="busqueda-global" type="search" name="q" value="{{ request()->routeIs('plataforma.buscar') ? request('q') : '' }}" placeholder="Restaurante, persona, correo u orden" maxlength="100">
                </form>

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

    <div class="@if ($operador && $seccionesVisibles) armazon @endif">
        @if ($operador && $seccionesVisibles)
            <nav id="lateral" class="lateral" aria-label="Secciones de la consola" data-lateral>
                <ul>
                    @foreach ($secciones as [$ruta, $activa, $icono, $texto])
                        <li><a href="{{ route($ruta) }}" @if (request()->routeIs(...$activa)) aria-current="page" @endif><i class="ti ti-{{ $icono }}" aria-hidden="true"></i><span>{{ $texto }}</span></a></li>
                    @endforeach
                </ul>
            </nav>
        @endif

    <main id="contenido" class="@yield('clase_main', 'pagina')">
        @if ($operador)
            @if (session('success'))
                <p class="aviso aviso--exito" role="status"><i class="ti ti-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></p>
            @endif
            @if ($errors->has('estado'))
                <p class="aviso aviso--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ $errors->first('estado') }}</span></p>
            @endif
            @if (session('error'))
                <p class="aviso aviso--error" role="alert"><i class="ti ti-alert-circle" aria-hidden="true"></i><span>{{ session('error') }}</span></p>
            @endif
            @if (session('enlace'))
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
    </div>

    @if ($operador)
        <dialog id="dialogo-confirmar" class="dialogo" aria-labelledby="dialogo-titulo">
            <form method="dialog">
                <h2 id="dialogo-titulo" data-dialogo-titulo>Confirme la acción</h2>
                <p data-dialogo-mensaje></p>
                <div class="dialogo__acciones">
                    <button type="submit" value="cancelar" class="boton boton--borde" autofocus>Cancelar</button>
                    <button type="submit" value="aceptar" class="boton boton--peligro" data-dialogo-boton>Sí, continuar</button>
                </div>
            </form>
        </dialog>
    @endif

    @stack('scripts')
    <script src="{{ asset('js/plataforma/consola.js') }}?v={{ @filemtime(public_path('js/plataforma/consola.js')) }}"></script>
</body>
</html>
