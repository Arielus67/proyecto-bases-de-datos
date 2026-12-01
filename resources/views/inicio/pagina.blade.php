@php
    $precio = fn ($valor) => fmod((float) $valor, 1.0) == 0.0 ? number_format($valor, 0, '.', ',') : number_format($valor, 2, '.', ',');
    $conIva = fn ($valor) => number_format(round($valor * (1 + $iva / 100), 2), 2, '.', ',');
    $elegir = function (array $plan, string $periodo) use ($correoVentas, $marca) {
        if (! $correoVentas) {
            return '#contacto';
        }
        $asunto = "{$marca}: plan {$plan['nombre']} ({$periodo})";

        return 'mailto:' . $correoVentas . '?subject=' . rawurlencode($asunto);
    };
    $wa = fn (string $texto) => $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode($texto) : null;
    $waVisible = $whatsapp ? '+' . substr($whatsapp, 0, 3) . ' ' . substr($whatsapp, 3, 4) . ' ' . substr($whatsapp, 7) : null;
    $minimo = min(array_column($planes, 'anual_por_mes'));
    $destacado = collect($planes)->firstWhere('destacado', true) ?? reset($planes);

    // Elegidor «Arme su equipo»: datos para el script y estado inicial dibujado en el servidor
    $rolesEquipo = ['mesero', 'cajero', 'cocina'];
    $equipoInicial = ['mesero' => 2, 'cajero' => 1, 'cocina' => 1];
    $datosArmador = collect($planes)->map(fn ($p) => [
        'clave' => $p['clave'], 'nombre' => $p['nombre'], 'mensual' => $p['mensual'],
        'extra' => $p['usuario_extra'], 'usuarios' => $p['usuarios'],
    ])->values();
    // Plan más económico para el equipo (mensual + usuarios extra); en empate, el plan mayor
    $recomendar = function (array $equipo) use ($planes) {
        $mejor = null;
        foreach ($planes as $p) {
            $faltan = 0;
            foreach ($equipo as $rol => $n) {
                $faltan += max(0, $n - ($p['usuarios'][$rol] ?? 0));
            }
            $costo = $p['mensual'] + $faltan * $p['usuario_extra'];
            if (! $mejor || $costo <= $mejor['costo']) {
                $mejor = ['plan' => $p, 'faltan' => $faltan, 'costo' => $costo];
            }
        }

        return $mejor;
    };
    $inicial = $recomendar($equipoInicial);
    $maxPiezas = 10;
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#DCDFDC">
    <meta name="description" content="{{ $marca }}: sistema para restaurantes con pedidos por mesa, pantalla de cocina, caja, inventario y reportes. Planes mensuales y anuales desde {{ $simbolo }}{{ $precio($minimo) }} al mes.">
    <title>{{ $marca }} · Sistema para restaurantes</title>
    <link rel="icon" href="{{ asset('img/marca/arqenta-favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('vendor/fuentes/schibsted-grotesk-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}?v={{ @filemtime(public_path('vendor/fuentes/fuentes.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/paginas/inicio.css') }}?v={{ @filemtime(public_path('css/paginas/inicio.css')) }}">
    <script src="{{ asset('js/paginas/inicio.js') }}?v={{ @filemtime(public_path('js/paginas/inicio.js')) }}" defer></script>
</head>

<body class="comercial">
    <a class="saltar" href="#contenido">Saltar al contenido</a>

    {{-- ============================================================ Encabezado --}}
    <header class="encabezado">
        <div class="contenedor encabezado__fila">
            <a class="logo" href="{{ route('inicio') }}" aria-label="{{ $marca }}, inicio">
                <img class="logo__imagen" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="" width="176" height="54">
            </a>

            <nav class="navegacion" aria-label="Secciones">
                <a href="#sistema">El sistema</a>
                <a href="#planes">Planes</a>
                <a href="#preguntas">Preguntas</a>
            </nav>

            <div class="encabezado__acciones">
                <a class="enlace-ingresar" href="{{ route('login') }}">Ingresar</a>
                <a class="boton boton--pigmento boton--compacto" href="#planes">Ver planes</a>
            </div>
        </div>
    </header>

    <main id="contenido">
        {{-- ============================================================ Héroe: piso de baldosas --}}
        <section class="heroe" aria-labelledby="heroe-titulo">
            <div class="contenedor heroe__rejilla">
                <div class="placa">
                    <h1 id="heroe-titulo">Del pedido a la cocina y a la caja, sin libretas ni carreras.</h1>
                    <p class="placa__bajada">
                        El mesero toma el pedido en el celular, la cocina lo ve al instante en su pantalla y la caja
                        cobra con IVA y servicio calculados. Usted ve ventas e inventario en tiempo real.
                    </p>
                    <div class="placa__acciones">
                        <a class="boton boton--pigmento boton--grande" href="#planes">
                            Ver planes y precios @include('inicio.icono', ['n' => 'flecha'])
                        </a>
                        <a class="boton boton--trazo boton--grande" href="#sistema">Ver el sistema</a>
                    </div>
                    <ul class="placa__garantias">
                        <li>Sin permanencia en el plan mensual</li>
                        <li>Celular, tablet o computadora</li>
                        <li>Respaldos automáticos diarios</li>
                    </ul>
                </div>

                {{-- Arme su equipo: el visitante cuenta su personal y ve qué plan le alcanza --}}
                <form class="armador" id="armador" action="#planes" aria-labelledby="armador-titulo"
                    data-planes="{{ $datosArmador->toJson() }}" data-simbolo="{{ $simbolo }}" data-iva="{{ $iva }}" data-max="{{ $maxPiezas }}">
                    @include('inicio.baldosa', ['id' => 'armador', 'nivel' => 2, 'clase' => 'armador__banda'])
                    <div class="armador__cuerpo">
                        <h2 id="armador-titulo" class="armador__titulo">Arme su equipo</h2>
                        <p class="armador__ayuda">¿Cuántas personas trabajan en cada puesto? Le decimos qué plan le alcanza.</p>

                        @foreach ($rolesEquipo as $rol)
                            @php($n = $equipoInicial[$rol])
                            <div class="contador" data-rol="{{ $rol }}">
                                <label class="contador__nombre" for="equipo-{{ $rol }}">{{ $roles[$rol]['plural'] }}</label>
                                <div class="contador__control">
                                    <button type="button" class="contador__boton" data-paso="-1" aria-controls="equipo-{{ $rol }}" aria-label="Quitar uno en {{ mb_strtolower($roles[$rol]['plural']) }}">@include('inicio.icono', ['n' => 'menos'])</button>
                                    <input class="contador__valor" type="number" inputmode="numeric" id="equipo-{{ $rol }}" name="{{ $rol }}" value="{{ $n }}" min="0" max="40">
                                    <button type="button" class="contador__boton" data-paso="1" aria-controls="equipo-{{ $rol }}" aria-label="Agregar uno en {{ mb_strtolower($roles[$rol]['plural']) }}">@include('inicio.icono', ['n' => 'mas'])</button>
                                </div>
                                <span class="piezas" aria-hidden="true">
                                    @for ($i = 1; $i <= $maxPiezas; $i++)
                                        <i class="pieza {{ $i <= $n ? ($i <= ($inicial['plan']['usuarios'][$rol] ?? 0) ? 'pieza--llena' : 'pieza--extra') : '' }}"></i>
                                    @endfor
                                </span>
                            </div>
                        @endforeach
                        <p class="armador__nota">Las cuentas de administrador ya vienen en cada plan.
                            <span class="leyenda" aria-hidden="true"><span><i class="pieza pieza--llena"></i> incluido en el plan</span><span><i class="pieza pieza--extra"></i> usuario extra</span></span>
                        </p>
                    </div>

                    <div class="armador__resultado" role="status" aria-live="polite" aria-atomic="true">
                        <p class="resultado__antes">Le alcanza el plan</p>
                        <p class="resultado__plan" data-resultado="plan">{{ $inicial['plan']['nombre'] }}</p>
                        <p class="resultado__precio">
                            <span class="cifra" data-resultado="precio">{{ $simbolo }}{{ $precio($inicial['costo']) }}</span>
                            <span class="resultado__unidad">USD al mes + IVA</span>
                        </p>
                        <p class="resultado__detalle" data-resultado="detalle">
                            @if ($inicial['faltan'] > 0)
                                {{ $simbolo }}{{ $precio($inicial['plan']['mensual']) }} del plan + {{ $inicial['faltan'] }} {{ $inicial['faltan'] === 1 ? 'usuario extra' : 'usuarios extra' }} de {{ $simbolo }}{{ $precio($inicial['plan']['usuario_extra']) }}.
                            @else
                                Todo su equipo cabe en el plan, sin usuarios extra.
                            @endif
                            Con IVA: {{ $simbolo }}{{ $conIva($inicial['costo']) }}.
                        </p>
                        <p class="resultado__alternativa" data-resultado="alternativa"></p>
                        <a class="boton boton--cal boton--ancho" data-resultado="enlace" href="#plan-{{ $inicial['plan']['clave'] }}">
                            <span>Ver el plan <span data-resultado="nombre">{{ $inicial['plan']['nombre'] }}</span></span>
                        </a>
                    </div>
                </form>
            </div>
        </section>

        {{-- ============================================================ El sistema en uso (capturas reales) --}}
        <section id="sistema" class="seccion" aria-labelledby="sistema-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera">
                    <h2 id="sistema-titulo">Un pedido, de la mesa a la factura</h2>
                    <p>Así se ve el sistema de verdad. Cada puesto tiene su pantalla y solo ve lo que necesita su rol.</p>
                </header>

                <ol class="recorrido">
                    @foreach ([
                        ['mesero', 'Salón', 'El mesero elige la mesa, agrega los platos y envía la comanda. El sistema calcula IVA y servicio mientras tanto.'],
                        ['cocina', 'Cocina', 'La comanda aparece al instante, con su hora. La cocina la pasa a «en preparación» y luego a «listo».'],
                        ['caja', 'Caja', 'El pedido listo llega a la caja con el detalle y los impuestos. Se cobra en efectivo, tarjeta o SINPE Móvil.'],
                    ] as $i => [$imagen, $puesto, $texto])
                        <li class="paso">
                            <figure class="paso__figura">
                                <img src="{{ asset('img/sistema/' . $imagen . '.webp') }}" width="960" height="720" loading="lazy" decoding="async"
                                    alt="Pantalla de {{ mb_strtolower($puesto) }} del sistema con un pedido de demostración">
                            </figure>
                            <div class="paso__texto">
                                <h3><span class="paso__numero cifra">{{ $i + 1 }}</span> {{ $puesto }}</h3>
                                <p>{{ $texto }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
                <p class="recorrido__nota">Pantallas reales del sistema con un restaurante y datos de demostración.</p>

                <dl class="ademas">
                    @foreach ([
                        ['Inventario', 'Cada venta descuenta los insumos de su receta y le avisa antes de quedarse sin existencias.'],
                        ['Reportes', 'Ventas por día, producto y método de pago para decidir con datos, no con corazonadas.'],
                        ['Menú', 'Categorías, fotos y precios que se actualizan en todas las pantallas a la vez.'],
                        ['Seguridad', 'Permisos por rol, verificación en dos pasos y respaldos diarios de su información.'],
                    ] as [$titulo, $texto])
                        <div class="ademas__fila">
                            <dt>{{ $titulo }}</dt>
                            <dd>{{ $texto }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        {{-- ============================================================ Planes --}}
        <section id="planes" class="seccion seccion--piso planes" aria-labelledby="planes-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera seccion__cabecera--fila">
                    <div>
                        <h2 id="planes-titulo">Planes con su personal incluido</h2>
                        <p>Cada plan trae las cuentas de su equipo por rol. ¿Le falta alguien? Agregue usuarios de cualquier rol cuando quiera.</p>
                    </div>

                    <div class="periodo-caja">
                        <fieldset class="periodo">
                            <legend class="solo-lectores">Forma de pago</legend>
                            <input type="radio" name="periodo" id="periodo-mensual" value="mensual" checked>
                            <label for="periodo-mensual">Mensual</label>
                            <input type="radio" name="periodo" id="periodo-anual" value="anual">
                            <label for="periodo-anual">Anual <span class="periodo__ahorro">{{ $mesesGratis }} meses gratis</span></label>
                        </fieldset>
                        <p class="periodo__moneda">Precios en dólares (USD) más IVA del {{ $precio($iva) }}&nbsp;%. Puede pagar en colones al tipo de cambio del día.</p>
                    </div>
                </header>
                <p class="solo-lectores" id="anuncio-periodo" aria-live="polite"></p>

                <ul class="planes__lista">
                    @foreach (array_values($planes) as $nivel => $plan)
                        <li class="plan {{ $plan['destacado'] ? 'plan--destacado' : '' }}" id="plan-{{ $plan['clave'] }}">
                            <article aria-labelledby="plan-titulo-{{ $plan['clave'] }}">
                                @include('inicio.baldosa', ['id' => 'plan-' . $plan['clave'], 'nivel' => $nivel + 1, 'clase' => 'plan__banda'])
                                <div class="plan__cuerpo">
                                    <div class="plan__cabeza">
                                        <h3 id="plan-titulo-{{ $plan['clave'] }}" class="plan__nombre">{{ $plan['nombre'] }}</h3>
                                        @if ($plan['destacado'])
                                            <p class="plan__insignia">Recomendado</p>
                                        @endif
                                    </div>
                                    <p class="plan__descripcion">{{ $plan['descripcion'] }}</p>

                                    <div class="plan__periodo plan__periodo--mensual">
                                        <p class="plan__precio">
                                            <span class="plan__monto cifra">{{ $simbolo }}{{ $precio($plan['mensual']) }}</span>
                                            <span class="plan__unidad">USD/mes<br>+ IVA</span>
                                        </p>
                                        <p class="plan__nota">Mes a mes, sin permanencia. Con IVA: <span class="cifra">{{ $simbolo }}{{ $conIva($plan['mensual']) }}</span></p>
                                        <a class="boton {{ $plan['destacado'] ? 'boton--pigmento' : 'boton--tinta' }} boton--ancho" href="{{ $elegir($plan, 'mensual') }}">
                                            Elegir {{ $plan['nombre'] }}<span class="solo-lectores">, pago mensual</span>
                                        </a>
                                    </div>
                                    <div class="plan__periodo plan__periodo--anual">
                                        <p class="plan__precio">
                                            <span class="plan__monto cifra">{{ $simbolo }}{{ $precio($plan['anual_por_mes']) }}</span>
                                            <span class="plan__unidad">USD/mes<br>+ IVA</span>
                                        </p>
                                        <p class="plan__nota plan__nota--anual">
                                            Un solo pago de <strong class="cifra">{{ $simbolo }}{{ $precio($plan['anual']) }}</strong> al año + IVA.
                                            Ahorra <strong class="cifra">{{ $simbolo }}{{ $precio($plan['ahorro_anual']) }}</strong>.
                                        </p>
                                        <a class="boton {{ $plan['destacado'] ? 'boton--pigmento' : 'boton--tinta' }} boton--ancho" href="{{ $elegir($plan, 'anual') }}">
                                            Elegir {{ $plan['nombre'] }}<span class="solo-lectores">, pago anual</span>
                                        </a>
                                    </div>
                                    @if ($whatsapp)
                                        <a class="plan__whatsapp" href="{{ $wa("Hola, me interesa el plan {$plan['nombre']} de {$marca}.") }}" target="_blank" rel="noopener">
                                            o consulte por WhatsApp<span class="solo-lectores"> sobre el plan {{ $plan['nombre'] }} (se abre en otra pestaña)</span>
                                        </a>
                                    @endif

                                    <div class="plan__usuarios">
                                        <h4><span class="cifra">{{ $plan['total_usuarios'] }}</span> usuarios incluidos</h4>
                                        <ul>
                                            @foreach ($plan['usuarios'] as $rol => $cantidad)
                                                <li>
                                                    <span class="plan__rol">{{ $cantidad === 1 ? $roles[$rol]['nombre'] : $roles[$rol]['plural'] }}</span>
                                                    <span class="piezas piezas--plan" aria-hidden="true">
                                                        @for ($i = 1; $i <= $cantidad; $i++)<i class="pieza pieza--llena"></i>@endfor
                                                    </span>
                                                    <span class="plan__cantidad cifra">{{ $cantidad }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                        <p class="plan__extra">Usuario extra, cualquier rol <strong class="cifra">{{ $simbolo }}{{ $precio($plan['usuario_extra']) }}/mes</strong></p>
                                    </div>

                                    <div class="plan__incluye">
                                        @if (! empty($plan['incluye_anterior']))
                                            <p class="plan__anterior">{{ $plan['incluye_anterior'] }}</p>
                                        @endif
                                        <ul>
                                            @foreach (array_slice($plan['incluye'], 0, 4) as $funcion)
                                                <li>{{ $funcion }}</li>
                                            @endforeach
                                        </ul>
                                        @if (count($plan['incluye']) > 4)
                                            <p class="plan__mas">y {{ count($plan['incluye']) - 4 }} más en la comparación completa</p>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        </li>
                    @endforeach
                </ul>

                {{-- Comparación detallada, plegada --}}
                <details class="comparacion">
                    <summary>Ver la comparación completa @include('inicio.icono', ['n' => 'chevron', 'clase' => 'comparacion__flecha'])</summary>
                    <div class="comparacion__marco" tabindex="0" role="region" aria-label="Tabla comparativa de planes">
                        <table>
                            <caption class="solo-lectores">Funciones incluidas en cada plan</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Función</th>
                                    @foreach ($planes as $plan)
                                        <th scope="col" class="{{ $plan['destacado'] ? 'columna-destacada' : '' }}">{{ $plan['nombre'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <th scope="row">Usuarios incluidos</th>
                                    @foreach ($planes as $plan)
                                        <td class="{{ $plan['destacado'] ? 'columna-destacada' : '' }}">
                                            <span class="cifra">{{ $plan['total_usuarios'] }}</span>
                                            <span class="comparacion__detalle">{{ collect($plan['usuarios'])->map(fn ($n, $rol) => $n . ' ' . mb_strtolower($n === 1 ? $roles[$rol]['nombre'] : $roles[$rol]['plural']))->implode(', ') }}</span>
                                        </td>
                                    @endforeach
                                </tr>
                                @foreach ($comparacion as $fila)
                                    <tr>
                                        <th scope="row">{{ $fila[0] }}</th>
                                        @foreach (array_values($planes) as $i => $plan)
                                            @php($valor = $fila[$i + 1])
                                            <td class="{{ $plan['destacado'] ? 'columna-destacada' : '' }}">
                                                @if ($valor === true)
                                                    @include('inicio.icono', ['n' => 'check', 'clase' => 'icono--si'])<span class="solo-lectores">Incluido</span>
                                                @elseif ($valor === false)
                                                    @include('inicio.icono', ['n' => 'menos', 'clase' => 'icono--no'])<span class="solo-lectores">No incluido</span>
                                                @else
                                                    {{ $valor }}
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </section>

        {{-- ============================================================ Preguntas --}}
        <section id="preguntas" class="seccion" aria-labelledby="preguntas-titulo">
            <div class="contenedor preguntas__rejilla">
                <header class="seccion__cabecera">
                    <h2 id="preguntas-titulo">Antes de decidir</h2>
                    <p>Lo que más nos preguntan los dueños de restaurantes.</p>
                </header>
                <div class="preguntas">
                    @foreach ($preguntas as [$pregunta, $respuesta])
                        <details class="pregunta">
                            <summary>{{ $pregunta }} @include('inicio.icono', ['n' => 'mas', 'clase' => 'pregunta__signo'])</summary>
                            <p>{{ $respuesta }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ============================================================ Cierre --}}
        <section id="contacto" class="cierre" aria-labelledby="contacto-titulo">
            @include('inicio.baldosa', ['id' => 'cierre', 'nivel' => 3, 'clase' => 'cierre__piso'])
            <div class="contenedor cierre__rejilla">
                <div class="cierre__placa">
                    <h2 id="contacto-titulo">Su restaurante, en orden desde la primera semana</h2>
                    @if ($correoVentas || $whatsapp)
                        <p>Escríbanos: le ayudamos a elegir el plan y a cargar su menú. Sin permanencia en el plan mensual.</p>
                        <div class="cierre__acciones">
                            @if ($whatsapp)
                                <a class="boton boton--pigmento boton--grande" href="{{ $wa("Hola, quiero empezar con {$marca}.") }}" target="_blank" rel="noopener">
                                    Escribir por WhatsApp<span class="solo-lectores"> (se abre en otra pestaña)</span>
                                </a>
                            @endif
                            @if ($correoVentas)
                                <a class="boton boton--trazo boton--grande" href="mailto:{{ $correoVentas }}?subject={{ rawurlencode($marca . ': quiero empezar') }}">
                                    Hablar con ventas por correo
                                </a>
                            @endif
                        </div>
                        <ul class="cierre__datos">
                            @if ($waVisible)<li>WhatsApp <a class="cifra" href="{{ $wa("Hola, quiero empezar con {$marca}.") }}" target="_blank" rel="noopener">{{ $waVisible }}</a></li>@endif
                            @if ($correoVentas)<li>Correo <a href="mailto:{{ $correoVentas }}">{{ $correoVentas }}</a></li>@endif
                        </ul>
                    @else
                        <p>Elija su plan y empiece hoy. Si ya tiene una cuenta, ingrese al sistema.</p>
                        <div class="cierre__acciones">
                            <a class="boton boton--pigmento boton--grande" href="#planes">Ver planes</a>
                            <a class="boton boton--trazo boton--grande" href="{{ route('login') }}">Ingresar al sistema</a>
                        </div>
                    @endif
                </div>
            </div>
        </section>
    </main>

    {{-- ============================================================ Pie --}}
    <footer class="pie">
        <div class="contenedor pie__fila">
            <div>
                <img class="pie__logo" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="{{ $marca }}" width="157" height="48" loading="lazy">
                <p>© {{ now()->year }} {{ $marca }}@if ($correoVentas) · <a href="mailto:{{ $correoVentas }}">{{ $correoVentas }}</a>@endif</p>
            </div>
            <nav aria-label="Legal">
                <a href="{{ route('legal.terminos') }}">Términos y condiciones</a>
                <a href="{{ route('legal.privacidad') }}">Privacidad</a>
                <a href="{{ route('login') }}">Ingresar</a>
            </nav>
        </div>
    </footer>

    {{-- Barra fija en celulares: el plan recomendado siempre a mano --}}
    <div class="barra-movil" data-barra-movil hidden>
        <p><strong>{{ $destacado['nombre'] }}</strong> <span class="cifra">{{ $simbolo }}{{ $precio($destacado['mensual']) }}</span> USD/mes + IVA</p>
        <a class="boton boton--pigmento boton--compacto" href="#planes">Ver planes</a>
    </div>
</body>

</html>
