@php
    $marca = \App\Support\Comercial::marca();
    $canonica = \App\Support\Seo::ruta('blog.indice');
    $seo = [
        'titulo' => 'Blog: guías para administrar su restaurante | ' . $marca,
        'descripcion' => 'Guías prácticas para dueños de restaurantes, sodas y cafeterías en Costa Rica: inventario, cocina, caja, costos y cómo elegir un sistema.',
        'canonica' => $canonica,
        'datos' => [
            [
                '@type' => 'Blog',
                '@id' => $canonica . '#blog',
                'name' => 'Blog de ' . $marca,
                'url' => $canonica,
                'inLanguage' => 'es-CR',
                'publisher' => ['@id' => \App\Support\Seo::url() . '#organizacion'],
                'blogPost' => collect($articulos)->map(fn ($a, $slug) => [
                    '@type' => 'BlogPosting',
                    'headline' => $a['titulo'],
                    'url' => \App\Support\Seo::ruta('blog.articulo', $slug),
                    'datePublished' => $a['publicado'],
                ])->values()->all(),
            ],
            \App\Support\Seo::migas([['Blog', $canonica]]),
        ],
    ];
@endphp
@extends('layouts.comercial')

@section('contenido')
    <nav class="migas" aria-label="Ruta de navegación">
        <ol class="contenedor">
            <li><a href="{{ route('inicio') }}">Inicio</a></li>
            <li aria-current="page">Blog</li>
        </ol>
    </nav>

    <section class="seccion seccion--blog" aria-labelledby="blog-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h1 id="blog-titulo" class="titulo-pagina">Guías para administrar su restaurante</h1>
                <p>Lo que aprendimos de restaurantes, sodas y cafeterías de Costa Rica, escrito para usarlo en su negocio aunque todavía no use un sistema.</p>
            </header>

            <ul class="tarjetas-blog">
                @foreach ($articulos as $slug => $articulo)
                    <li class="tarjeta-blog">
                        <a class="tarjeta-blog__imagen" href="{{ route('blog.articulo', $slug) }}" tabindex="-1" aria-hidden="true">
                            <picture>@if ($webp = \App\Support\Seo::webp($articulo['imagen']))<source srcset="{{ asset($webp) }}" type="image/webp">@endif<img src="{{ asset($articulo['imagen']) }}" width="1440" height="900" loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async" alt=""></picture>
                        </a>
                        <div class="tarjeta-blog__cuerpo">
                            <p class="tarjeta-blog__meta">
                                <time datetime="{{ $articulo['publicado'] }}">{{ \Carbon\Carbon::parse($articulo['publicado'])->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}</time>
                                · {{ $articulo['lectura'] }} min de lectura
                            </p>
                            <h2><a href="{{ route('blog.articulo', $slug) }}">{{ $articulo['titulo'] }}</a></h2>
                            <p>{{ $articulo['resumen'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    @include('comercial.partials.cierre', [
        'tituloCierre' => '¿Quiere verlo en su restaurante?',
        'textoCierre' => 'Le enseñamos el sistema con un restaurante de prueba y resolvemos sus dudas, sin compromiso.',
    ])
@endsection
