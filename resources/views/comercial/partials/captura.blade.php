{{-- Captura real del sistema (public/img/sistema, 1440×900) con su explicación --}}
<figure class="captura">
    <div class="ventana-navegador">
        <div class="ventana-navegador__barra" aria-hidden="true"><i></i><i></i><i></i></div>
        <picture>@if ($webp = \App\Support\Seo::webp('img/sistema/' . $imagen . '.jpg'))<source srcset="{{ asset($webp) }}" type="image/webp">@endif<img src="{{ asset('img/sistema/' . $imagen . '.jpg') }}" width="1440" height="900" loading="lazy" decoding="async" alt="{{ __($alt) }}"></picture>
    </div>
    <figcaption>{{ __($leyenda) }}</figcaption>
</figure>
