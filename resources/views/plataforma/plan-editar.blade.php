@extends('plataforma.marco')

@php
    $nuevo = $plan === null;
    $v = $valores;
    $valor = fn (string $campo, mixed $porDefecto = '') => old($campo, $porDefecto);
    $promo = $v['promocion'] ?? null;
    $lineas = fn ($lista) => implode("\n", (array) $lista);
    $titulo = $nuevo ? 'Nuevo plan' : 'Editar ' . $v['nombre'];
@endphp

@section('titulo', $titulo)

@section('contenido')
    <a class="volver" href="{{ route('plataforma.planes') }}"><i class="ti ti-arrow-left" aria-hidden="true"></i> Planes</a>

    <header class="encabezado">
        <div>
            <h1>{{ $titulo }}</h1>
            <p>
                @if ($nuevo)
                    Un plan nuevo toma los módulos de un plan de lista; aquí se define su nombre, sus precios, los usuarios que incluye y cómo se presenta.
                @else
                    Los cambios rigen de inmediato en la página comercial, al contratar y al renovar. Lo ya cobrado no cambia.
                    @if ($restaurantes > 0) Lo usan <span class="cifra">{{ $restaurantes }}</span> {{ $restaurantes === 1 ? 'restaurante' : 'restaurantes' }}: los usuarios incluidos nuevos les rigen desde ya. @endif
                @endif
            </p>
        </div>
    </header>

    @if ($errors->any())
        <div class="aviso aviso--error" role="alert">Revise los campos marcados: {{ $errors->count() === 1 ? 'hay un error' : 'hay ' . $errors->count() . ' errores' }}.</div>
    @endif

    <form method="POST" action="{{ $nuevo ? route('plataforma.planes.guardar') : route('plataforma.planes.actualizar', $plan) }}" class="tarjeta tarjeta--formulario"
          data-confirmar="{{ $nuevo ? 'El plan se crea con estos datos. Si lo deja visible, aparece de inmediato en la página comercial.' : 'Los cambios se muestran de inmediato en la página comercial y se cobran en las contrataciones y renovaciones que se hagan desde ahora.' }}"
          data-confirmar-titulo="{{ $nuevo ? '¿Crear el plan?' : '¿Guardar los cambios de ' . $v['nombre'] . '?' }}" data-confirmar-boton="{{ $nuevo ? 'Crear plan' : 'Guardar cambios' }}">
        @csrf
        @unless ($nuevo) @method('PUT') @endunless

        <div class="tarjeta__cuerpo formulario">
            {{-- Identificación --}}
            <h2 class="seccion-formulario">Plan</h2>
            @if ($nuevo)
                @include('plataforma.partes.campo', ['nombre' => 'clave', 'etiqueta' => 'Clave', 'valor' => $valor('clave'), 'ayuda' => 'Interna, no se puede cambiar después. Ej.: temporada', 'atributos' => 'maxlength=20 autocomplete=off pattern=[a-z][a-z0-9_]{1,19} required'])
                <div class="campo">
                    <label for="campo-funciones">Módulos que incluye</label>
                    <select id="campo-funciones" name="funciones" required @error('funciones') aria-invalid="true" @enderror>
                        @foreach ($bases as $clave => $nombreBase)
                            <option value="{{ $clave }}" @selected($valor('funciones', $v['funciones'] ?? '') === $clave)>Los mismos de {{ $nombreBase }}</option>
                        @endforeach
                    </select>
                    <small>También define su columna en la tabla comparativa.</small>
                    @error('funciones') <p class="campo__error">{{ $message }}</p> @enderror
                </div>
            @endif
            @include('plataforma.partes.campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre', 'valor' => $valor('nombre', $v['nombre'] ?? ''), 'atributos' => 'maxlength=40 required'])
            @include('plataforma.partes.campo', ['nombre' => 'orden', 'etiqueta' => 'Posición en la página', 'tipo' => 'number', 'valor' => $valor('orden', $v['orden'] ?? ((int) array_search($plan, array_keys((array) config('planes.lista'))) + 1)), 'ayuda' => '1 es el primero de izquierda a derecha.', 'atributos' => 'min=1 max=99 step=1 inputmode=numeric required'])
            @include('plataforma.partes.campo', ['nombre' => 'descripcion', 'etiqueta' => 'Descripción', 'valor' => $valor('descripcion', $v['descripcion'] ?? ''), 'ancho' => true, 'atributos' => 'maxlength=200'])

            {{-- Precios --}}
            <h2 class="seccion-formulario">Precios en colones <span class="tenue">(pago con tarjeta, sin IVA)</span></h2>
            <div class="campo campo--ancho plan-editar__trio">
                @include('plataforma.partes.campo', ['nombre' => 'mensual', 'etiqueta' => 'Al mes', 'tipo' => 'number', 'valor' => $valor('mensual', $v['mensual'] ?? ''), 'ayuda' => $original && ! $nuevo ? 'De lista: ' . \App\Support\Formato::monto($original['mensual'], 'CRC') : null, 'atributos' => 'min=100 step=1 inputmode=numeric required'])
                @include('plataforma.partes.campo', ['nombre' => 'anual', 'etiqueta' => 'Al año', 'tipo' => 'number', 'valor' => $valor('anual', $v['anual'] ?? ''), 'ayuda' => 'Lo usual: 10 meses.', 'atributos' => 'min=100 step=1 inputmode=numeric required'])
                @include('plataforma.partes.campo', ['nombre' => 'usuario_extra', 'etiqueta' => 'Usuario extra, al mes', 'tipo' => 'number', 'valor' => $valor('usuario_extra', $v['usuario_extra'] ?? ''), 'atributos' => 'min=0 step=1 inputmode=numeric required'])
            </div>

            <h2 class="seccion-formulario">Precios en dólares <span class="tenue">(pago con PayPal, sin IVA)</span></h2>
            <div class="campo campo--ancho plan-editar__trio">
                @include('plataforma.partes.campo', ['nombre' => 'usd_mensual', 'etiqueta' => 'Al mes', 'tipo' => 'number', 'valor' => $valor('usd_mensual', $v['usd']['mensual'] ?? ''), 'ayuda' => $original && ! $nuevo ? 'De lista: ' . \App\Support\Formato::monto($original['usd']['mensual'] ?? 0, 'USD') : null, 'atributos' => 'min=1 step=0.01 inputmode=decimal required'])
                @include('plataforma.partes.campo', ['nombre' => 'usd_anual', 'etiqueta' => 'Al año', 'tipo' => 'number', 'valor' => $valor('usd_anual', $v['usd']['anual'] ?? ''), 'atributos' => 'min=1 step=0.01 inputmode=decimal required'])
                @include('plataforma.partes.campo', ['nombre' => 'usd_usuario_extra', 'etiqueta' => 'Usuario extra, al mes', 'tipo' => 'number', 'valor' => $valor('usd_usuario_extra', $v['usd']['usuario_extra'] ?? ''), 'atributos' => 'min=0 step=0.01 inputmode=decimal required'])
            </div>

            {{-- Usuarios --}}
            <h2 class="seccion-formulario">Usuarios incluidos</h2>
            <div class="campo campo--ancho plan-editar__trio plan-editar__trio--cuatro">
                @foreach ($grupos as $rol => $grupo)
                    @include('plataforma.partes.campo', ['nombre' => "usuarios[{$rol}]", 'id' => "campo-usuarios-{$rol}", 'error' => "usuarios.{$rol}", 'etiqueta' => $grupo['plural'], 'tipo' => 'number', 'valor' => old("usuarios.{$rol}", $v['usuarios'][$rol] ?? 0), 'atributos' => 'min=' . ($rol === 'administrador' ? 1 : 0) . ' max=500 step=1 inputmode=numeric required'])
                @endforeach
            </div>

            {{-- Beneficios --}}
            <h2 class="seccion-formulario">Lo que incluye</h2>
            @include('plataforma.partes.campo', ['nombre' => 'incluye_anterior', 'etiqueta' => 'Frase de arriba', 'valor' => $valor('incluye_anterior', $v['incluye_anterior'] ?? ''), 'ayuda' => 'Opcional. Ej.: Todo lo de Profesional, más:', 'ancho' => true, 'atributos' => 'maxlength=80'])
            <div class="campo campo--ancho">
                <label for="campo-incluye">Beneficios <span class="tenue">(uno por línea)</span></label>
                <textarea id="campo-incluye" name="incluye" rows="7" maxlength="3000" @error('incluye') aria-invalid="true" @enderror>{{ $valor('incluye', $lineas($v['incluye'] ?? [])) }}</textarea>
                @error('incluye') <p class="campo__error">{{ $message }}</p> @enderror
            </div>

            {{-- Inglés --}}
            <h2 class="seccion-formulario">En inglés <span class="tenue">(lo que quede vacío se muestra en español)</span></h2>
            @include('plataforma.partes.campo', ['nombre' => 'en_nombre', 'etiqueta' => 'Name', 'valor' => $valor('en_nombre', $v['en']['nombre'] ?? ''), 'atributos' => 'maxlength=40 lang=en'])
            @include('plataforma.partes.campo', ['nombre' => 'en_incluye_anterior', 'etiqueta' => 'Top line', 'valor' => $valor('en_incluye_anterior', $v['en']['incluye_anterior'] ?? ''), 'atributos' => 'maxlength=80 lang=en'])
            @include('plataforma.partes.campo', ['nombre' => 'en_descripcion', 'etiqueta' => 'Description', 'valor' => $valor('en_descripcion', $v['en']['descripcion'] ?? ''), 'ancho' => true, 'atributos' => 'maxlength=200 lang=en'])
            <div class="campo campo--ancho">
                <label for="campo-en-incluye">Features <span class="tenue">(one per line)</span></label>
                <textarea id="campo-en-incluye" name="en_incluye" rows="7" maxlength="3000" lang="en" @error('en_incluye') aria-invalid="true" @enderror>{{ $valor('en_incluye', $lineas($v['en']['incluye'] ?? [])) }}</textarea>
                @error('en_incluye') <p class="campo__error">{{ $message }}</p> @enderror
            </div>

            {{-- Promoción --}}
            <h2 class="seccion-formulario">Promoción <span class="tenue">(opcional)</span></h2>
            <p class="formulario__nota campo--ancho">Un descuento sobre el precio mensual y el anual, en colones y en dólares, hasta el día que indique. Mientras dura, la página muestra el precio de lista tachado y se cobra el rebajado; después vuelve solo al de lista. Para quitarla, deje el descuento vacío.</p>
            @include('plataforma.partes.campo', ['nombre' => 'promo_porcentaje', 'etiqueta' => 'Descuento (%)', 'tipo' => 'number', 'valor' => $valor('promo_porcentaje', $promo['porcentaje'] ?? ''), 'atributos' => 'min=1 max=90 step=1 inputmode=numeric'])
            @include('plataforma.partes.campo', ['nombre' => 'promo_hasta', 'etiqueta' => 'Hasta el día', 'tipo' => 'date', 'valor' => $valor('promo_hasta', $promo['hasta'] ?? ''), 'atributos' => 'min=' . now()->toDateString()])
            @include('plataforma.partes.campo', ['nombre' => 'promo_etiqueta', 'etiqueta' => 'Etiqueta', 'valor' => $valor('promo_etiqueta', $promo['etiqueta'] ?? ''), 'ayuda' => 'Ej.: Oferta de lanzamiento. Vacía: «−20 %».', 'atributos' => 'maxlength=40'])
            @include('plataforma.partes.campo', ['nombre' => 'promo_etiqueta_en', 'etiqueta' => 'Etiqueta en inglés', 'valor' => $valor('promo_etiqueta_en', $promo['etiqueta_en'] ?? ''), 'ayuda' => 'Ej.: Launch offer', 'atributos' => 'maxlength=40 lang=en'])

            {{-- Presentación --}}
            <h2 class="seccion-formulario">Presentación</h2>
            <div class="campo campo--ancho">
                <label class="casilla"><input type="hidden" name="visible" value="0"><input type="checkbox" name="visible" value="1" @checked((bool) old('visible', $v['visible'] ?? true))><span><strong>Mostrar en la página comercial</strong><br>Oculto, nadie lo puede contratar; los restaurantes que ya lo tienen lo conservan y lo pueden renovar.</span></label>
                <label class="casilla"><input type="hidden" name="destacado" value="0"><input type="checkbox" name="destacado" value="1" @checked((bool) old('destacado', $v['destacado'] ?? false))><span><strong>Recomendado</strong><br>Se resalta en la página. Solo uno: al marcarlo se quita de los demás.</span></label>
            </div>

            <div class="formulario__acciones">
                <button type="submit" class="boton boton--accion">{{ $nuevo ? 'Crear plan' : 'Guardar cambios' }}</button>
                <a class="boton-texto" href="{{ route('plataforma.planes') }}">Cancelar</a>
            </div>
        </div>
    </form>
@endsection
