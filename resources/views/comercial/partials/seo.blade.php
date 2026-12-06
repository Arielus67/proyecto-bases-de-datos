{{-- Metadatos para buscadores y redes de una página comercial.
     $seo = [
        'titulo' => 'Título completo (≈ 60 caracteres)', 'descripcion' => '≈ 150 caracteres',
        'canonica' => Seo::url('/ruta'), 'imagen' => 'img/sistema/salon.jpg', 'imagen_alt' => '...',
        'tipo' => 'website' | 'article', 'publicado' => '2026-12-03', 'modificado' => '2026-12-03',
        'datos' => [nodos de schema.org], 'robots' => 'index, follow',
     ] --}}
@php
    $seoIngles = \App\Support\Preferencias::ingles();
    $seoImagen = $seo['imagen'] ?? config('seo.imagen');
    [$seoAncho, $seoAlto] = @getimagesize(public_path($seoImagen)) ?: [null, null];
    $seoDatos = [
        '@context' => 'https://schema.org',
        '@graph' => [...\App\Support\Seo::organizacion(), ...($seo['datos'] ?? [])],
    ];
@endphp
<title>{{ __($seo['titulo']) }}</title>
<meta name="description" content="{{ __($seo['descripcion']) }}">
<meta name="robots" content="{{ $seo['robots'] ?? 'index, follow, max-image-preview:large' }}">
<link rel="canonical" href="{{ $seo['canonica'] }}">
<link rel="alternate" hreflang="es-CR" href="{{ $seo['canonica'] }}">
<link rel="alternate" hreflang="en" href="{{ $seo['canonica'] }}?idioma=en">
<link rel="alternate" hreflang="x-default" href="{{ $seo['canonica'] }}">
@if (filled(config('seo.verificacion')) && $seo['canonica'] === \App\Support\Seo::url())
    <meta name="google-site-verification" content="{{ config('seo.verificacion') }}">
@endif
<meta property="og:type" content="{{ $seo['tipo'] ?? 'website' }}">
<meta property="og:site_name" content="{{ \App\Support\Comercial::marca() }}">
<meta property="og:locale" content="{{ $seoIngles ? 'en_US' : config('seo.locale') }}">
<meta property="og:url" content="{{ $seo['canonica'] }}">
<meta property="og:title" content="{{ __($seo['titulo_social'] ?? $seo['titulo']) }}">
<meta property="og:description" content="{{ __($seo['descripcion']) }}">
<meta property="og:image" content="{{ \App\Support\Seo::recurso($seoImagen) }}">
@if ($seoAncho)
<meta property="og:image:width" content="{{ $seoAncho }}">
<meta property="og:image:height" content="{{ $seoAlto }}">
@endif
<meta property="og:image:alt" content="{{ __($seo['imagen_alt'] ?? __('Pantalla de :marca', ['marca' => \App\Support\Comercial::marca()])) }}">
@if (($seo['tipo'] ?? 'website') === 'article')
    <meta property="article:published_time" content="{{ $seo['publicado'] }}">
    <meta property="article:modified_time" content="{{ $seo['modificado'] ?? $seo['publicado'] }}">
@endif
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ __($seo['titulo_social'] ?? $seo['titulo']) }}">
<meta name="twitter:description" content="{{ __($seo['descripcion']) }}">
<meta name="twitter:image" content="{{ \App\Support\Seo::recurso($seoImagen) }}">
@if ($ga4 = \App\Support\Seo::ga4())
    <meta name="analitica-ga4" content="{{ $ga4 }}">
@endif
<script type="application/ld+json">@json($seoDatos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
