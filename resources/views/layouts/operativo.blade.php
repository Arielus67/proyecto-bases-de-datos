<!DOCTYPE html>
<html lang="es" dir="ltr" data-color-theme="Blue_Theme" data-layout="vertical" data-card="shadow" class="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ config('app.name') }} - @yield('titulo', 'Inicio')</title>

    <link rel="shortcut icon" href="{{ asset('img/marca/favicon.png') }}">
    @include('layouts.partials.pwa')
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/tabler-icons/tabler-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('src/assets/css/theme.css') }}">

    @stack('css')
</head>

<body class="DEFAULT_THEME bg-white min-h-screen">

    <main class="min-h-screen">
        <div id="main-wrapper" class="flex min-h-screen w-full">

            {{-- MENÚ LATERAL --}}
            @include('layouts.menu')
            <div class="velo-movil" data-cerrar-menu-movil hidden></div>

            {{-- CONTENIDO PRINCIPAL --}}
            <div class="page-wrapper flex-1 min-w-0 flex flex-col justify-between">

                <div>
                    {{-- BARRA SUPERIOR --}}
                    <header class="barra-superior sticky top-0 z-10 bg-white">
                        <div class="barra-superior__interior flex items-center justify-between p-4 px-6">
                            <button type="button" class="barra-superior__menu" data-menu-movil aria-controls="menu-lateral" aria-expanded="false" aria-label="Abrir menú">
                                <i class="ti ti-menu-2" aria-hidden="true"></i>
                            </button>
                            <div class="barra-superior__contexto">
                                <p class="barra-superior__marca">{{ config('app.name') }}</p>
                                <p class="barra-superior__lugar">@yield('area', 'Operación del restaurante')</p>
                            </div>
                            @include('layouts.sesion', ['etiqueta' => 'Panel administrativo'])
                        </div>
                    </header>

                    {{-- CONTENEDOR GENERAL --}}
                    <div class="w-full pt-6 px-6">
                        <div class="w-full">

                            <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
                                <div>
                                    <h1 class="text-2xl font-semibold">
                                        @yield('titulo', 'Título general')
                                    </h1>
                                </div>

                                <div>
                                    @yield('botones')
                                </div>
                            </div>

                            @include('layouts.partials.aviso-plan')

                            <div class="w-full max-w-none">
                                @yield('contenido')
                            </div>

                        </div>
                    </div>
                </div>

                {{-- FOOTER --}}
                <footer class="pie-panel">
                    <span>© {{ date('Y') }} {{ config('app.name') }}</span>
                    <x-marca-sistema />
                </footer>

            </div>
        </div>
    </main>

    <script src="{{ asset('src/assets/js/theme/app.init.js') }}"></script>
    <script src="{{ asset('src/assets/js/theme/app.min.js') }}"></script>
    <script src="{{ asset('src/assets/js/theme.js') }}"></script>

    <script src="{{ asset('vendor/preline/preline.js') }}"></script>

    <script src="{{ asset('js/sondeo.js') }}"></script>
    @stack('scripts')

</body>

</html>
