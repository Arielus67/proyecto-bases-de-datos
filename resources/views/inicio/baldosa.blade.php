{{-- Banda de baldosa hidráulica dibujada a compás: nivel 1 solo trazo, 2 con pigmento, 3 con pigmento y nodo ocre. Decorativa. --}}
@php($nivel = $nivel ?? 1)
<svg class="baldosa baldosa--{{ $nivel }} {{ $clase ?? '' }}" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid slice">
    <defs>
        <pattern id="baldosa-{{ $id }}" width="40" height="40" patternUnits="userSpaceOnUse">
            <rect class="baldosa__fondo" width="40" height="40"/>
            <g class="baldosa__petalos">
                <path d="M0 0H20A20 20 0 0 1 0 20Z"/>
                <path d="M40 0V20A20 20 0 0 1 20 0Z"/>
                <path d="M40 40H20A20 20 0 0 1 40 20Z"/>
                <path d="M0 40V20A20 20 0 0 1 20 40Z"/>
            </g>
            <path class="baldosa__rombo" d="M20 11 29 20 20 29 11 20Z"/>
            <circle class="baldosa__nodo" cx="20" cy="20" r="3"/>
            <rect class="baldosa__junta" x=".5" y=".5" width="39" height="39"/>
        </pattern>
    </defs>
    <rect width="100%" height="100%" fill="url(#baldosa-{{ $id }})"/>
</svg>
