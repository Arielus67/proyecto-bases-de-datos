{{-- COMPONENTE: etiqueta de color (estados). Colores: green, red, yellow, blue, gray --}}
@props(['color' => 'gray'])

@php
    $clases = [
        'green'  => 'bg-green-100 text-green-700',
        'red'    => 'bg-red-100 text-red-700',
        'yellow' => 'bg-yellow-100 text-yellow-700',
        'blue'   => 'bg-blue-100 text-blue-700',
        'gray'   => 'bg-gray-100 text-gray-600',
    ][$color] ?? 'bg-gray-100 text-gray-600';
@endphp

@php
    // Los códigos de la base (EN_PREPARACION, FACTURADO...) se muestran como texto legible
    $texto = trim((string) $slot);
    if (preg_match('/^[A-Z_]+$/', $texto)) {
        $texto = [
            'EN_PREPARACION' => 'En preparación',
            'INSERT' => 'Alta',
            'UPDATE' => 'Cambio',
            'DELETE' => 'Baja',
        ][$texto] ?? str_replace('_', ' ', $texto);
        $texto = mb_strtoupper(mb_substr($texto, 0, 1)) . mb_strtolower(mb_substr($texto, 1));
    }
@endphp

<span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $clases }}"><span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $texto }}</span>
