{{-- Tabla «a mano» frente a «con el sistema»: $filas = [[tarea, a mano, con el sistema], ...] --}}
<div class="tabla-simple" tabindex="0" role="region" aria-label="{{ __($etiqueta ?? 'Comparación entre hacerlo a mano y con el sistema') }}">
    <table>
        <caption class="solo-lectores">{{ __($etiqueta ?? 'Comparación entre hacerlo a mano y con el sistema') }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ __('Tarea') }}</th>
                <th scope="col">{{ __('A mano') }}</th>
                <th scope="col">{{ __('Con :marca', ['marca' => \App\Support\Comercial::marca()]) }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as [$tarea, $manual, $sistema])
                <tr>
                    <th scope="row">{{ __($tarea) }}</th>
                    <td>{{ __($manual) }}</td>
                    <td>{{ __($sistema) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
