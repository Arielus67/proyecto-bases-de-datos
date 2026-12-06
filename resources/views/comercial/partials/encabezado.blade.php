{{-- Encabezado de las páginas comerciales («/», soluciones, blog, demostración) --}}
<header class="encabezado" data-encabezado>
    <div class="contenedor encabezado__fila">
        <a class="logo" href="{{ route('inicio') }}" aria-label="{{ __(':marca, inicio', ['marca' => \App\Support\Comercial::marca()]) }}">
            <img class="logo__imagen" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="" width="157" height="48">
        </a>

        <nav class="navegacion" aria-label="{{ __('Secciones') }}">
            <a href="{{ route('inicio') }}#sistema">{{ __('El sistema') }}</a>
            <a href="{{ route('inicio') }}#soluciones">{{ __('Soluciones') }}</a>
            <a href="{{ route('inicio') }}#planes">{{ __('Planes') }}</a>
            <a href="{{ route('blog.indice') }}" @if (request()->routeIs('blog.*')) aria-current="page" @endif>{{ __('Blog') }}</a>
        </nav>

        <div class="encabezado__acciones">
            @include('comercial.partials.idioma')
            @if ($cliente ?? null)
                <a class="enlace-ingresar" href="{{ route('mi-plan') }}">{{ __('Mi plan') }}</a>
            @endif
            <a class="enlace-ingresar" href="{{ route('login') }}">{{ __('Ingresar') }}</a>
            <a class="boton boton--borde boton--compacto encabezado__demo" href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="encabezado">{{ __('Pedir demostración') }}</a>
            <a class="boton boton--accion boton--compacto" href="{{ route('inicio') }}#planes" data-evento="clic_planes" data-ubicacion="encabezado">{{ __('Ver planes') }}</a>
        </div>
    </div>
</header>
