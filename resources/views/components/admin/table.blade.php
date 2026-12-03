{{-- COMPONENTE: tabla de listado
     Uso: <x-admin.table :headers="['#','Nombre','Acciones']" buscar="Buscar por nombre" :resultados="$items"> filas
          <x-slot:footer>paginación</x-slot:footer> </x-admin.table>
     «buscar» muestra el buscador (busca en el servidor con el parámetro «q», en todas las páginas);
     «resultados» es el paginador, para decir cuántos registros encontró. --}}
@props(['headers' => [], 'buscar' => null, 'resultados' => null])

@php
    $termino = \App\Support\Busqueda::termino(request());
    // Los filtros que ya tenga la página (estado, fecha…) se conservan al buscar
    $otros = collect(request()->query())->except([\App\Support\Busqueda::PARAMETRO, 'page'])
        ->filter(fn ($v) => is_scalar($v) && $v !== '');
    $idBuscador = 'buscar-' . substr(md5(request()->path()), 0, 6);
@endphp

@if ($buscar)
    @once
        @push('css')
            <link rel="stylesheet" href="{{ asset('css/sistema/buscador-tabla.css') }}?v={{ @filemtime(public_path('css/sistema/buscador-tabla.css')) }}">
        @endpush
    @endonce
    <form method="GET" action="{{ url()->current() }}" class="buscador-tabla" role="search">
        @foreach ($otros as $nombre => $valor)
            <input type="hidden" name="{{ $nombre }}" value="{{ $valor }}">
        @endforeach
        <label for="{{ $idBuscador }}" class="sr-only">{{ $buscar }}</label>
        <div class="buscador-tabla__campo">
            <i class="ti ti-search" aria-hidden="true"></i>
            <input type="search" id="{{ $idBuscador }}" name="{{ \App\Support\Busqueda::PARAMETRO }}" value="{{ $termino }}"
                placeholder="{{ $buscar }}" maxlength="100" autocomplete="off" enterkeyhint="search">
        </div>
        <button type="submit" class="buscador-tabla__boton">Buscar</button>
        @if ($termino !== null)
            <a href="{{ url()->current() . ($otros->isNotEmpty() ? '?' . http_build_query($otros->all()) : '') }}" class="buscador-tabla__quitar">
                <i class="ti ti-x" aria-hidden="true"></i> Quitar búsqueda
            </a>
        @endif
    </form>

    @if ($termino !== null && $resultados instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
        <p class="buscador-tabla__resumen" role="status">
            @if ($resultados->total() === 0)
                No encontramos nada con «{{ $termino }}». Revise cómo lo escribió o pruebe con menos palabras.
            @else
                {{ $resultados->total() === 1 ? '1 resultado' : number_format($resultados->total(), 0, ',', ' ') . ' resultados' }} para «{{ $termino }}».
            @endif
        </p>
    @endif
@endif

<div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm text-left">
            {{-- Encabezados --}}
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    @foreach ($headers as $header)
                        <th class="px-4 py-3 font-semibold">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            {{-- Filas --}}
            <tbody>
                {{ $slot }}
            </tbody>
        </table>
    </div>

    {{-- Paginación --}}
    @isset($footer)
        <div class="px-4 py-3 border-t border-gray-100">{{ $footer }}</div>
    @endisset
</div>
