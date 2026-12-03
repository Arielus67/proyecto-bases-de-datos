{{-- Plantilla de un artículo del blog. La vista hija (blog/articulos/<slug>) define
     @section('cuerpo') con el texto (H2/H3) y, opcional, $indice = [[ancla, título], ...]. --}}
@php
    $marca = \App\Support\Comercial::marca();
    $canonica = \App\Support\Seo::ruta('blog.articulo', $slug);
    $fecha = fn ($f) => \Carbon\Carbon::parse($f)->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    $seo = [
        'titulo' => $articulo['titulo_seo'],
        'titulo_social' => $articulo['titulo'],
        'descripcion' => $articulo['descripcion'],
        'canonica' => $canonica,
        'imagen' => $articulo['imagen'],
        'imagen_alt' => $articulo['imagen_alt'],
        'tipo' => 'article',
        'publicado' => $articulo['publicado'],
        'modificado' => $articulo['actualizado'],
        'datos' => [
            [
                '@type' => 'BlogPosting',
                '@id' => $canonica . '#articulo',
                'headline' => $articulo['titulo'],
                'description' => $articulo['descripcion'],
                'url' => $canonica,
                'mainEntityOfPage' => $canonica,
                'image' => \App\Support\Seo::recurso($articulo['imagen']),
                'datePublished' => $articulo['publicado'],
                'dateModified' => $articulo['actualizado'],
                'inLanguage' => 'es-CR',
                'author' => ['@type' => 'Organization', 'name' => config('blog.autor'), 'url' => \App\Support\Seo::url()],
                'publisher' => ['@id' => \App\Support\Seo::url() . '#organizacion'],
                'isPartOf' => ['@id' => \App\Support\Seo::ruta('blog.indice') . '#blog'],
            ],
            \App\Support\Seo::migas([['Blog', \App\Support\Seo::ruta('blog.indice')], [$articulo['titulo'], $canonica]]),
        ],
    ];
    $solucionesArticulo = collect($articulo['soluciones'] ?? [])->mapWithKeys(fn ($c) => [$c => config("soluciones.paginas.{$c}")])->filter();
@endphp
@extends('layouts.comercial')

@section('precargas')
    @if ($webp = \App\Support\Seo::webp($articulo['imagen']))
        <link rel="preload" href="{{ asset($webp) }}" as="image" type="image/webp" fetchpriority="high">
    @else
        <link rel="preload" href="{{ asset($articulo['imagen']) }}" as="image" fetchpriority="high">
    @endif
@endsection

@section('contenido')
    <nav class="migas" aria-label="Ruta de navegación">
        <ol class="contenedor">
            <li><a href="{{ route('inicio') }}">Inicio</a></li>
            <li><a href="{{ route('blog.indice') }}">Blog</a></li>
            <li aria-current="page">{{ $articulo['titulo'] }}</li>
        </ol>
    </nav>

    <article class="articulo" aria-labelledby="articulo-titulo">
        <header class="articulo__cabecera contenedor">
            <h1 id="articulo-titulo">{{ $articulo['titulo'] }}</h1>
            <p class="articulo__entrada">{{ $articulo['resumen'] }}</p>
            <p class="articulo__meta">
                {{ config('blog.autor') }} ·
                <time datetime="{{ $articulo['publicado'] }}">{{ $fecha($articulo['publicado']) }}</time>
                @if ($articulo['actualizado'] !== $articulo['publicado'])
                    · actualizado el <time datetime="{{ $articulo['actualizado'] }}">{{ $fecha($articulo['actualizado']) }}</time>
                @endif
                · {{ $articulo['lectura'] }} min de lectura
            </p>
        </header>

        <figure class="articulo__imagen contenedor">
            <div class="ventana-navegador">
                <div class="ventana-navegador__barra" aria-hidden="true"><i></i><i></i><i></i></div>
                <picture>@if ($webp = \App\Support\Seo::webp($articulo['imagen']))<source srcset="{{ asset($webp) }}" type="image/webp">@endif<img src="{{ asset($articulo['imagen']) }}" width="1440" height="900" fetchpriority="high" alt="{{ $articulo['imagen_alt'] }}"></picture>
            </div>
        </figure>

        <div class="articulo__cuerpo contenedor">
            @if (! empty($indice))
                <nav class="articulo__indice" aria-labelledby="indice-titulo">
                    <h2 id="indice-titulo">En esta guía</h2>
                    <ol>
                        @foreach ($indice as [$ancla, $tituloIndice])
                            <li><a href="#{{ $ancla }}">{{ $tituloIndice }}</a></li>
                        @endforeach
                    </ol>
                </nav>
            @endif

            @yield('cuerpo')

            <aside class="articulo__llamado" aria-labelledby="llamado-titulo">
                <h2 id="llamado-titulo">¿Quiere hacerlo con un sistema?</h2>
                <p>{{ $marca }} conecta los pedidos, la cocina, la caja y el inventario de su restaurante. Le enseñamos cómo funciona con un restaurante de prueba.</p>
                <div class="articulo__llamado-acciones">
                    <a class="boton boton--accion" href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="articulo">Pedir una demostración</a>
                    <a class="boton boton--borde" href="{{ route('inicio') }}#planes" data-evento="clic_planes" data-ubicacion="articulo">Ver planes y precios</a>
                </div>
            </aside>
        </div>
    </article>

    <section class="seccion seccion--niebla" aria-labelledby="relacionadas-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="relacionadas-titulo">Siga leyendo</h2>
            </header>
            <ul class="soluciones">
                @foreach ($solucionesArticulo as $claveSolucion => $solucion)
                    <li class="solucion-tarjeta">
                        <span class="solucion-tarjeta__icono">@include('inicio.icono', ['n' => $solucion['icono']])</span>
                        <h3><a href="{{ route('soluciones.' . $claveSolucion) }}">{{ $solucion['menu'] }}</a></h3>
                        <p>{{ $solucion['resumen'] }}</p>
                    </li>
                @endforeach
                @foreach ($otros as $slugOtro => $otro)
                    <li class="solucion-tarjeta solucion-tarjeta--articulo">
                        <span class="solucion-tarjeta__etiqueta">Guía</span>
                        <h3><a href="{{ route('blog.articulo', $slugOtro) }}">{{ $otro['titulo'] }}</a></h3>
                        <p>{{ $otro['resumen'] }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endsection
