@php
    $precio = fn ($valor) => fmod((float) $valor, 1.0) == 0.0 ? number_format($valor, 0, '.', ',') : number_format($valor, 2, '.', ',');
    $elegir = function (array $plan, string $periodo) use ($correoVentas, $marca) {
        if (! $correoVentas) {
            return '#contacto';
        }
        $asunto = "{$marca}: plan {$plan['nombre']} ({$periodo})";

        return 'mailto:' . $correoVentas . '?subject=' . rawurlencode($asunto);
    };
    $minimo = min(array_column($planes, 'anual_por_mes'));
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F766E">
    <meta name="description" content="{{ $marca }}: sistema para restaurantes con pedidos por mesa, pantalla de cocina, caja, inventario y reportes. Planes mensuales y anuales desde {{ $simbolo }}{{ $precio($minimo) }} al mes.">
    <title>{{ $marca }} · Sistema para restaurantes</title>
    <link rel="icon" href="{{ asset('img/marca/arqenta-favicon.svg') }}" type="image/svg+xml">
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
                <img class="logo__imagen" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="" width="137" height="46">
            </a>

            <nav class="navegacion" aria-label="Secciones">
                <a href="#funciones">Funciones</a>
                <a href="#planes">Planes</a>
                <a href="#preguntas">Preguntas</a>
            </nav>

            <div class="encabezado__acciones">
                <a class="boton boton--fantasma" href="{{ route('login') }}">Ingresar</a>
                <a class="boton boton--primario boton--compacto" href="#planes">Ver planes</a>
            </div>
        </div>
    </header>

    <main id="contenido">
        {{-- ============================================================ Héroe --}}
        <section class="heroe" aria-labelledby="heroe-titulo">
            <div class="heroe__fondo" aria-hidden="true"></div>
            <div class="contenedor heroe__rejilla">
                <div class="heroe__texto">
                    <p class="etiqueta">Sistema para restaurantes</p>
                    <h1 id="heroe-titulo">Del pedido a la cocina y a la caja, sin libretas ni carreras.</h1>
                    <p class="heroe__bajada">
                        El mesero toma el pedido en el celular, la cocina lo ve al instante en su pantalla y la caja
                        cobra con IVA y servicio calculados. Usted ve las ventas y el inventario en tiempo real.
                    </p>
                    <div class="heroe__acciones">
                        <a class="boton boton--acento boton--grande" href="#planes">
                            Ver planes y precios @include('inicio.icono', ['n' => 'flecha'])
                        </a>
                        <a class="boton boton--secundario boton--grande" href="#funciones">Cómo funciona</a>
                    </div>
                    <ul class="heroe__garantias">
                        <li>@include('inicio.icono', ['n' => 'check']) Sin permanencia en el plan mensual</li>
                        <li>@include('inicio.icono', ['n' => 'check']) Celular, tablet o computadora</li>
                        <li>@include('inicio.icono', ['n' => 'check']) Respaldos automáticos diarios</li>
                    </ul>
                </div>

                {{-- Ilustración del flujo: decorativa, el texto de al lado ya lo explica --}}
                <div class="heroe__visual" aria-hidden="true">
                    <div class="vidrio tarjeta-demo tarjeta-demo--pedido">
                        <div class="tarjeta-demo__cabecera">
                            <span class="punto punto--azul"></span> Mesa 4 · Pedido #128
                        </div>
                        <ul class="tarjeta-demo__lista">
                            <li><span>2 × Casado con pollo</span><span>₡9 800</span></li>
                            <li><span>1 × Arroz con camarones</span><span>₡6 500</span></li>
                            <li><span>3 × Fresco de cas</span><span>₡3 600</span></li>
                        </ul>
                        <div class="tarjeta-demo__total"><span>Total con IVA y servicio</span><strong>₡24 600</strong></div>
                    </div>
                    <div class="vidrio tarjeta-demo tarjeta-demo--cocina">
                        @include('inicio.icono', ['n' => 'cocina'])
                        <div>
                            <strong>Cocina caliente</strong>
                            <span>Pedido #128 en preparación</span>
                        </div>
                    </div>
                    <div class="vidrio tarjeta-demo tarjeta-demo--caja">
                        @include('inicio.icono', ['n' => 'grafico'])
                        <div>
                            <strong>Ventas de hoy</strong>
                            <span>₡486 200 · 41 pedidos</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================ Funciones --}}
        <section id="funciones" class="seccion" aria-labelledby="funciones-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera">
                    <p class="etiqueta">Cada puesto con su pantalla</p>
                    <h2 id="funciones-titulo">Todo el restaurante conectado</h2>
                    <p>Cada persona ve solo lo que necesita para su trabajo, con permisos por rol.</p>
                </header>

                <ul class="funciones">
                    @foreach ([
                        ['bandeja', 'Meseros', 'Toman el pedido en la mesa desde el celular y lo envían a cocina con un toque, sin ir y venir.'],
                        ['cocina', 'Cocina', 'Una pantalla por estación con los pedidos en orden de llegada y lo que falta por preparar.'],
                        ['caja', 'Caja', 'Cobro en efectivo, tarjeta o SINPE Móvil, cuentas divididas y tiquetes con IVA y servicio.'],
                        ['inventario', 'Inventario', 'Cada venta descuenta los insumos de su receta y le avisa antes de quedarse sin existencias.'],
                        ['grafico', 'Reportes', 'Ventas por día, producto y método de pago para decidir con datos, no con corazonadas.'],
                        ['escudo', 'Seguridad', 'Verificación en dos pasos, bitácora de cambios y respaldos cifrados de su información.'],
                    ] as [$icono, $titulo, $texto])
                        <li class="funcion">
                            <span class="funcion__icono">@include('inicio.icono', ['n' => $icono])</span>
                            <h3>{{ $titulo }}</h3>
                            <p>{{ $texto }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- ============================================================ Planes --}}
        <section id="planes" class="seccion seccion--suave planes" aria-labelledby="planes-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera">
                    <p class="etiqueta">Planes y precios</p>
                    <h2 id="planes-titulo">Un plan para cada tamaño de restaurante</h2>
                    <p>Todos incluyen las cuentas de su personal por rol. ¿Necesita más? Agregue usuarios cuando quiera.</p>
                </header>

                <fieldset class="periodo">
                    <legend class="solo-lectores">Forma de pago</legend>
                    <input type="radio" name="periodo" id="periodo-mensual" value="mensual" checked>
                    <label for="periodo-mensual">Mensual</label>
                    <input type="radio" name="periodo" id="periodo-anual" value="anual">
                    <label for="periodo-anual">Anual <span class="periodo__ahorro">{{ $mesesGratis }} meses gratis</span></label>
                </fieldset>
                <p class="solo-lectores" id="anuncio-periodo" aria-live="polite"></p>

                <ul class="planes__lista">
                    @foreach ($planes as $plan)
                        <li class="plan {{ $plan['destacado'] ? 'plan--destacado' : '' }}">
                            <article aria-labelledby="plan-{{ $plan['clave'] }}">
                                @if ($plan['destacado'])
                                    <p class="plan__insignia">Más elegido</p>
                                @endif
                                <h3 id="plan-{{ $plan['clave'] }}" class="plan__nombre">{{ $plan['nombre'] }}</h3>
                                <p class="plan__descripcion">{{ $plan['descripcion'] }}</p>

                                <div class="plan__periodo plan__periodo--mensual">
                                    <p class="plan__precio">
                                        <span class="plan__monto">{{ $simbolo }}{{ $precio($plan['mensual']) }}</span>
                                        <span class="plan__unidad">/mes</span>
                                    </p>
                                    <p class="plan__nota">Se cobra mes a mes · más IVA</p>
                                    <a class="boton {{ $plan['destacado'] ? 'boton--acento' : 'boton--primario' }} boton--ancho" href="{{ $elegir($plan, 'mensual') }}">
                                        Elegir {{ $plan['nombre'] }}<span class="solo-lectores">, pago mensual</span>
                                    </a>
                                </div>
                                <div class="plan__periodo plan__periodo--anual">
                                    <p class="plan__precio">
                                        <span class="plan__monto">{{ $simbolo }}{{ $precio($plan['anual_por_mes']) }}</span>
                                        <span class="plan__unidad">/mes</span>
                                    </p>
                                    <p class="plan__nota">
                                        {{ $simbolo }}{{ $precio($plan['anual']) }} al año · ahorra
                                        <strong>{{ $simbolo }}{{ $precio($plan['ahorro_anual']) }}</strong> · más IVA
                                    </p>
                                    <a class="boton {{ $plan['destacado'] ? 'boton--acento' : 'boton--primario' }} boton--ancho" href="{{ $elegir($plan, 'anual') }}">
                                        Elegir {{ $plan['nombre'] }}<span class="solo-lectores">, pago anual</span>
                                    </a>
                                </div>

                                <div class="plan__usuarios">
                                    <h4>
                                        @include('inicio.icono', ['n' => 'usuarios'])
                                        {{ $plan['total_usuarios'] }} usuarios incluidos
                                    </h4>
                                    <ul>
                                        @foreach ($plan['usuarios'] as $rol => $cantidad)
                                            <li>
                                                <span class="plan__rol">@include('inicio.icono', ['n' => $roles[$rol]['icono']]) {{ $cantidad === 1 ? $roles[$rol]['nombre'] : $roles[$rol]['plural'] }}</span>
                                                <span class="plan__cantidad">{{ $cantidad }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <p class="plan__extra">
                                        @include('inicio.icono', ['n' => 'mas'])
                                        Usuario extra, cualquier rol <strong>{{ $simbolo }}{{ $precio($plan['usuario_extra']) }}/mes</strong>
                                    </p>
                                </div>

                                <div class="plan__incluye">
                                    @if (! empty($plan['incluye_anterior']))
                                        <p class="plan__anterior">{{ $plan['incluye_anterior'] }}</p>
                                    @endif
                                    <ul>
                                        @foreach ($plan['incluye'] as $funcion)
                                            <li>@include('inicio.icono', ['n' => 'check']) {{ $funcion }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </article>
                        </li>
                    @endforeach
                </ul>

                <p class="planes__aviso">Precios en dólares estadounidenses. Se puede pagar en colones al tipo de cambio del día.</p>

                {{-- Comparación detallada --}}
                <div class="comparacion">
                    <h3 class="comparacion__titulo">Compare los planes</h3>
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
                                            {{ $plan['total_usuarios'] }}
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
                </div>
            </div>
        </section>

        {{-- ============================================================ Preguntas --}}
        <section id="preguntas" class="seccion" aria-labelledby="preguntas-titulo">
            <div class="contenedor contenedor--angosto">
                <header class="seccion__cabecera">
                    <p class="etiqueta">Preguntas frecuentes</p>
                    <h2 id="preguntas-titulo">Antes de decidir</h2>
                </header>
                <div class="preguntas">
                    @foreach ($preguntas as [$pregunta, $respuesta])
                        <details class="pregunta">
                            <summary>{{ $pregunta }} @include('inicio.icono', ['n' => 'chevron', 'clase' => 'pregunta__flecha'])</summary>
                            <p>{{ $respuesta }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ============================================================ Llamado final --}}
        <section id="contacto" class="seccion" aria-labelledby="contacto-titulo">
            <div class="contenedor">
                <div class="llamado">
                    <h2 id="contacto-titulo">Su restaurante, en orden desde la primera semana</h2>
                    @if ($correoVentas)
                        <p>Escríbanos y le ayudamos a elegir el plan y a cargar su menú.</p>
                        <div class="llamado__acciones">
                            <a class="boton boton--acento boton--grande" href="mailto:{{ $correoVentas }}?subject={{ rawurlencode($marca . ': quiero empezar') }}">
                                Hablar con ventas @include('inicio.icono', ['n' => 'flecha'])
                            </a>
                            <a class="boton boton--claro boton--grande" href="#planes">Ver planes otra vez</a>
                        </div>
                    @else
                        <p>Elija su plan y empiece hoy. Si ya tiene una cuenta, ingrese al sistema.</p>
                        <div class="llamado__acciones">
                            <a class="boton boton--acento boton--grande" href="#planes">Ver planes</a>
                            <a class="boton boton--claro boton--grande" href="{{ route('login') }}">Ingresar al sistema</a>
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
                <img class="pie__logo" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="{{ $marca }}" width="101" height="34" loading="lazy">
                <p>© {{ now()->year }} {{ $marca }}@if ($correoVentas) · <a href="mailto:{{ $correoVentas }}">{{ $correoVentas }}</a>@endif</p>
            </div>
            <nav aria-label="Legal">
                <a href="{{ route('legal.terminos') }}">Términos y condiciones</a>
                <a href="{{ route('legal.privacidad') }}">Privacidad</a>
                <a href="{{ route('login') }}">Ingresar</a>
            </nav>
        </div>
    </footer>
</body>

</html>
