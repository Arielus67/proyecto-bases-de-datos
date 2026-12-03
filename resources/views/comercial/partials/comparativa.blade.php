{{-- Tabla «a mano» frente a «con el sistema»: $filas = [[tarea, a mano, con el sistema], ...] --}}
<div class="tabla-simple" tabindex="0" role="region" aria-label="{{ $etiqueta ?? 'Comparación entre hacerlo a mano y con el sistema' }}">
    <table>
        <caption class="solo-lectores">{{ $etiqueta ?? 'Comparación entre hacerlo a mano y con el sistema' }}</caption>
        <thead>
            <tr>
                <th scope="col">Tarea</th>
                <th scope="col">A mano</th>
                <th scope="col">Con {{ \App\Support\Comercial::marca() }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as [$tarea, $manual, $sistema])
                <tr>
                    <th scope="row">{{ $tarea }}</th>
                    <td>{{ $manual }}</td>
                    <td>{{ $sistema }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
