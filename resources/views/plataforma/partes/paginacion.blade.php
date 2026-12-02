{{-- Paginación del servidor: «Mostrando 1–25 de 80» y anterior / siguiente --}}
@if ($p->total() > 0)
    <nav class="paginacion" aria-label="Paginación">
        <span>Mostrando <span class="cifra">{{ $p->firstItem() }}–{{ $p->lastItem() }}</span> de <span class="cifra">{{ $p->total() }}</span></span>
        @if ($p->hasPages())
            <div>
                @if ($p->onFirstPage())
                    <span class="boton boton--borde boton--compacto" aria-disabled="true"><i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior</span>
                @else
                    <a class="boton boton--borde boton--compacto" href="{{ $p->previousPageUrl() }}" rel="prev"><i class="ti ti-chevron-left" aria-hidden="true"></i>Anterior</a>
                @endif
                <span class="paginacion__pagina">Página <span class="cifra">{{ $p->currentPage() }}</span> de <span class="cifra">{{ $p->lastPage() }}</span></span>
                @if ($p->hasMorePages())
                    <a class="boton boton--borde boton--compacto" href="{{ $p->nextPageUrl() }}" rel="next">Siguiente<i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                @else
                    <span class="boton boton--borde boton--compacto" aria-disabled="true">Siguiente<i class="ti ti-chevron-right" aria-hidden="true"></i></span>
                @endif
            </div>
        @endif
    </nav>
@endif
