{{-- Ubicación en cascada: país → provincia → cantón → distrito.
     Para países con división cargada (Costa Rica) se usan listas; para los demás, campos de texto.
     Se guarda el NOMBRE de cada nivel; el código va en data-codigo para pedir el nivel siguiente. --}}
@php
    $campos = ['provincia' => [$listaProvincias, 0], 'canton' => [$listaCantones, 1], 'distrito' => [$listaDistritos, 2]];
@endphp

<div class="ubicacion empresa-ancho" data-ubicacion data-api="{{ url('api/ubicaciones') }}">
    <div class="ubicacion__campo">
        <label for="pais" class="block text-sm font-medium mb-1">País <span class="text-red-500">*</span></label>
        <select id="pais" name="pais" required data-pais
                class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:outline-none">
            {{-- Países donde opera el sistema: cambiar el país cambia la moneda y las formas de pago --}}
            @foreach (\App\Support\Pais::lista() as $codigo => $datosPais)
                <option value="{{ $codigo }}" @selected($pais === $codigo)>{{ $datosPais['nombre'] }} ({{ $datosPais['simbolo'] }} {{ $datosPais['nombre_moneda'] }})</option>
            @endforeach
        </select>
        @error('pais')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
    </div>

    @foreach ($campos as $campo => [$lista, $i])
        @php($actual = $valor($campo))
        <div class="ubicacion__campo" data-nivel="{{ $campo }}">
            <label for="{{ $campo }}" id="{{ $campo }}_etiqueta" class="block text-sm font-medium mb-1" data-etiqueta>{{ $niveles[$i] }}</label>

            {{-- Lista (país con división) --}}
            <select id="{{ $campo }}" name="{{ $campo }}" data-lista @disabled(! $conDivision || ($i > 0 && $lista === []))
                    @class(['w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:outline-none', 'hidden' => ! $conDivision])>
                <option value="">{{ $i === 0 || $lista !== [] ? 'Seleccione…' : 'Seleccione primero ' . mb_strtolower($niveles[$i - 1]) }}</option>
                @foreach ($lista as $item)
                    <option value="{{ $item['nombre'] }}" data-codigo="{{ $item['codigo'] }}" @selected(mb_strtolower($actual) === mb_strtolower($item['nombre']))>{{ $item['nombre'] }}</option>
                @endforeach
            </select>

            {{-- Texto libre (país sin división cargada) --}}
            <input type="text" id="{{ $campo }}_libre" name="{{ $campo }}" value="{{ $conDivision ? '' : $actual }}" maxlength="50" data-libre
                   @disabled($conDivision) aria-labelledby="{{ $campo }}_etiqueta"
                   @class(['w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:outline-none', 'hidden' => $conDivision])>

            @error($campo)<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>
    @endforeach

    <p class="ubicacion__estado" data-estado role="status" aria-live="polite"></p>
</div>
