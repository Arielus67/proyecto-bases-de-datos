{{--
    Páginas de error propias: nunca muestran trazas, rutas, consultas ni datos internos.

    Uso desde cada página (errors/404.blade.php, …):
        @include('errors.plantilla', [
            'codigo' => 404,
            'tono' => 'info',                 // info | aviso | peligro
            'ilustracion' => 'plato',         // ver errors/ilustracion.blade.php
            'titulo' => '…', 'mensaje' => '…',
            'sugerencias' => ['…'],           // opcional
            'principal' => 'inicio',          // inicio | login | reintentar
            'reintentarEn' => 30,             // opcional: cuenta regresiva (segundos)
            'recargarSolo' => true,           // opcional: recarga al terminar la cuenta
        ])

    Debe funcionar aunque la base de datos esté caída (error 500): todo lo que consulta datos va
    protegido y tiene un valor por defecto.
--}}
@php
    $tono = $tono ?? 'info';
    $sugerencias = $sugerencias ?? [];
    $principal = $principal ?? 'inicio';

    try {
        $restaurante = \App\Support\Empresa::nombre();
        $logo = \App\Support\Empresa::logoUrl();
    } catch (\Throwable) {
        $restaurante = config('app.name');
        $logo = null;
    }

    try {
        $conSesion = auth()->check();
    } catch (\Throwable) {
        $conSesion = false;
    }

    // «Volver atrás» solo si se llegó desde otra página de este mismo sitio
    $anterior = url()->previous();
    $actual = url()->current();
    $volver = $anterior && $anterior !== $actual && str_starts_with($anterior, url('/')) && $principal !== 'recargar' ? $anterior : null;

    $acciones = match ($principal) {
        'login' => [['texto' => 'Iniciar sesión', 'url' => route('login'), 'icono' => 'ti-login-2']],
        'reintentar' => [['texto' => 'Intentar de nuevo', 'url' => $actual, 'icono' => 'ti-refresh', 'reintentar' => true]],
        'recargar' => [['texto' => 'Intentar de nuevo', 'url' => route('login'), 'icono' => 'ti-refresh', 'recargar' => true]],
        default => [['texto' => $conSesion ? 'Ir a mi panel' : 'Ir al inicio', 'url' => route('inicio'), 'icono' => 'ti-home']],
    };
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#234C3B">
    <title>{{ $titulo }} · {{ $restaurante }}</title>
    <link rel="shortcut icon" href="{{ asset('img/marca/favicon.png') }}">
    @include('layouts.partials.pwa')
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/tabler-icons/tabler-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/paginas/error.css') }}?v={{ @filemtime(public_path('css/paginas/error.css')) }}">
    @isset($reintentarEn)
        <script src="{{ asset('js/paginas/error.js') }}?v={{ @filemtime(public_path('js/paginas/error.js')) }}" defer></script>
    @endisset
</head>

<body class="pagina-error pagina-error--{{ $tono }}">
    <header class="pagina-error__encabezado">
        <a class="pagina-error__marca" href="{{ route('inicio') }}">
            @if ($logo)
                <img src="{{ $logo }}" alt="" width="40" height="40">
            @else
                <img src="{{ asset('img/marca/emblema.svg') }}" alt="" width="40" height="40">
            @endif
            <span>{{ $restaurante }}</span>
        </a>
    </header>

    <main class="pagina-error__principal">
        <article class="tarjeta-error" aria-labelledby="error-titulo">
            <div class="tarjeta-error__ilustracion">
                @include('errors.ilustracion', ['nombre' => $ilustracion ?? 'alerta'])
            </div>

            <p class="tarjeta-error__codigo">
                <span class="tarjeta-error__punto" aria-hidden="true"></span>
                {{ $etiqueta ?? 'Error ' . $codigo }}
            </p>
            <h1 id="error-titulo">{{ $titulo }}</h1>
            <p class="tarjeta-error__mensaje">{{ $mensaje }}</p>

            @if ($sugerencias)
                <div class="tarjeta-error__sugerencias">
                    <h2>Puede intentar lo siguiente</h2>
                    <ul>
                        @foreach ($sugerencias as $sugerencia)
                            <li><i class="ti ti-point-filled" aria-hidden="true"></i><span>{{ $sugerencia }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @isset($reintentarEn)
                <p class="tarjeta-error__espera" data-cuenta-regresiva="{{ (int) $reintentarEn }}" data-recargar="{{ ! empty($recargarSolo) ? '1' : '0' }}">
                    <i class="ti ti-clock-hour-4" aria-hidden="true"></i>
                    <span>Podrá intentarlo de nuevo en <strong data-segundos>{{ (int) $reintentarEn }}</strong> segundos.</span>
                </p>
            @endisset

            <div class="tarjeta-error__acciones">
                @foreach ($acciones as $accion)
                    <a class="boton-error boton-error--principal" href="{{ $accion['url'] }}" @if (! empty($accion['recargar'])) data-recargar-pagina @endif @if (! empty($accion['reintentar']) && isset($reintentarEn)) data-reintentar aria-disabled="true" tabindex="-1" @endif>
                        <i class="ti {{ $accion['icono'] }}" aria-hidden="true"></i> {{ $accion['texto'] }}
                    </a>
                @endforeach
                @if ($volver)
                    <a class="boton-error" href="{{ $volver }}">
                        <i class="ti ti-arrow-left" aria-hidden="true"></i> Volver a la página anterior
                    </a>
                @endif
                @if ($principal !== 'login' && ! $conSesion && in_array((int) $codigo, [401, 403], true))
                    <a class="boton-error" href="{{ route('login') }}">
                        <i class="ti ti-login-2" aria-hidden="true"></i> Iniciar sesión
                    </a>
                @endif
            </div>
        </article>
    </main>

    <footer class="pagina-error__pie">
        <span>{{ $restaurante }}</span>
        @if (config('restaurante.marca.nombre'))
            <span aria-hidden="true">·</span>
            <span>Hecho con {{ config('restaurante.marca.nombre') }}</span>
        @endif
    </footer>
</body>

</html>
