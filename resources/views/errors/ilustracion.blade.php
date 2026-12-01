{{-- Ilustraciones de las páginas de error (decorativas: el título ya dice qué pasó) --}}
<svg class="ilustracion" viewBox="0 0 200 160" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
    <ellipse class="ilustracion__sombra" cx="100" cy="146" rx="70" ry="8" />
    @switch($nombre)
        @case('plato')
            {{-- 404: plato vacío con cubiertos y signo de pregunta --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <circle class="ilustracion__linea" cx="100" cy="82" r="40" />
            <path class="ilustracion__linea" d="M38 42v30a8 8 0 0 0 8 8v52M30 42v26M46 42v26" />
            <path class="ilustracion__linea" d="M162 42c-8 6-10 22-10 34h10v56" />
            <path class="ilustracion__acento" d="M90 72a10 10 0 1 1 14 9c-3 1.5-4 4-4 7" />
            <circle class="ilustracion__punto" cx="100" cy="100" r="3.5" />
        @break
        @case('candado')
            {{-- 403: candado --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <path class="ilustracion__linea" d="M76 72V58a24 24 0 0 1 48 0v14" />
            <rect class="ilustracion__linea ilustracion__relleno" x="64" y="72" width="72" height="56" rx="12" />
            <circle class="ilustracion__punto" cx="100" cy="96" r="7" />
            <path class="ilustracion__acento" d="M100 102v12" />
        @break
        @case('llave')
            {{-- 401: llave --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <circle class="ilustracion__linea ilustracion__relleno" cx="78" cy="70" r="20" />
            <circle class="ilustracion__punto" cx="78" cy="70" r="6" />
            <path class="ilustracion__linea" d="M92 84l40 40M118 110l10-10M126 118l8-8" />
        @break
        @case('reloj')
            {{-- 419: reloj --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <circle class="ilustracion__linea ilustracion__relleno" cx="100" cy="82" r="40" />
            <path class="ilustracion__acento" d="M100 58v24l16 10" />
            <path class="ilustracion__linea" d="M84 30h32M100 30v12" />
        @break
        @case('arena')
            {{-- 429: reloj de arena --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <path class="ilustracion__linea" d="M70 34h60M70 130h60" />
            <path class="ilustracion__linea ilustracion__relleno" d="M78 34c0 26 44 30 44 48s-44 22-44 48h44c0-26-44-30-44-48s44-22 44-48z" />
            <path class="ilustracion__acento" d="M92 120h16M100 90v14" />
        @break
        @case('olla')
            {{-- 500: olla con vapor --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <path class="ilustracion__acento" d="M82 52c-6-8 6-12 0-20M100 50c-6-8 6-12 0-20M118 52c-6-8 6-12 0-20" />
            <path class="ilustracion__linea ilustracion__relleno" d="M62 70h76v34a22 22 0 0 1-22 22H84a22 22 0 0 1-22-22z" />
            <path class="ilustracion__linea" d="M54 70h92M62 80H48M138 80h14" />
        @break
        @case('herramientas')
            {{-- 503: llave inglesa y destornillador --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <path class="ilustracion__linea ilustracion__relleno" d="M120 40a20 20 0 0 0-26 26l-34 34a8 8 0 0 0 12 12l34-34a20 20 0 0 0 26-26l-12 12-10-2-2-10z" />
            <path class="ilustracion__acento" d="M70 50l40 40M64 44l12 12" />
        @break
        @case('caja')
            {{-- 413: archivo demasiado grande --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <path class="ilustracion__linea ilustracion__relleno" d="M70 30h44l22 22v76a6 6 0 0 1-6 6H70a6 6 0 0 1-6-6V36a6 6 0 0 1 6-6z" />
            <path class="ilustracion__linea" d="M114 30v22h22" />
            <path class="ilustracion__acento" d="M100 70v36M86 92l14 14 14-14" />
        @break
        @default
            {{-- Genérica: señal de alerta --}}
            <circle class="ilustracion__fondo" cx="100" cy="82" r="56" />
            <path class="ilustracion__linea ilustracion__relleno" d="M100 34l46 80H54z" />
            <path class="ilustracion__acento" d="M100 64v26" />
            <circle class="ilustracion__punto" cx="100" cy="102" r="4" />
    @endswitch
</svg>
