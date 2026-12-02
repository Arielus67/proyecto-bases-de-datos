{{-- Datos del puesto según el rol (zona, estación, especialidad, código de caja).
     $e: bolsa de errores; $valores: datos actuales (al editar). --}}
<div class="campo" data-puesto-campo="mesero">
    <label for="p-zona">Zona del salón</label>
    <input id="p-zona" name="zona_asignada" type="text" maxlength="50" value="{{ old('zona_asignada', $valores['zona_asignada'] ?? '') }}" placeholder="Terraza, salón principal…" @if ($e->has('zona_asignada')) aria-invalid="true" @endif>
    @if ($e->has('zona_asignada')) <p class="campo__error">{{ $e->first('zona_asignada') }}</p> @endif
</div>
<div class="campo" data-puesto-campo="cocinero">
    <label for="p-estacion">Estación</label>
    <select id="p-estacion" name="id_estacion" @if ($e->has('id_estacion')) aria-invalid="true" @endif>
        <option value="">Elija una estación</option>
        @foreach ($estaciones as $id => $nombre)
            <option value="{{ $id }}" @selected((int) old('id_estacion', $valores['id_estacion'] ?? 0) === (int) $id)>{{ $nombre }}</option>
        @endforeach
    </select>
    @if ($e->has('id_estacion')) <p class="campo__error">{{ $e->first('id_estacion') }}</p> @endif
</div>
<div class="campo" data-puesto-campo="cocinero">
    <label for="p-especialidad">Especialidad</label>
    <input id="p-especialidad" name="especialidad" type="text" maxlength="50" value="{{ old('especialidad', $valores['especialidad'] ?? '') }}" @if ($e->has('especialidad')) aria-invalid="true" @endif>
    @if ($e->has('especialidad')) <p class="campo__error">{{ $e->first('especialidad') }}</p> @endif
</div>
<div class="campo" data-puesto-campo="cajero">
    <label for="p-caja">Código de caja</label>
    <input id="p-caja" name="codigo_caja" type="text" maxlength="20" value="{{ old('codigo_caja', $valores['codigo_caja'] ?? '') }}" placeholder="CAJA-02" @if ($e->has('codigo_caja')) aria-invalid="true" @endif>
    @if ($e->has('codigo_caja')) <p class="campo__error">{{ $e->first('codigo_caja') }}</p> @endif
</div>
