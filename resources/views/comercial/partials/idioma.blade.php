{{-- Cambio de idioma de las páginas públicas (App\Support\Preferencias) --}}
@php($ingles = \App\Support\Preferencias::ingles())
<a class="enlace-idioma" href="{{ \App\Support\Preferencias::enlace(['idioma' => $ingles ? 'es' : 'en']) }}"
    hreflang="{{ $ingles ? 'es' : 'en' }}" lang="{{ $ingles ? 'es' : 'en' }}" rel="alternate" data-evento="cambiar_idioma">
    <svg class="enlace-idioma__icono" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm0 0c2.5 2.4 3.75 5.4 3.75 9S14.5 18.6 12 21m0-18C9.5 5.4 8.25 8.4 8.25 12S9.5 18.6 12 21M3.6 9h16.8M3.6 15h16.8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
    <span>{{ $ingles ? 'Español' : 'English' }}</span>
</a>
