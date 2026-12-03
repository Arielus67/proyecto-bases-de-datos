@php
    $precio = fn ($valor) => fmod((float) $valor, 1.0) == 0.0 ? number_format($valor, 0, '.', ',') : number_format($valor, 2, '.', ',');
    $conIva = fn ($valor) => number_format(round($valor * (1 + $iva / 100), 2), 2, '.', ',');
    $wa = fn (string $texto) => $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode($texto) : null;
    $waVisible = $whatsapp ? '+' . substr($whatsapp, 0, 3) . ' ' . substr($whatsapp, 3, 4) . ' ' . substr($whatsapp, 7) : null;
    $minimo = min(array_column($planes, 'anual_por_mes'));
    $destacado = collect($planes)->firstWhere('destacado', true) ?? reset($planes);
    $contratar = fn (string $clave, string $periodo = 'mensual', int $extra = 0) => route('contratar.formulario', ['plan' => $clave, 'periodo' => $periodo, 'extra' => $extra]);

    // «Arme su equipo»: datos para el script y estado inicial dibujado en el servidor
    $rolesEquipo = ['mesero', 'cajero', 'cocina'];
    $equipoInicial = ['mesero' => 3, 'cajero' => 1, 'cocina' => 2];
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

    // Pantallas completas del sistema (capturas reales con datos de demostración)
    $pantallas = [
        ['caja', 'Caja', 'Se cobra en efectivo, tarjeta o SINPE Móvil, y sale el tiquete con el IVA y el servicio ya calculados.'],
        ['menu', 'Menú', 'Si cambia un precio, los meseros lo ven de inmediato. Cada plato con su foto y su categoría.'],
        ['inventario', 'Inventario', 'Cada plato vendido rebaja lo que lleva su receta, y le avisa antes de que algo se acabe.'],
        ['reportes', 'Reportes', 'Cuánto vendió hoy o en el mes, qué plato sale más y cuánto entró por SINPE. Se descarga para abrir en Excel.'],
    ];
    $abrirPago = $errors->any() || session('pago_error');

    // Lo que hace cada puesto (capacidades reales del sistema)
    $puestos = [
        ['bandeja', 'Salón', [
            'Pedidos por mesa desde el celular o la tablet',
            'Notas por plato: sin cebolla, término, alergias',
            'Ve qué mesas están libres y cuáles ocupadas',
        ]],
        ['cocina', 'Cocina', [
            'La comanda aparece con las notas de cada plato',
            'Iniciar preparación y marcar listo con un toque',
            'Avisa al mesero cuando el pedido está listo',
        ]],
        ['caja', 'Caja', [
            'Efectivo, tarjeta y SINPE Móvil en un mismo cobro',
            'Tiquete en impresora térmica por Bluetooth o USB',
            'Sigue cobrando en efectivo si se cae internet',
        ]],
        ['grafico', 'Administración', [
            'Ventas por día, producto y método de pago',
            'Inventario con recetas y alertas de existencias',
            'Turnos de caja, roles y permisos por persona',
        ]],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#FFFFFF">
    <meta name="description" content="{{ $marca }}: sistema para restaurantes con pedidos por mesa, pantalla de cocina, caja, inventario y reportes. Planes mensuales y anuales desde {{ $simbolo }}{{ $precio($minimo) }} al mes.">
    <title>{{ $marca }} · Sistema para restaurantes</title>
    @php
        $descripcionSeo = "{$marca}: sistema para restaurantes con pedidos por mesa, pantalla de cocina, caja, inventario y reportes. Planes mensuales y anuales desde {$simbolo}{$precio($minimo)} al mes.";
        // Datos estructurados para Google: el software, sus planes y la empresa
        $datosSeo = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'SoftwareApplication',
                    'name' => $marca,
                    'url' => route('inicio'),
                    'applicationCategory' => 'BusinessApplication',
                    'applicationSubCategory' => 'Punto de venta para restaurantes',
                    'operatingSystem' => 'Web, Android, iOS, Windows, macOS',
                    'inLanguage' => 'es-CR',
                    'description' => $descripcionSeo,
                    'image' => asset('img/sistema/salon.jpg'),
                    'offers' => collect($planes)->map(fn ($p) => [
                        '@type' => 'Offer',
                        'name' => 'Plan ' . $p['nombre'],
                        'price' => (string) $p['mensual'],
                        'priceCurrency' => 'USD',
                        'url' => route('inicio') . '#plan-' . $p['clave'],
                    ])->values()->all(),
                ],
                array_filter([
                    '@type' => 'Organization',
                    'name' => $marca,
                    'url' => route('inicio'),
                    'logo' => asset('img/marca/arqenta-system-logo.svg'),
                    'email' => $correoVentas ?: null,
                    'telephone' => $whatsapp ? '+' . $whatsapp : null,
                    'areaServed' => 'CR',
                ]),
            ],
        ];
    @endphp
    <link rel="canonical" href="{{ route('inicio') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $marca }}">
    <meta property="og:locale" content="es_CR">
    <meta property="og:url" content="{{ route('inicio') }}">
    <meta property="og:title" content="{{ $marca }} · Sistema para restaurantes">
    <meta property="og:description" content="{{ $descripcionSeo }}">
    <meta property="og:image" content="{{ asset('img/sistema/salon.jpg') }}">
    <meta property="og:image:width" content="1440">
    <meta property="og:image:height" content="900">
    <meta property="og:image:alt" content="Pantalla del salón de {{ $marca }}: mesas y el pedido de una mesa">
    <meta name="twitter:card" content="summary_large_image">
    <script type="application/ld+json">@json($datosSeo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
    <link rel="icon" href="{{ asset('img/marca/arqenta-favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('vendor/fuentes/schibsted-grotesk-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('img/sistema/salon.jpg') }}" as="image">
    <link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}?v={{ @filemtime(public_path('vendor/fuentes/fuentes.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/paginas/inicio.css') }}?v={{ @filemtime(public_path('css/paginas/inicio.css')) }}">
    <script src="{{ asset('js/paginas/inicio.js') }}?v={{ @filemtime(public_path('js/paginas/inicio.js')) }}" defer></script>
    <script src="{{ asset('js/paginas/pago.js') }}?v={{ @filemtime(public_path('js/paginas/pago.js')) }}" defer></script>
</head>

<body class="comercial">
    <a class="saltar" href="#contenido">Saltar al contenido</a>

    {{-- ============================================================ Encabezado --}}
    <header class="encabezado" data-encabezado>
        <div class="contenedor encabezado__fila">
            <a class="logo" href="{{ route('inicio') }}" aria-label="{{ $marca }}, inicio">
                <img class="logo__imagen" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="" width="157" height="48">
            </a>

            <nav class="navegacion" aria-label="Secciones">
                <a href="#sistema">El sistema</a>
                <a href="#funciones">Funciones</a>
                <a href="#planes">Planes</a>
                <a href="#preguntas">Preguntas</a>
            </nav>

            <div class="encabezado__acciones">
                @if ($cliente)
                    <a class="enlace-ingresar" href="{{ route('mi-plan') }}">Mi plan</a>
                @endif
                <a class="enlace-ingresar" href="{{ route('login') }}">Ingresar</a>
                <a class="boton boton--accion boton--compacto" href="#planes">Ver planes</a>
            </div>
        </div>
    </header>

    <main id="contenido">
        {{-- ============================================================ Héroe --}}
        <section class="heroe" aria-labelledby="heroe-titulo">
            <div class="contenedor heroe__texto">
                <h1 id="heroe-titulo">Deje la libreta. El pedido llega solo a la cocina.</h1>
                <p class="heroe__bajada">
                    El mesero anota en el celular y la cocina lo ve en su pantalla al momento. La caja cobra con el
                    IVA y el 10&nbsp;% de servicio ya sumados, y usted revisa cómo van las ventas desde donde esté.
                </p>
                <div class="heroe__acciones">
                    <a class="boton boton--accion boton--grande" href="#planes">Ver planes y precios @include('inicio.icono', ['n' => 'flecha'])</a>
                    <a class="boton boton--borde boton--grande" href="#sistema">Ver el sistema</a>
                </div>
                <ul class="heroe__garantias">
                    <li>@include('inicio.icono', ['n' => 'check']) Sin permanencia en el plan mensual</li>
                    <li>@include('inicio.icono', ['n' => 'check']) Sirve en el celular que ya tiene</li>
                    <li>@include('inicio.icono', ['n' => 'check']) Factura electrónica de Hacienda</li>
                </ul>
                @if ($whatsapp)
                    <p class="heroe__contacto">
                        ¿Prefiere preguntar antes? <a href="{{ $wa("Hola, tengo una consulta sobre {$marca}.") }}" target="_blank" rel="noopener">@include('inicio.icono', ['n' => 'whatsapp']) Escríbanos por WhatsApp<span class="solo-lectores"> (se abre en otra pestaña)</span></a>
                    </p>
                @endif
            </div>

            <div class="contenedor heroe__producto">
                <figure class="ventana-navegador ventana-navegador--heroe">
                    <div class="ventana-navegador__barra" aria-hidden="true"><i></i><i></i><i></i><span>arqenta.app/mesero</span></div>
                    <img src="{{ asset('img/sistema/salon.jpg') }}" width="1440" height="900" fetchpriority="high"
                        alt="Pantalla completa del salón: mesas del restaurante y el pedido de la mesa 4 con sus platos, subtotal, IVA y servicio">
                </figure>
            </div>
        </section>

        {{-- ============================================================ El sistema (pantallas completas) --}}
        <section id="sistema" class="seccion seccion--niebla" aria-labelledby="sistema-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera seccion__cabecera--centro">
                    <h2 id="sistema-titulo">Así se ve por dentro</h2>
                    <p>Son pantallas del sistema tal cual, con un restaurante de prueba. Cada persona entra con su propio usuario y solo ve lo que le toca.</p>
                </header>

                <div class="galeria" data-galeria>
                    <div class="galeria__pestanas" role="tablist" aria-label="Pantallas del sistema" hidden>
                        @foreach ($pantallas as $i => [$clave, $nombre])
                            <button type="button" class="galeria__pestana" role="tab" id="pestana-{{ $clave }}" aria-controls="pantalla-{{ $clave }}"
                                aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? '0' : '-1' }}">{{ $nombre }}</button>
                        @endforeach
                    </div>

                    @foreach ($pantallas as $i => [$clave, $nombre, $texto])
                        <section class="galeria__panel" id="pantalla-{{ $clave }}" role="tabpanel" aria-labelledby="pestana-{{ $clave }}" aria-label="{{ $nombre }}">
                            <h3 class="galeria__titulo">{{ $nombre }}</h3>
                            <p class="galeria__texto">{{ $texto }}</p>
                            <figure class="ventana-navegador">
                                <div class="ventana-navegador__barra" aria-hidden="true"><i></i><i></i><i></i></div>
                                <img src="{{ asset('img/sistema/' . $clave . '.jpg') }}" width="1440" height="900" loading="{{ $i === 0 ? 'eager' : 'lazy' }}" decoding="async"
                                    alt="Pantalla completa de {{ mb_strtolower($nombre) }} del sistema con datos de demostración">
                            </figure>
                        </section>
                    @endforeach
                </div>
                <p class="nota-centro">Pantallas reales del sistema con un restaurante y datos de demostración.</p>
            </div>
        </section>

        {{-- ============================================================ Funciones por puesto --}}
        <section id="funciones" class="seccion" aria-labelledby="funciones-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera">
                    <h2 id="funciones-titulo">Lo que hace cada quien</h2>
                    <p>Mesero, cocina y caja trabajan sobre el mismo pedido, sin papelitos de por medio. Usted ve todo desde la administración.</p>
                </header>

                <ul class="puestos">
                    @foreach ($puestos as [$icono, $nombre, $tareas])
                        <li class="puesto">
                            <h3 class="puesto__nombre">@include('inicio.icono', ['n' => $icono]) {{ $nombre }}</h3>
                            <ul class="puesto__tareas">
                                @foreach ($tareas as $tarea)
                                    <li>@include('inicio.icono', ['n' => 'check']) {{ $tarea }}</li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>

                <div class="hacienda">
                    <span class="hacienda__icono">@include('inicio.icono', ['n' => 'tiquete'])</span>
                    <div>
                        <h3 class="hacienda__titulo">Factura electrónica de Hacienda en todos los planes</h3>
                        <p>Al cobrar, el sistema firma la factura o el tiquete electrónico (versión 4.4) y lo manda a Hacienda. Si en ese momento no hay internet, lo envía apenas vuelva. Usted solo pone su usuario de ATV y su llave criptográfica.</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================ Acompañamiento --}}
        <section id="acompanamiento" class="seccion seccion--niebla" aria-labelledby="acompanamiento-titulo">
            <div class="contenedor acompanamiento">
                <header class="seccion__cabecera">
                    <h2 id="acompanamiento-titulo">Le ayudamos a arrancar</h2>
                    <p>Cuando nos escribe, le contesta una persona. Vemos con usted cómo trabaja su restaurante y le dejamos el sistema listo para el primer servicio.</p>
                    @if ($whatsapp)
                        <a class="boton boton--borde acompanamiento__boton" href="{{ $wa("Hola, quiero empezar con {$marca}. ¿Me ayudan a configurarlo?") }}" target="_blank" rel="noopener">
                            @include('inicio.icono', ['n' => 'whatsapp']) Escribirnos por WhatsApp<span class="solo-lectores"> (se abre en otra pestaña)</span>
                        </a>
                    @endif
                </header>

                <ol class="pasos">
                    <li class="paso">
                        <span class="paso__numero cifra" aria-hidden="true">1</span>
                        <div>
                            <h3>Elija su plan y escríbanos</h3>
                            <p>Por WhatsApp o correo. Cuéntenos cuántas mesas y cuánto personal tiene, y le decimos qué plan le sirve.</p>
                        </div>
                    </li>
                    <li class="paso">
                        <span class="paso__numero cifra" aria-hidden="true">2</span>
                        <div>
                            <h3>Activamos su restaurante el mismo día</h3>
                            <p>Le pasamos su acceso de administrador y creamos los usuarios de su gente: meseros, cocina y caja.</p>
                        </div>
                    </li>
                    <li class="paso">
                        <span class="paso__numero cifra" aria-hidden="true">3</span>
                        <div>
                            <h3>Cargamos su menú con usted</h3>
                            <p>Platos, precios y factura electrónica. En el plan Premium, además, vamos a instalarlo y le enseñamos a su personal a usarlo.</p>
                        </div>
                    </li>
                </ol>
            </div>
        </section>

        {{-- ============================================================ Arme su equipo --}}
        <section class="seccion" aria-labelledby="armador-titulo">
            <div class="contenedor">
                <form class="armador" id="armador" action="{{ route('contratar.formulario') }}" method="GET"
                    data-planes="{{ $datosArmador->toJson() }}" data-simbolo="{{ $simbolo }}" data-iva="{{ $iva }}">
                    <div class="armador__cuerpo">
                        <h2 id="armador-titulo">¿Qué plan le alcanza?</h2>
                        <p class="armador__ayuda">Cuente a las personas de cada puesto. Las cuentas de administrador ya vienen en todos los planes.</p>

                        <div class="armador__contadores">
                            @foreach ($rolesEquipo as $rol)
                                <div class="contador" data-rol="{{ $rol }}">
                                    <label class="contador__nombre" for="equipo-{{ $rol }}">
                                        @include('inicio.icono', ['n' => $roles[$rol]['icono']]) {{ $roles[$rol]['plural'] }}
                                    </label>
                                    <div class="paso-numero">
                                        <button type="button" class="paso-numero__boton" data-paso="-1" aria-controls="equipo-{{ $rol }}" aria-label="Quitar uno en {{ mb_strtolower($roles[$rol]['plural']) }}">@include('inicio.icono', ['n' => 'menos'])</button>
                                        <input class="paso-numero__valor cifra" type="number" inputmode="numeric" id="equipo-{{ $rol }}" name="{{ $rol }}" value="{{ $equipoInicial[$rol] }}" min="0" max="40">
                                        <button type="button" class="paso-numero__boton" data-paso="1" aria-controls="equipo-{{ $rol }}" aria-label="Agregar uno en {{ mb_strtolower($roles[$rol]['plural']) }}">@include('inicio.icono', ['n' => 'mas'])</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="armador__resultado" role="status" aria-live="polite" aria-atomic="true">
                        <p class="resultado__plan">Su equipo cabe en <span data-resultado="plan">{{ $inicial['plan']['nombre'] }}</span></p>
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
                        <input type="hidden" name="plan" value="{{ $inicial['plan']['clave'] }}" data-resultado="clave">
                        <button type="submit" class="boton boton--accion boton--grande boton--ancho" data-abrir-pago data-desde-armador>
                            @if ($pagoDisponible)
                                @include('inicio.icono', ['n' => 'tarjeta']) Pagar con tarjeta
                            @else
                                @include('inicio.icono', ['n' => 'whatsapp']) Contratar este plan
                            @endif
                        </button>
                        <a class="resultado__enlace" data-resultado="enlace" href="#plan-{{ $inicial['plan']['clave'] }}">Ver qué incluye el plan <span data-resultado="nombre">{{ $inicial['plan']['nombre'] }}</span></a>
                    </div>
                </form>
            </div>
        </section>

        {{-- ============================================================ Planes --}}
        <section id="planes" class="seccion seccion--niebla planes" aria-labelledby="planes-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera seccion__cabecera--centro">
                    <h2 id="planes-titulo">Planes con su personal incluido</h2>
                    <p>Cada plan trae las cuentas de su equipo por rol. Agregue usuarios de cualquier rol cuando quiera.</p>

                    <fieldset class="segmentado segmentado--grande periodo">
                        <legend class="solo-lectores">Forma de pago</legend>
                        <label><input type="radio" name="periodo-planes" value="mensual" checked><span>Mensual</span></label>
                        <label><input type="radio" name="periodo-planes" value="anual"><span>Anual <small>{{ $mesesGratis }} meses gratis</small></span></label>
                    </fieldset>
                    <p class="planes__moneda">Precios en dólares (USD) más IVA del {{ $precio($iva) }}&nbsp;%.</p>
                </header>
                <p class="solo-lectores" id="anuncio-periodo" aria-live="polite"></p>

                <ul class="planes__lista">
                    @foreach ($planes as $plan)
                        <li class="plan {{ $plan['destacado'] ? 'plan--destacado' : '' }}" id="plan-{{ $plan['clave'] }}">
                            <article aria-labelledby="plan-titulo-{{ $plan['clave'] }}">
                                <div class="plan__cabeza">
                                    <h3 id="plan-titulo-{{ $plan['clave'] }}" class="plan__nombre">{{ $plan['nombre'] }}</h3>
                                    @if ($plan['destacado'])
                                        <p class="plan__insignia">Recomendado</p>
                                    @endif
                                </div>
                                <p class="plan__descripcion">{{ $plan['descripcion'] }}</p>

                                @foreach (['mensual', 'anual'] as $periodo)
                                    <div class="plan__periodo plan__periodo--{{ $periodo }}">
                                        <p class="plan__precio">
                                            <span class="plan__monto cifra">{{ $simbolo }}{{ $precio($periodo === 'anual' ? $plan['anual_por_mes'] : $plan['mensual']) }}</span>
                                            <span class="plan__unidad">USD/mes + IVA</span>
                                        </p>
                                        <p class="plan__nota">
                                            @if ($periodo === 'anual')
                                                Un pago de <span class="cifra">{{ $simbolo }}{{ $precio($plan['anual']) }}</span> al año. Ahorra <span class="cifra">{{ $simbolo }}{{ $precio($plan['ahorro_anual']) }}</span>.
                                            @else
                                                Con IVA: <span class="cifra">{{ $simbolo }}{{ $conIva($plan['mensual']) }}</span> al mes. Sin permanencia.
                                            @endif
                                        </p>
                                        <a class="boton {{ $plan['destacado'] ? 'boton--accion' : 'boton--oscuro' }} boton--ancho" href="{{ $contratar($plan['clave'], $periodo) }}"
                                            data-abrir-pago data-plan="{{ $plan['clave'] }}" data-periodo="{{ $periodo }}">
                                            Contratar {{ $plan['nombre'] }}<span class="solo-lectores">, pago {{ $periodo }}</span>
                                        </a>
                                    </div>
                                @endforeach

                                <div class="plan__usuarios">
                                    <p class="plan__subtitulo"><span class="cifra">{{ $plan['total_usuarios'] }}</span> usuarios incluidos</p>
                                    <ul>
                                        @foreach ($plan['usuarios'] as $rol => $cantidad)
                                            <li><span>{{ $cantidad === 1 ? $roles[$rol]['nombre'] : $roles[$rol]['plural'] }}</span><span class="cifra">{{ $cantidad }}</span></li>
                                        @endforeach
                                    </ul>
                                    <p class="plan__extra">Usuario extra, cualquier rol: <span class="cifra">{{ $simbolo }}{{ $precio($plan['usuario_extra']) }}</span>/mes</p>
                                </div>

                                <div class="plan__incluye">
                                    @if (! empty($plan['incluye_anterior']))
                                        <p class="plan__subtitulo">{{ $plan['incluye_anterior'] }}</p>
                                    @endif
                                    <ul>
                                        @foreach (array_slice($plan['incluye'], 0, 5) as $funcion)
                                            <li>@include('inicio.icono', ['n' => 'check']) {{ $funcion }}</li>
                                        @endforeach
                                    </ul>
                                    @if (count($plan['incluye']) > 5)
                                        <p class="plan__mas">y {{ count($plan['incluye']) - 5 }} más en la comparación</p>
                                    @endif
                                </div>
                            </article>
                        </li>
                    @endforeach
                </ul>

                {{-- Comparación detallada, plegada --}}
                <details class="comparacion">
                    <summary>Comparar todas las funciones @include('inicio.icono', ['n' => 'chevron', 'clase' => 'comparacion__flecha'])</summary>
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

                @if ($pagoDisponible)
                    <p class="planes__seguridad">@include('inicio.icono', ['n' => 'candado']) Pago con tarjeta en el formulario seguro de ONVO. Los datos de su tarjeta nunca pasan por nuestro sistema.</p>
                @else
                    <p class="planes__seguridad">@include('inicio.icono', ['n' => 'whatsapp']) Elija su plan y envíelo a nuestro equipo por WhatsApp: le ayudamos a activarlo el mismo día.</p>
                @endif
            </div>
        </section>

        {{-- ============================================================ Preguntas --}}
        <section id="preguntas" class="seccion" aria-labelledby="preguntas-titulo">
            <div class="contenedor preguntas__rejilla">
                <header class="seccion__cabecera">
                    <h2 id="preguntas-titulo">Preguntas frecuentes</h2>
                    <p>Lo que nos suelen preguntar antes de contratar.</p>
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
            <div class="contenedor cierre__rejilla">
                <div>
                    <h2 id="contacto-titulo">Hablemos de su restaurante</h2>
                    <p>{{ $pagoDisponible ? 'Puede contratar con tarjeta o escribirnos primero' : 'Escríbanos con el plan que le gustó' }}. Le ayudamos a escoger y a cargar el menú.</p>
                </div>
                <div class="cierre__acciones">
                    <a class="boton boton--claro boton--grande" href="{{ $contratar($destacado['clave']) }}" data-abrir-pago data-plan="{{ $destacado['clave'] }}" data-periodo="mensual">
                        @include('inicio.icono', ['n' => $pagoDisponible ? 'tarjeta' : 'whatsapp']) Contratar {{ $destacado['nombre'] }}
                    </a>
                </div>
                <ul class="cierre__datos">
                    @if ($waVisible)<li>WhatsApp <a class="cifra" href="{{ $wa("Hola, quiero empezar con {$marca}.") }}" target="_blank" rel="noopener">{{ $waVisible }}</a></li>@endif
                    @if ($correoVentas)<li>Correo <a href="mailto:{{ $correoVentas }}">{{ $correoVentas }}</a></li>@endif
                </ul>

                @if ($whatsapp)
                    {{-- Se muestra con JavaScript: arma el mensaje y abre WhatsApp (no se guarda nada en el servidor) --}}
                    <form class="contacto-rapido" data-contacto-rapido data-numero="{{ $whatsapp }}" data-marca="{{ $marca }}" hidden aria-labelledby="contacto-rapido-titulo" novalidate>
                        <div class="contacto-rapido__intro">
                            <h3 id="contacto-rapido-titulo">¿Prefiere que le escribamos?</h3>
                            <p>Ponga su nombre y se abre WhatsApp con el mensaje listo. Solo le da enviar.</p>
                        </div>
                        <div class="contacto-rapido__cuerpo">
                        <div class="contacto-rapido__campos">
                            <div class="campo">
                                <label for="contacto-nombre">Su nombre</label>
                                <input id="contacto-nombre" name="nombre" type="text" autocomplete="name" maxlength="80" required>
                            </div>
                            <div class="campo">
                                <label for="contacto-restaurante">Restaurante</label>
                                <input id="contacto-restaurante" name="restaurante" type="text" autocomplete="organization" maxlength="100">
                            </div>
                            <div class="campo campo--ancho">
                                <label for="contacto-consulta">¿En qué le ayudamos? <span class="contacto-rapido__opcional">(opcional)</span></label>
                                <input id="contacto-consulta" name="consulta" type="text" maxlength="200" placeholder="Por ejemplo: tenemos 8 mesas y 2 cajeras">
                            </div>
                        </div>
                        <p class="campo__error" id="contacto-rapido-error" data-contacto-error role="alert" hidden>Escriba su nombre para que sepamos a quién contestar.</p>
                        <button type="submit" class="boton boton--claro boton--grande boton--ancho">
                            @include('inicio.icono', ['n' => 'whatsapp']) Enviar por WhatsApp
                        </button>
                        </div>
                    </form>
                @endif
            </div>
        </section>
    </main>

    {{-- ============================================================ Pie --}}
    <footer class="pie">
        <div class="contenedor pie__rejilla">
            <div class="pie__marca">
                <img class="pie__logo" src="{{ asset('img/marca/arqenta-system-logo.svg') }}" alt="{{ $marca }}" width="131" height="40" loading="lazy">
                <p>Sistema para sodas, cafeterías y restaurantes, hecho en Costa Rica.</p>
            </div>

            <nav class="pie__columna" aria-label="Producto">
                <h2>Producto</h2>
                <ul>
                    <li><a href="#sistema">El sistema</a></li>
                    <li><a href="#funciones">Funciones</a></li>
                    <li><a href="#planes">Planes y precios</a></li>
                    <li><a href="#preguntas">Preguntas frecuentes</a></li>
                </ul>
            </nav>

            <div class="pie__columna pie__columna--contacto">
                <h2>Contacto</h2>
                <ul>
                    @if ($waVisible)<li><a href="{{ $wa("Hola, quiero información de {$marca}.") }}" target="_blank" rel="noopener">WhatsApp <span class="cifra">{{ $waVisible }}</span><span class="solo-lectores"> (se abre en otra pestaña)</span></a></li>@endif
                    @if ($correoVentas)<li><a href="mailto:{{ $correoVentas }}">{{ $correoVentas }}</a></li>@endif
                    <li>Costa Rica</li>
                </ul>
            </div>

            <nav class="pie__columna" aria-label="Cuenta y legal">
                <h2>Cuenta</h2>
                <ul>
                    <li><a href="{{ route('login') }}">Ingresar</a></li>
                    @if ($cliente)<li><a href="{{ route('mi-plan') }}">Mi plan</a></li>@endif
                    <li><a href="{{ route('legal.contratacion') }}">Condiciones de contratación</a></li>
                    <li><a href="{{ route('legal.privacidad') }}">Privacidad</a></li>
                </ul>
            </nav>
        </div>
        <div class="contenedor pie__base">
            <p>© {{ now()->year }} {{ $marca }}. Precios en dólares (USD) más IVA.</p>
        </div>
    </footer>

    {{-- Barra fija en celulares: el plan recomendado siempre a mano --}}
    <div class="barra-movil" data-barra-movil hidden>
        <p><strong>{{ $destacado['nombre'] }}</strong> <span class="cifra">{{ $simbolo }}{{ $precio($destacado['mensual']) }}</span> USD/mes + IVA</p>
        <a class="boton boton--accion boton--compacto" href="{{ $contratar($destacado['clave']) }}" data-abrir-pago data-plan="{{ $destacado['clave'] }}" data-periodo="mensual">Contratar</a>
    </div>

    {{-- ============================================================ Ventana de pago --}}
    <dialog class="dialogo-pago" id="dialogo-pago" aria-labelledby="pago-titulo" @if ($abrirPago) data-abrir-al-cargar @endif>
        <div class="dialogo-pago__cabeza">
            <div>
                <h2 id="pago-titulo">Contratar {{ $marca }}</h2>
                <p>{{ $pagoDisponible ? 'Revise su plan y pague con tarjeta en el formulario seguro de ONVO.' : 'Revise su plan y envíelo a nuestro equipo por WhatsApp o correo.' }}</p>
            </div>
            <button type="button" class="dialogo-pago__cerrar" data-cerrar-pago aria-label="Cerrar la ventana de pago">@include('inicio.icono', ['n' => 'cerrar'])</button>
        </div>
        @include('contratar.ventana', [
            'titulo' => 'pago-titulo',
            'seleccion' => ['plan' => $destacado['clave'], 'periodo' => 'mensual', 'extra' => 0],
        ])
    </dialog>
</body>

</html>
