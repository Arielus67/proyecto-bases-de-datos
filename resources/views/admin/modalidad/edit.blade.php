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
            'texto' => 'Sin meseros ni mesas: en la caja se marca lo que se vendió y se cobra al instante, sin el 10 % de servicio.',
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
            'texto' => 'Cada pedido sale impreso en la impresora de tickets de la cocina o del bar, sin tocar nada.',
        ],
        'SIN_COCINA' => [
            'icono' => 'ti-bottle',
            'titulo' => 'Sin cocina',
            'texto' => 'Todo se entrega al momento (bebidas, repostería, abarrotes). No se envía nada a preparar.',
        ],
    ];
@endphp

@section('contenido')
    @unless ($disponible)
        <div class="mod-aviso" role="alert">
            <i class="ti ti-alert-triangle" aria-hidden="true"></i>
            <span>La base de datos todavía no tiene esta opción. Ejecute <code>php artisan restaurante:actualizar</code> para habilitarla.</span>
        </div>
    @endunless

    <div class="mod">
        <form method="POST" action="{{ route('admin.modalidad.update') }}" class="mod-form" id="mod-form">
            @csrf
            @method('PUT')

            <fieldset class="mod-fila">
                <legend class="sr-only">¿Cómo atiende a sus clientes?</legend>
                <div class="mod-fila__texto" aria-hidden="true">
                    <h2>¿Cómo atiende a sus clientes?</h2>
                    <p>Decide quién toma los pedidos y si se cobra el impuesto de servicio.</p>
                </div>
                <div class="mod-lista">
                    @foreach ($operaciones as $valor => $o)
                        <label class="mod-opcion">
                            <input type="radio" name="modo_operacion" value="{{ $valor }}" @checked($operacionElegida === $valor)>
                            <i class="ti {{ $o['icono'] }} mod-opcion__icono" aria-hidden="true"></i>
                            <span class="mod-opcion__texto">
                                <strong>{{ $o['titulo'] }}</strong>
                                <span>{{ $o['texto'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('modo_operacion') <p class="mod-error">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset class="mod-fila">
                <legend class="sr-only">¿Cómo le llegan los pedidos a la cocina?</legend>
                <div class="mod-fila__texto" aria-hidden="true">
                    <h2>¿Cómo le llegan los pedidos a la cocina?</h2>
                    <p>Con pantalla o impresos, o nada si todo se entrega en el momento.</p>
                </div>
                <div class="mod-lista">
                    @foreach ($cocinas as $valor => $o)
                        <label class="mod-opcion">
                            <input type="radio" name="modo_cocina" value="{{ $valor }}" @checked($cocinaElegida === $valor)>
                            <i class="ti {{ $o['icono'] }} mod-opcion__icono" aria-hidden="true"></i>
                            <span class="mod-opcion__texto">
                                <strong>{{ $o['titulo'] }}</strong>
                                <span>{{ $o['texto'] }}</span>
                            </span>
                        </label>
                    @endforeach

                    <div class="mod-comandera" id="mod-comandera">
                        <p class="mod-comandera__titulo"><i class="ti ti-tool" aria-hidden="true"></i> Para dejar lista la comandera</p>
                        <ol>
                            <li>Conecte la impresora de tickets (USB, Bluetooth o de red) a la computadora o tablet de la cocina.</li>
                            <li>Entre ahí con una cuenta de cocina o de caja y abra <strong>Comandera</strong>.</li>
                            <li>Toque <strong>Impresora</strong> y elíjala: las comandas salen solas, sin diálogo de impresión.</li>
                            <li>Deje la pantalla abierta.@if (count($estaciones) > 1) Cada estación ({{ implode(', ', $estaciones) }}) recibe su propia comanda y cada equipo elige cuáles imprime.@endif</li>
                        </ol>
                    </div>
                </div>
                @error('modo_cocina') <p class="mod-error">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset class="mod-fila" id="mod-fila-mostrador">
                <legend class="sr-only">Ventas para llevar</legend>
                <div class="mod-fila__texto" aria-hidden="true">
                    <h2>Ventas para llevar</h2>
                    <p>La venta rápida cobra sin mesa. En una soda o cafetería siempre está activa.</p>
                </div>
                <div class="mod-lista">
                    <label class="mod-opcion mod-opcion--casilla">
                        <input type="checkbox" name="venta_rapida" value="1" id="mod-venta-rapida" @checked($ventaElegida || $operacionElegida === 'MOSTRADOR')>
                        <i class="ti ti-bolt mod-opcion__icono" aria-hidden="true"></i>
                        <span class="mod-opcion__texto">
                            <strong>Permitir ventas rápidas en la caja</strong>
                            <span>Para llevar o en barra, además de cobrar las mesas.</span>
                        </span>
                    </label>
                </div>
            </fieldset>

            <div class="mod-acciones">
                <a href="{{ route('admin.dashboard') }}" class="mod-boton">Cancelar</a>
                <button type="submit" class="mod-boton mod-boton--principal" @disabled(! $disponible)>Guardar cambios</button>
            </div>
        </form>

        <aside class="mod-resumen" aria-labelledby="mod-resumen-titulo">
            <h2 id="mod-resumen-titulo">Así trabajará su personal</h2>
            <p class="mod-resumen__nota">Los pedidos y facturas ya registrados no cambian.</p>
            <dl class="mod-resumen__lista" id="mod-resumen" aria-live="polite">
                <div data-rol="mesero"><dt><i class="ti ti-user" aria-hidden="true"></i> Meseros</dt><dd></dd></div>
                <div data-rol="cocina"><dt><i class="ti ti-chef-hat" aria-hidden="true"></i> Cocina</dt><dd></dd></div>
                <div data-rol="caja"><dt><i class="ti ti-cash" aria-hidden="true"></i> Caja</dt><dd></dd></div>
                <div data-rol="servicio"><dt><i class="ti ti-receipt" aria-hidden="true"></i> Servicio 10 %</dt><dd></dd></div>
            </dl>
        </aside>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/modulos/modalidad.js') }}?v={{ @filemtime(public_path('js/modulos/modalidad.js')) }}"></script>
@endpush
