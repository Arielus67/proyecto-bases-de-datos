{{-- Una gráfica del panel con su tabla de datos accesible. Recibe $clave y usa las variables del panel. --}}
@php
    $vacia = ($clave === 'ingresos' && $sinIngresos) || ($clave === 'actividad' && $sinActividad) || collect($graficas[$clave]['valores'])->isEmpty();
@endphp
<section @class(['tarjeta', 'grafica', 'grafica--' . $clave]) aria-labelledby="g-{{ $clave }}">
    <header class="tarjeta__cabecera">
        <div>
            <h2 id="g-{{ $clave }}">{{ $tablaGrafica[$clave][0] }}</h2>
            <p>
                @switch($clave)
                    @case('restaurantes') Últimos 12 meses, por fecha de alta (incluye eliminados) @break
                    @case('usuarios') Últimos 12 meses, por fecha de ingreso de cada cuenta @break
                    @case('ingresos') Contrataciones pagadas, por fecha de pago @break
                    @case('actividad') Últimos 30 días: accesos y cambios hechos desde la consola @break
                    @case('situacion') Situación actual de cada restaurante @break
                @endswitch
            </p>
        </div>
    </header>
    <div class="tarjeta__cuerpo">
        @if ($vacia)
            <p class="vacio"><i class="ti ti-chart-bar-off" aria-hidden="true"></i>{{ $clave === 'ingresos' ? 'Todavía no hay contrataciones pagadas en estos 12 meses.' : 'Sin datos en este periodo.' }}</p>
        @else
            <div class="grafica__lienzo"><canvas data-grafica="{{ $clave }}" role="img" aria-label="{{ $tablaGrafica[$clave][0] }}"></canvas></div>
            <details class="grafica__datos">
                <summary>Ver los datos</summary>
                <div class="tabla-envoltura">
                    <table class="tabla tabla--compacta">
                        <thead><tr><th scope="col">{{ $clave === 'situacion' ? 'Situación' : ($clave === 'actividad' ? 'Día' : 'Mes') }}</th><th scope="col" class="numero">{{ $tablaGrafica[$clave][1] }}</th></tr></thead>
                        <tbody>
                            @foreach ($graficas[$clave]['etiquetas'] as $n => $etiqueta)
                                <tr><td>{{ $etiqueta }}</td><td class="numero cifra">{{ $clave === 'ingresos' ? $dinero($graficas[$clave]['valores'][$n]) : $graficas[$clave]['valores'][$n] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </div>
</section>
