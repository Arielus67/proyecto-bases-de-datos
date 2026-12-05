@extends('layouts.app')

@section('titulo', 'Modalidad de servicio')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/modalidad.css') }}?v={{ @filemtime(public_path('css/modulos/modalidad.css')) }}">
@endpush

@php
    $operacionElegida = old('modo_operacion', $operacion);
    $cocinaElegida = old('modo_cocina', $cocina);
    $ventaElegida = (bool) old('venta_rapida', $ventaRapida);

    $operaciones = [
        'RESTAURANTE' => [
            'icono' => 'ti-armchair',
            'titulo' => 'Restaurante con meseros',
            'texto' => 'Los meseros toman el pedido en la mesa desde el celular o la tablet y la caja cobra la cuenta.',
        ],
        'MOSTRADOR' => [
            'icono' => 'ti-building-store',
            'titulo' => 'Soda o cafetería',
            'texto' => 'Sin meseros ni mesas: en la caja se marca lo que se vendió y se cobra al instante. No se cobra el 10 % de servicio.',
        ],
    ];

    $cocinas = [
        'PANTALLA' => [
            'icono' => 'ti-device-desktop',
            'titulo' => 'Pantalla de cocina',
            'texto' => 'La cocina ve los pedidos en una pantalla táctil y los marca en preparación y listos.',
        ],
        'COMANDERA' => [
            'icono' => 'ti-printer',
            'titulo' => 'Comandera impresa',
            'texto' => 'Para cocinas sin pantalla táctil: cada pedido sale impreso en la impresora de tickets de la cocina o del bar, solo y sin tocar nada.',
        ],
        'SIN_COCINA' => [
            'icono' => 'ti-bottle',
            'titulo' => 'Sin cocina',
            'texto' => 'Todo se entrega al momento (bebidas, repostería, abarrotes). No se envía nada a preparar.',
        ],
    ];
@endphp

@section('contenido')
    <p class="mb-4 text-sm text-gray-600">
        Elija cómo trabaja su negocio. El sistema ajusta el menú del personal, la pantalla de inicio de cada rol y la forma de cobrar.
        Puede cambiarlo cuando quiera; los pedidos y las facturas ya registrados no cambian.
    </p>

    @unless ($disponible)
        <div class="modalidad-aviso" role="alert">
            La base de datos todavía no tiene esta opción. Ejecute <code>php artisan restaurante:actualizar</code> para habilitarla.
        </div>
    @endunless

    <form method="POST" action="{{ route('admin.modalidad.update') }}" class="modalidad">
        @csrf
        @method('PUT')

        <fieldset class="modalidad-grupo">
            <legend class="modalidad-titulo">¿Cómo atiende a sus clientes?</legend>
            <div class="modalidad-opciones modalidad-opciones--dos">
                @foreach ($operaciones as $valor => $o)
                    <label class="modalidad-opcion">
                        <input type="radio" name="modo_operacion" value="{{ $valor }}" @checked($operacionElegida === $valor)>
                        <span class="modalidad-opcion__cuerpo">
                            <i class="ti {{ $o['icono'] }}" aria-hidden="true"></i>
                            <strong>{{ $o['titulo'] }}</strong>
                            <span>{{ $o['texto'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('modo_operacion') <p class="modalidad-error">{{ $message }}</p> @enderror
        </fieldset>

        <fieldset class="modalidad-grupo">
            <legend class="modalidad-titulo">¿Cómo le llegan los pedidos a la cocina?</legend>
            <div class="modalidad-opciones">
                @foreach ($cocinas as $valor => $o)
                    <label class="modalidad-opcion">
                        <input type="radio" name="modo_cocina" value="{{ $valor }}" @checked($cocinaElegida === $valor)>
                        <span class="modalidad-opcion__cuerpo">
                            <i class="ti {{ $o['icono'] }}" aria-hidden="true"></i>
                            <strong>{{ $o['titulo'] }}</strong>
                            <span>{{ $o['texto'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('modo_cocina') <p class="modalidad-error">{{ $message }}</p> @enderror

            @if (count($estaciones) > 1)
                <p class="modalidad-nota">
                    <i class="ti ti-info-circle" aria-hidden="true"></i>
                    Con comandera, cada estación recibe su propia comanda: {{ implode(', ', $estaciones) }}.
                    Cada impresora elige qué estaciones imprime.
                </p>
            @endif
        </fieldset>

        <fieldset class="modalidad-grupo">
            <legend class="modalidad-titulo">Ventas de mostrador</legend>
            <label class="modalidad-casilla">
                <input type="checkbox" name="venta_rapida" value="1" @checked($ventaElegida || $operacionElegida === 'MOSTRADOR')>
                <span>
                    <strong>Permitir ventas rápidas para llevar</strong>
                    <span>En un restaurante, la caja también puede vender sin mesa (para llevar o en barra). En una soda o cafetería siempre está activa.</span>
                </span>
            </label>
        </fieldset>

        <div class="modalidad-acciones">
            <a href="{{ route('admin.dashboard') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm hover:bg-gray-50">Cancelar</a>
            <button type="submit" class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-white hover:opacity-90" @disabled(! $disponible)>Guardar</button>
        </div>
    </form>

    <section class="modalidad-ayuda" aria-labelledby="modalidad-ayuda-titulo">
        <h2 id="modalidad-ayuda-titulo">Cómo preparar la comandera</h2>
        <ol>
            <li>Conecte una impresora de tickets (USB, Bluetooth o de red) a la computadora o tablet de la cocina o del bar.</li>
            <li>Entre con una cuenta de cocina o de caja y abra <strong>Comandera</strong> en el menú.</li>
            <li>Toque <strong>Impresora</strong> y elíjala. Con USB, Bluetooth o puerto serie las comandas salen solas, sin diálogo de impresión.</li>
            <li>Deje la pantalla abierta: cada pedido nuevo se imprime en cuanto el mesero o la caja lo envía.</li>
        </ol>
    </section>
@endsection
