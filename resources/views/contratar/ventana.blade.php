{{--
    Ventana de pago: resumen del plan (plan, forma de pago, usuarios extra, IVA y total) y datos del
    restaurante. La usan el diálogo de la página comercial y la página /contratar (sin JavaScript).
    Los montos que se ven aquí son informativos: el servidor los vuelve a calcular (App\Support\Cotizacion).
    La moneda decide la pasarela: colones con tarjeta (ONVO), dólares con PayPal ($pasarela).
    Variables: $planes, $roles, $simbolo, $moneda, $pasarela, $iva, $paises, $pagoDisponible, $pagoSimulado,
    $correoVentas, $whatsapp, $marca, $seleccion (plan, periodo, extra), $titulo (id del título).
--}}
@php
    $dinero = fn ($v) => \App\Support\Formato::cifra($v, $moneda);
    $plan = $planes[old('plan', $seleccion['plan'])] ?? reset($planes);
    $periodo = old('periodo', $seleccion['periodo']) === 'anual' ? 'anual' : 'mensual';
    $extra = max(0, min(\App\Support\Cotizacion::MAX_EXTRA, (int) old('usuarios_extra', $seleccion['extra'])));
    $cotizacion = \App\Support\Cotizacion::calcular($plan['clave'], $periodo, $extra, $moneda);
    $conPayPal = ($pasarela ?? 'ONVO') === 'PAYPAL';
    $otraMoneda = $moneda === 'USD' ? 'CRC' : 'USD';
    // Textos que pago.js actualiza al cambiar la selección (:n, :plan, :monto se reemplazan allá)
    $textosPago = [
        'concepto' => __('Plan :plan'), 'meses12' => __('12 meses'), 'mes1' => __('1 mes'),
        'extra1' => __(':n usuario extra'), 'extras' => __(':n usuarios extra'),
        'ayuda' => __('Además de los :n incluidos, de cualquier rol. :monto al mes cada uno.'),
        'anual' => __('Un solo pago por 12 meses de servicio.'), 'mensual' => __('Cubre el primer mes. Sin permanencia: cancela cuando quiera.'),
    ];
    $datosPlanes = collect($planes)->map(fn ($p) => [
        'clave' => $p['clave'], 'nombre' => $p['nombre'], 'mensual' => $p['mensual'], 'anual' => $p['anual'],
        'extra' => $p['usuario_extra'], 'incluidos' => $p['total_usuarios'],
    ])->values();
    $error = fn (string $campo) => $errors->first($campo);
    // Renovación desde «Mi plan» (administrador con sesión): datos de la empresa ya escritos
    $prellenado = $prellenado ?? [];
    $previo = fn (string $campo) => old($campo, $prellenado[$campo] ?? '');

    // Sin pago con tarjeta: el plan elegido se envía al equipo de ventas por WhatsApp o correo.
    // Mismo texto que mensajeContacto() en public/js/paginas/pago.js, que lo actualiza al cambiar la selección.
    $restauranteContacto = ! empty($renovacion) ? trim((string) ($prellenado['nombre_restaurante'] ?? '')) : '';
    // Formato de WhatsApp: *negrita*. Las dos últimas líneas quedan para que el cliente las complete.
    $mensajeContacto = implode("\n", array_filter([
        "¡Hola, equipo de {$marca}! 👋",
        ! empty($renovacion)
            ? 'Quiero renovar o cambiar mi plan' . ($restauranteContacto !== '' ? " de *{$restauranteContacto}*" : '') . '.'
            : 'Quiero contratar el sistema para mi restaurante.',
        '',
        "*Plan:* {$plan['nombre']}",
        '*Pago:* ' . ($periodo === 'anual' ? 'anual (12 meses)' : 'mensual') . ($conPayPal ? ', con PayPal' : ''),
        $extra > 0 ? '*Usuarios extra:* ' . $extra : null,
        '*Total:* ' . $simbolo . $dinero($cotizacion->total) . ' ' . $moneda . ' (IVA incluido)',
        '',
        $restauranteContacto !== '' ? null : '*Mi restaurante:* ',
        '*Mi nombre:* ',
    ], fn ($linea) => $linea !== null));
    $wa = $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode($mensajeContacto) : null;
    $asuntoCorreo = $marca . ': quiero contratar el plan ' . $plan['nombre'];
    $mailto = $correoVentas ? 'mailto:' . $correoVentas . '?subject=' . rawurlencode($asuntoCorreo) . '&body=' . rawurlencode(str_replace('*', '', $mensajeContacto)) : null;
@endphp
<form class="pago" method="POST" action="{{ route('contratar.crear') }}" data-pago
    data-planes="{{ $datosPlanes->toJson() }}" data-simbolo="{{ $simbolo }}" data-iva="{{ $iva }}" data-moneda="{{ $moneda }}"
    data-textos="{{ json_encode($textosPago, JSON_UNESCAPED_UNICODE) }}" aria-labelledby="{{ $titulo }}">
    @csrf
    <input type="hidden" name="moneda" value="{{ $moneda }}">
    @if (! empty($renovacion))
        <input type="hidden" name="renovar" value="1">
    @endif

    {{-- ============================== Resumen --}}
    <div class="pago__resumen">
        <fieldset class="pago__grupo">
            <legend class="pago__etiqueta">{{ __('Plan') }}</legend>
            <div class="pago__planes">
                @foreach ($planes as $p)
                    <label class="opcion-plan">
                        <input type="radio" name="plan" value="{{ $p['clave'] }}" @checked($p['clave'] === $plan['clave'])>
                        <span class="opcion-plan__nombre">{{ $p['nombre'] }}</span>
                        <span class="opcion-plan__precio"><span class="cifra">{{ $simbolo }}{{ $dinero($p['mensual']) }}</span>{{ __('/mes') }}</span>
                        <span class="opcion-plan__usuarios">{{ __(':n usuarios', ['n' => $p['total_usuarios']]) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="pago__grupo">
            <legend class="pago__etiqueta">{{ __('Forma de pago') }}</legend>
            <div class="segmentado">
                <label><input type="radio" name="periodo" value="mensual" @checked($periodo === 'mensual')><span>{{ __('Mensual') }}</span></label>
                <label><input type="radio" name="periodo" value="anual" @checked($periodo === 'anual')><span>{{ __('Anual') }} <small>{{ __('2 meses gratis') }}</small></span></label>
            </div>
        </fieldset>

        <div class="pago__grupo">
            <label class="pago__etiqueta" for="{{ $titulo }}-extra">{{ __('Usuarios extra') }}</label>
            <div class="pago__extra">
                <div class="paso-numero">
                    <button type="button" class="paso-numero__boton" data-paso="-1" aria-controls="{{ $titulo }}-extra" aria-label="{{ __('Quitar un usuario extra') }}">@include('inicio.icono', ['n' => 'menos'])</button>
                    <input class="paso-numero__valor cifra" type="number" inputmode="numeric" id="{{ $titulo }}-extra" name="usuarios_extra"
                        value="{{ $extra }}" min="0" max="{{ \App\Support\Cotizacion::MAX_EXTRA }}" aria-describedby="{{ $titulo }}-extra-ayuda">
                    <button type="button" class="paso-numero__boton" data-paso="1" aria-controls="{{ $titulo }}-extra" aria-label="{{ __('Agregar un usuario extra') }}">@include('inicio.icono', ['n' => 'mas'])</button>
                </div>
                <p class="pago__ayuda" id="{{ $titulo }}-extra-ayuda" data-pago-texto="ayuda-extra">
                    {{ __('Además de los :n incluidos, de cualquier rol. :monto al mes cada uno.', ['n' => $plan['total_usuarios'], 'monto' => $simbolo . $dinero($plan['usuario_extra'])]) }}
                </p>
            </div>
        </div>

        <dl class="desglose" aria-live="polite" aria-atomic="true">
            <div class="desglose__fila">
                <dt data-pago-texto="concepto-plan">{{ __('Plan :plan', ['plan' => $plan['nombre']]) }} · {{ $periodo === 'anual' ? __('12 meses') : __('1 mes') }}</dt>
                <dd class="cifra" data-pago-texto="precio-plan">{{ $simbolo }}{{ $dinero($cotizacion->precioPlan) }}</dd>
            </div>
            <div class="desglose__fila" data-pago-fila="extras" @if ($extra === 0) hidden @endif>
                <dt data-pago-texto="concepto-extras">{{ $extra === 1 ? __(':n usuario extra', ['n' => $extra]) : __(':n usuarios extra', ['n' => $extra]) }}</dt>
                <dd class="cifra" data-pago-texto="precio-extras">{{ $simbolo }}{{ $dinero($cotizacion->precioExtras) }}</dd>
            </div>
            <div class="desglose__fila desglose__fila--suave">
                <dt>{{ __('Subtotal') }}</dt>
                <dd class="cifra" data-pago-texto="subtotal">{{ $simbolo }}{{ $dinero($cotizacion->subtotal) }}</dd>
            </div>
            <div class="desglose__fila desglose__fila--suave">
                <dt>{{ __('IVA') }} ({{ rtrim(rtrim(number_format($iva, 2), '0'), '.') }}&nbsp;%)</dt>
                <dd class="cifra" data-pago-texto="iva">{{ $simbolo }}{{ $dinero($cotizacion->iva) }}</dd>
            </div>
            <div class="desglose__fila desglose__fila--total">
                <dt>{{ __('Total a pagar hoy') }}</dt>
                <dd><span class="cifra" data-pago-texto="total">{{ $simbolo }}{{ $dinero($cotizacion->total) }}</span> <small>{{ $moneda }}</small></dd>
            </div>
        </dl>
        <p class="pago__condicion" data-pago-texto="condicion">
            @if ($periodo === 'anual')
                {{ __('Un solo pago por 12 meses de servicio.') }}
            @else
                {{ __('Cubre el primer mes. Sin permanencia: cancela cuando quiera.') }}
            @endif
        </p>
        <p class="pago__metodo">
            @if ($conPayPal)
                {{ __('Precios en dólares, con PayPal.') }}
                <a href="{{ \App\Support\Preferencias::enlace(['moneda' => $otraMoneda]) }}">{{ __('Pagar en colones con tarjeta') }}</a>
            @else
                {{ __('Precios en colones, con tarjeta.') }}
                <a href="{{ \App\Support\Preferencias::enlace(['moneda' => $otraMoneda]) }}">{{ __('Pagar en dólares con PayPal') }}</a>
            @endif
        </p>
    </div>

    @if (! $pagoDisponible)
        {{-- ============================== Contratar con el equipo de ventas (sin pago con tarjeta) --}}
        <div class="pago__datos" data-contacto data-marca="{{ $marca }}" data-restaurante="{{ $restauranteContacto }}"
            data-renovar="{{ empty($renovacion) ? '0' : '1' }}" data-asunto="{{ $marca }}: quiero contratar el plan">
            <h{{ $nivelSubtitulo ?? 3 }} class="pago__subtitulo">{{ __('Contrate con nuestro equipo') }}</h{{ $nivelSubtitulo ?? 3 }}>

            @if (session('pago_error'))
                <p class="aviso aviso--error" role="alert">@include('inicio.icono', ['n' => 'alerta']) {{ session('pago_error') }}</p>
            @endif

            <p class="pago__ayuda">
                {{ __('Envíenos el plan que eligió y le ayudamos a activarlo: le confirmamos el pago, creamos su cuenta y le acompañamos con la configuración del menú.') }}
            </p>

            @if ($wa || $mailto)
                <div class="pago__contacto">
                    @if ($wa)
                        <a class="boton boton--accion boton--grande boton--ancho" href="{{ $wa }}" target="_blank" rel="noopener"
                            data-contacto-whatsapp data-numero="{{ $whatsapp }}">
                            @include('inicio.icono', ['n' => 'whatsapp'])
                            <span>{{ __('Enviar mi plan por WhatsApp') }}</span><span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span>
                        </a>
                    @endif
                    @if ($mailto)
                        <a class="boton boton--borde boton--ancho" href="{{ $mailto }}" data-contacto-correo data-correo="{{ $correoVentas }}">
                            @include('inicio.icono', ['n' => 'correo']) {{ __('Enviar por correo') }}
                        </a>
                    @endif
                </div>
                <p class="pago__seguridad">{{ __('El mensaje ya incluye el plan, la forma de pago, los usuarios extra y el total. Puede agregar el nombre de su restaurante antes de enviarlo.') }}</p>
            @else
                <p class="aviso">{{ __('Escríbanos para contratar: pronto tendremos el pago en línea.') }}</p>
            @endif
        </div>
    @else
    {{-- ============================== Datos del restaurante --}}
    <div class="pago__datos">
        <h{{ $nivelSubtitulo ?? 3 }} class="pago__subtitulo">{{ __('Datos del restaurante') }}</h{{ $nivelSubtitulo ?? 3 }}>

        @if (session('pago_error'))
            <p class="aviso aviso--error" role="alert">@include('inicio.icono', ['n' => 'alerta']) {{ session('pago_error') }}</p>
        @elseif ($errors->any())
            <p class="aviso aviso--error" role="alert">@include('inicio.icono', ['n' => 'alerta']) {{ __('Revise los campos marcados.') }}</p>
        @endif

        <div class="campos">
            @foreach ([
                ['nombre_restaurante', 'Nombre del restaurante', 'text', 'organization', 100, 'campo--ancho'],
                ['nombre_contacto', 'Nombre', 'text', 'given-name', 60, ''],
                ['apellido_contacto', 'Apellidos', 'text', 'family-name', 60, ''],
                ['correo', 'Correo electrónico', 'email', 'email', 100, ''],
                ['telefono', 'Teléfono', 'tel', 'tel', 30, ''],
            ] as [$campo, $etiqueta, $tipo, $auto, $max, $clase])
                <div class="campo {{ $clase }}">
                    <label for="{{ $titulo }}-{{ $campo }}">{{ __($etiqueta) }}</label>
                    <input id="{{ $titulo }}-{{ $campo }}" name="{{ $campo }}" type="{{ $tipo }}" autocomplete="{{ $auto }}" maxlength="{{ $max }}"
                        value="{{ $previo($campo) }}" required @if ($tipo === 'tel') inputmode="tel" @endif
                        @if ($error($campo)) aria-invalid="true" aria-describedby="{{ $titulo }}-{{ $campo }}-error" @endif>
                    <p class="campo__error" id="{{ $titulo }}-{{ $campo }}-error" @if (! $error($campo)) hidden @endif>{{ $error($campo) }}</p>
                </div>
            @endforeach

            @php($paisElegido = $previo('pais') ?: 'CR')
            <div class="campo">
                <label for="{{ $titulo }}-pais">{{ __('País') }}</label>
                <select id="{{ $titulo }}-pais" name="pais" autocomplete="country" required data-pais
                    @if ($error('pais')) aria-invalid="true" aria-describedby="{{ $titulo }}-pais-error" @endif>
                    @foreach ($paises as $codigo => [$nombre])
                        <option value="{{ $codigo }}" @selected($paisElegido === $codigo)>{{ __($nombre) }}</option>
                    @endforeach
                </select>
                <p class="campo__error" id="{{ $titulo }}-pais-error" @if (! $error('pais')) hidden @endif>{{ $error('pais') }}</p>
            </div>

            <div class="campo">
                <label for="{{ $titulo }}-provincia" data-division>{{ __($paises[$paisElegido][1] ?? 'Provincia') }}</label>
                {{-- Sin JavaScript se ven todas agrupadas por país; con él, solo las del país elegido --}}
                <select id="{{ $titulo }}-provincia" name="provincia" autocomplete="address-level1" required data-provincia
                    @if ($error('provincia')) aria-invalid="true" aria-describedby="{{ $titulo }}-provincia-error" @endif>
                    <option value="" disabled @selected(! $previo('provincia'))>{{ __('Elija una') }}</option>
                    @foreach ($paises as $codigo => [$nombre, $division, $regiones])
                        <optgroup label="{{ __($nombre) }}" data-pais="{{ $codigo }}" data-division="{{ __($division) }}">
                            @foreach ($regiones as $region => $nombreRegion)
                                <option value="{{ $region }}" @selected($previo('provincia') === $region)>{{ $nombreRegion }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <p class="campo__error" id="{{ $titulo }}-provincia-error" @if (! $error('provincia')) hidden @endif>{{ $error('provincia') }}</p>
            </div>

            <div class="campo campo--ancho">
                <label for="{{ $titulo }}-direccion">{{ __('Dirección') }}</label>
                <input id="{{ $titulo }}-direccion" name="direccion" type="text" autocomplete="street-address" maxlength="150"
                    value="{{ $previo('direccion') }}" required placeholder="{{ __('Cantón, distrito y señas') }}"
                    @if ($error('direccion')) aria-invalid="true" aria-describedby="{{ $titulo }}-direccion-error" @endif>
                <p class="campo__error" id="{{ $titulo }}-direccion-error" @if (! $error('direccion')) hidden @endif>{{ $error('direccion') }}</p>
            </div>
        </div>

        <div class="campo campo--casilla">
            <input id="{{ $titulo }}-acepto" name="acepto" type="checkbox" value="1" required @checked(old('acepto'))
                @if ($error('acepto')) aria-invalid="true" aria-describedby="{{ $titulo }}-acepto-error" @endif>
            <label for="{{ $titulo }}-acepto">{{ __('Acepto las') }} <a href="{{ route('legal.contratacion') }}" target="_blank" rel="noopener">{{ __('condiciones de contratación') }}<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span></a> {{ __('y la') }} <a href="{{ route('legal.privacidad') }}" target="_blank" rel="noopener">{{ __('política de privacidad') }}<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span></a>.</label>
            <p class="campo__error" id="{{ $titulo }}-acepto-error" @if (! $error('acepto')) hidden @endif>{{ $error('acepto') }}</p>
        </div>

        <button type="submit" class="boton boton--accion boton--grande boton--ancho pago__enviar">
            @include('inicio.icono', ['n' => 'candado'])
            <span>{{ __('Pagar') }} <span class="cifra" data-pago-texto="total-boton">{{ $simbolo }}{{ $dinero($cotizacion->total) }}</span> {{ $conPayPal ? __('con PayPal') : __('con tarjeta') }}</span>
        </button>
        <p class="pago__seguridad">
            @if ($conPayPal)
                {{ __('Pago seguro con PayPal: con su cuenta de PayPal o con tarjeta. Lo llevamos a PayPal para aprobar el pago y vuelve aquí al terminar; :marca no ve sus datos de pago.', ['marca' => $marca]) }}
            @else
                {{ __('Pago seguro con ONVO. Los datos de su tarjeta se escriben en el formulario de ONVO: :marca nunca los ve ni los guarda.', ['marca' => $marca]) }}
            @endif
        </p>
        @if ($pagoSimulado)
            <p class="aviso aviso--prueba">{{ __('Modo de prueba: el pago se simula y no se cobra nada.') }}</p>
        @endif
    </div>
    @endif
</form>
