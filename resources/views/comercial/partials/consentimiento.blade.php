{{-- Aviso de cookies de analítica: solo existe si hay Google Analytics configurado. La analítica
     no se carga hasta que la persona acepta (js/paginas/analitica.js). --}}
@if (\App\Support\Seo::ga4())
    <div class="consentimiento" data-consentimiento role="region" aria-label="Aviso de cookies" hidden>
        <p>Usamos cookies de Google Analytics para saber qué páginas sirven y mejorar el sitio. No las cargamos si no las acepta. <a href="{{ route('legal.sitio') }}#cookies">Más información</a></p>
        <div class="consentimiento__acciones">
            <button type="button" class="boton boton--borde boton--compacto" data-consentimiento-respuesta="no">Rechazar</button>
            <button type="button" class="boton boton--accion boton--compacto" data-consentimiento-respuesta="si">Aceptar</button>
        </div>
    </div>
@endif
