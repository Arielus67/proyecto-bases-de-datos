@forelse($comandas as $comanda)
    @php
        $esAbierto = $comanda->estado === 'ABIERTO';
        $claseCard = $esAbierto ? 'estado-abierto' : 'estado-preparacion';
        $claseBadge = $esAbierto ? 'badge-abierto' : 'badge-preparacion';

        // Todas las rondas que cocina aún no terminó (no solo la última)
        $lineas = $comanda->lineas;
        $rondas = $lineas->map(fn ($d) => (int) ($d['ronda'] ?? 1))->unique()->sort()->values();
        $variasRondas = $rondas->count() > 1;
        $etiquetaRonda = $variasRondas
            ? 'Rondas ' . $rondas->first() . '–' . $rondas->last()
            : (($rondas->first() ?? 1) > 1 ? 'Ronda ' . $rondas->first() : null);
        $horaEnvio = $comanda->ronda_at;
        $minutos = (int) $horaEnvio->diffInMinutes(now());
        $claseTiempo = $minutos >= 20 ? 'kds-hora--critica' : ($minutos >= 10 ? 'kds-hora--atencion' : '');
    @endphp

    <div class="kds-card {{ $claseCard }}" data-comanda="{{ $comanda->id }}" data-estado="{{ $comanda->estado }}">

        <div class="kds-card-header">
            <div class="kds-header-fila">
                <div class="kds-mesa-info">
                    @if ($comanda->mostrador ?? false)
                        <i class="ti ti-shopping-bag"></i>
                        <div>
                            <span class="kds-etiqueta">Para llevar</span>
                            <h3 class="kds-mesa-nombre">Orden {{ \App\Http\Controllers\VentaRapidaController::numeroOrden($comanda->id_pedido) }}@if ($comanda->cliente) · {{ $comanda->cliente }}@endif</h3>
                        </div>
                    @else
                        <i class="ti ti-armchair"></i>
                        <div>
                            <span class="kds-etiqueta">Mesa</span>
                            <h3 class="kds-mesa-nombre">Mesa {{ $numerosMesa[$comanda->id_mesa] ?? $comanda->id_mesa }}</h3>
                        </div>
                    @endif
                </div>

                <div class="kds-pedido">
                    <span class="kds-etiqueta">Pedido</span>
                    <span class="kds-pedido-num">#{{ $comanda->id_pedido }}</span>
                </div>
            </div>

            <div class="kds-header-pie">
                <div class="kds-badges">
                    <span class="kds-badge {{ $claseBadge }}">
                        {{ ['ABIERTO' => 'Nuevo', 'EN_PREPARACION' => 'En preparación', 'LISTO' => 'Listo', 'ENTREGADO' => 'Entregado'][$comanda->estado] ?? str_replace('_', ' ', $comanda->estado) }}
                    </span>
                    @if ($etiquetaRonda)
                        <span class="kds-ronda">{{ $etiquetaRonda }}</span>
                    @endif
                </div>
                <span class="kds-hora num {{ $claseTiempo }}">
                    <i class="ti ti-clock"></i> {{ $horaEnvio->format('H:i:s') }} · {{ $minutos }} min
                </span>
            </div>
        </div>

        <div class="kds-card-body">
            <h4 class="kds-body-titulo">Productos solicitados</h4>

            <ul class="kds-lista">
                @foreach ($lineas as $detalle)
                    <li class="kds-item">
                        <div class="kds-item-fila">
                            <span>
                                @if ($variasRondas)
                                    <span class="kds-ronda">R{{ $detalle['ronda'] ?? 1 }}</span>
                                @endif
                                {{ $nombresProductos[$detalle['id_producto']] ?? 'Producto #' . $detalle['id_producto'] }}
                            </span>
                            <span class="kds-cantidad">x{{ $detalle['cantidad'] }}</span>
                        </div>

                        @if (!empty($detalle['notas']))
                            <p class="kds-nota">
                                <i class="ti ti-alert-circle"></i> Nota: {{ $detalle['notas'] }}
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="kds-card-footer">
            @if ($comanda->estado === 'ABIERTO')
                <button type="button" data-cambiar-estado="EN_PREPARACION" data-id="{{ $comanda->id }}"
                    class="kds-btn kds-btn-iniciar">
                    <i class="ti ti-flame"></i>
                    Iniciar preparación
                </button>
            @elseif($comanda->estado === 'EN_PREPARACION')
                <button type="button" data-cambiar-estado="LISTO" data-id="{{ $comanda->id }}"
                    class="kds-btn kds-btn-listo">
                    <i class="ti ti-check"></i>
                    Marcar como listo
                </button>
            @endif
        </div>

    </div>
@empty
    <div class="kds-vacio">
        <i class="ti ti-coffee"></i>
        <p class="kds-vacio-titulo">No hay comandas pendientes</p>
        <p class="kds-vacio-texto">Las nuevas comandas aparecerán aquí automáticamente.</p>
    </div>
@endforelse
