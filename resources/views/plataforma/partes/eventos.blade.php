{{-- Lista de eventos de la auditoría con su antes y después --}}
@if ($eventos->isEmpty())
    <p class="vacio"><i class="ti ti-history" aria-hidden="true"></i>{{ $vacio ?? 'Sin actividad registrada.' }}</p>
@else
    <ul class="eventos">
        @foreach ($eventos as $evento)
            <li @class(['evento--sospechoso' => in_array($evento->accion, \App\Support\BitacoraPlataforma::SOSPECHOSAS, true)])>
                <div>
                    <strong>{{ $evento->detalle }}</strong>
                    @if ($diferencias = \App\Support\BitacoraPlataforma::diferencias($evento))
                        <dl class="cambios">
                            @foreach ($diferencias as $cambio)
                                <div><dt>{{ $cambio['campo'] }}</dt><dd><del>{{ $cambio['antes'] }}</del> <i class="ti ti-arrow-right" aria-label="pasa a"></i> <ins>{{ $cambio['despues'] }}</ins></dd></div>
                            @endforeach
                        </dl>
                    @endif
                </div>
                <span>{{ $evento->operador ?? 'Sistema' }}@if (($conEmpresa ?? true) && $evento->empresa) · {{ $evento->empresa }}@endif · <span class="cifra">{{ \Carbon\Carbon::parse($evento->fecha_hora)->format('d/m/Y H:i') }}</span></span>
            </li>
        @endforeach
    </ul>
@endif
