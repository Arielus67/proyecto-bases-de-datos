{{-- Plantilla de una página de soluciones. La vista hija (soluciones/<clave>) define:
     @section('introduccion')  párrafo bajo el H1
     @section('cuerpo')        secciones de contenido
     $preguntas = [[pregunta, respuesta], ...]   (en el bloque PHP inicial, antes de las secciones)
     $mensajeWhatsapp          texto con que se abre WhatsApp --}}
@php
    $marca = \App\Support\Comercial::marca();
    $canonica = \App\Support\Seo::ruta('soluciones.' . $clave);
    $seo = [
        'titulo' => $pagina['titulo'],
        'descripcion' => $pagina['descripcion'],
        'canonica' => $canonica,
        'imagen' => $pagina['imagen'],
        'imagen_alt' => $pagina['imagen_alt'],
        'datos' => [
            [
                '@type' => 'WebPage',
                '@id' => $canonica . '#pagina',
                'url' => $canonica,
                'name' => __($pagina['titulo']),
                'description' => __($pagina['descripcion']),
                'inLanguage' => \App\Support\Preferencias::ingles() ? 'en' : 'es-CR',
                'isPartOf' => ['@id' => \App\Support\Seo::url() . '#sitio'],
                'primaryImageOfPage' => \App\Support\Seo::recurso($pagina['imagen']),
                'about' => ['@type' => 'SoftwareApplication', 'name' => $marca, 'url' => \App\Support\Seo::url(), 'applicationCategory' => 'BusinessApplication'],
            ],
            \App\Support\Seo::migas([[__($pagina['menu']), $canonica]]),
        ],
    ];
    $waSolucion = \App\Support\Comercial::enlaceWhatsapp($mensajeWhatsapp ?? __("¡Hola, equipo de :marca! 👋\nVi la página de *:pagina* y quiero saber más.", ['marca' => $marca, 'pagina' => __($pagina['menu'])]));
    $relacionadas = collect($pagina['relacionadas'])->mapWithKeys(fn ($c) => [$c => config("soluciones.paginas.{$c}")])->filter();
    $articulosRelacionados = collect($pagina['articulos'] ?? [])->mapWithKeys(fn ($s) => [$s => config("blog.articulos.{$s}")])->filter();
@endphp
@extends('layouts.comercial')

@section('precargas')
    @if ($webp = \App\Support\Seo::webp($pagina['imagen']))
        <link rel="preload" href="{{ asset($webp) }}" as="image" type="image/webp" fetchpriority="high">
    @else
        <link rel="preload" href="{{ asset($pagina['imagen']) }}" as="image" fetchpriority="high">
    @endif
@endsection

@section('contenido')
    <nav class="migas" aria-label="{{ __('Ruta de navegación') }}">
        <ol class="contenedor">
            <li><a href="{{ route('inicio') }}">{{ __('Inicio') }}</a></li>
            <li aria-current="page">{{ __($pagina['menu']) }}</li>
        </ol>
    </nav>

    <section class="heroe heroe--solucion" aria-labelledby="titulo-pagina">
        <div class="contenedor heroe__texto">
            <h1 id="titulo-pagina">{{ __($pagina['h1']) }}</h1>
            <div class="heroe__bajada">@yield('introduccion')</div>
            <div class="heroe__acciones">
                <a class="boton boton--accion boton--grande" href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="heroe">{{ __('Pedir una demostración') }}</a>
                @if ($waSolucion)
                    <a class="boton boton--borde boton--grande" href="{{ $waSolucion }}" target="_blank" rel="noopener" data-ubicacion="heroe">
                        @include('inicio.icono', ['n' => 'whatsapp']) {{ __('Escribir por WhatsApp') }}<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span>
                    </a>
                @endif
            </div>
            @yield('aviso')
        </div>

        <div class="contenedor heroe__producto">
            <figure class="ventana-navegador ventana-navegador--heroe">
                <div class="ventana-navegador__barra" aria-hidden="true"><i></i><i></i><i></i></div>
                <picture>@if ($webp = \App\Support\Seo::webp($pagina['imagen']))<source srcset="{{ asset($webp) }}" type="image/webp">@endif<img src="{{ asset($pagina['imagen']) }}" width="1440" height="900" fetchpriority="high" alt="{{ __($pagina['imagen_alt']) }}"></picture>
            </figure>
        </div>
    </section>

    @yield('cuerpo')

    @if (! empty($preguntas))
        <section class="seccion" aria-labelledby="preguntas-titulo">
            <div class="contenedor preguntas__rejilla">
                <header class="seccion__cabecera">
                    <h2 id="preguntas-titulo">{{ __('Preguntas frecuentes') }}</h2>
                    <p>{{ __('¿Le queda otra duda?') }} <a href="{{ route('inicio') }}#preguntas">{{ __('Vea las preguntas sobre planes y precios') }}</a> {{ __('o escríbanos.') }}</p>
                </header>
                <div class="preguntas">
                    @foreach ($preguntas as [$pregunta, $respuesta])
                        <details class="pregunta">
                            <summary>{{ __($pregunta) }} @include('inicio.icono', ['n' => 'mas', 'clase' => 'pregunta__signo'])</summary>
                            <p>{{ __($respuesta) }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="seccion seccion--niebla" aria-labelledby="relacionadas-titulo">
        <div class="contenedor">
            <header class="seccion__cabecera">
                <h2 id="relacionadas-titulo">{{ __('Siga leyendo') }}</h2>
            </header>
            <ul class="soluciones">
                @foreach ($relacionadas as $claveRelacionada => $relacionada)
                    <li class="solucion-tarjeta">
                        <span class="solucion-tarjeta__icono">@include('inicio.icono', ['n' => $relacionada['icono']])</span>
                        <h3><a href="{{ route('soluciones.' . $claveRelacionada) }}">{{ __($relacionada['menu']) }}</a></h3>
                        <p>{{ __($relacionada['resumen']) }}</p>
                    </li>
                @endforeach
                @foreach ($articulosRelacionados as $slugRelacionado => $articuloRelacionado)
                    <li class="solucion-tarjeta solucion-tarjeta--articulo">
                        <span class="solucion-tarjeta__etiqueta">{{ __('Guía') }}</span>
                        <h3><a href="{{ route('blog.articulo', $slugRelacionado) }}">{{ $articuloRelacionado['titulo'] }}</a></h3>
                        <p>{{ $articuloRelacionado['resumen'] }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    @include('comercial.partials.cierre', ['mensajeWhatsapp' => $mensajeWhatsapp ?? null])
@endsection
