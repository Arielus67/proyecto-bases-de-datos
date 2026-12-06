@php
    // Cifras al estilo de Costa Rica (₡12 900, ₡14 577,50): sin decimales si el monto es entero
    $precio = fn ($valor) => \App\Support\Formato::cifra($valor, \App\Support\Preferencias::moneda());
    $conIva = fn ($valor) => $precio(round($valor * (1 + $iva / 100), 2));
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
        ['cocina', 'Cocina', 'Cada pedido llega con su mesa, las notas del cliente y los minutos que lleva esperando.'],
        ['caja', 'Caja', 'Se cobra en efectivo, tarjeta o SINPE Móvil, y sale el tiquete con el IVA y el servicio ya calculados.'],
        ['menu', 'Menú', 'Si cambia un precio, los meseros lo ven de inmediato. Cada plato con su foto y su categoría.'],
        ['inventario', 'Inventario', 'Cada plato vendido rebaja lo que lleva su receta, y le avisa antes de que algo se acabe.'],
        ['reportes', 'Reportes', 'Cuánto vendió hoy o en el mes, qué plato sale más y cuánto entró por SINPE. Se descarga para abrir en Excel.'],
    ];
    $abrirPago = $errors->any() || session('pago_error');

    // Buscadores y redes (comercial/partials/seo)
    $seo = [
        'titulo' => __('Software para restaurantes en Costa Rica') . ' | ' . $marca,
        'titulo_social' => $marca . ' · ' . __('Software para restaurantes en Costa Rica'),
        'descripcion' => __('Sistema para restaurantes, sodas y cafeterías: pedidos por mesa, pantalla de cocina, caja con SINPE Móvil, inventario y reportes. Planes desde :monto al mes + IVA.', ['monto' => $simbolo . $precio($minimo)]),
        'canonica' => \App\Support\Seo::url(),
        'imagen_alt' => __('Pantalla del salón de :marca: mesas y el pedido de una mesa', ['marca' => $marca]),
        'datos' => [[
            '@type' => 'SoftwareApplication',
            'name' => $marca,
            'url' => \App\Support\Seo::url(),
            'applicationCategory' => 'BusinessApplication',
            'applicationSubCategory' => __('Punto de venta para restaurantes'),
            'operatingSystem' => 'Web, Android, iOS, Windows, macOS',
            'inLanguage' => \App\Support\Preferencias::ingles() ? 'en' : 'es-CR',
            'description' => __('Software para restaurantes en Costa Rica: pedidos por mesa, pantalla de cocina, caja, inventario con recetas y reportes de ventas.'),
            'image' => \App\Support\Seo::recurso('img/sistema/salon.jpg'),
            'publisher' => ['@id' => \App\Support\Seo::url() . '#organizacion'],
            'offers' => collect($planes)->map(fn ($p) => [
                '@type' => 'Offer',
                'name' => __('Plan :nombre', ['nombre' => $p['nombre']]),
                'price' => (string) $p['mensual'],
                'priceCurrency' => config('planes.moneda'),
                'eligibleRegion' => ['@type' => 'Country', 'name' => 'Costa Rica'],
                'url' => \App\Support\Seo::url() . '#plan-' . $p['clave'],
            ])->values()->all(),
        ]],
    ];
    $soluciones = config('soluciones.paginas');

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
@extends('layouts.comercial')

@section('precargas')
    <link rel="preload" href="{{ asset('img/sistema/salon.webp') }}" as="image" type="image/webp" fetchpriority="high">
@endsection

@section('scripts')
    <script src="{{ asset('js/paginas/pago.js') }}?v={{ @filemtime(public_path('js/paginas/pago.js')) }}" defer></script>
@endsection

@section('contenido')
        {{-- ============================================================ Héroe --}}
        <section class="heroe" aria-labelledby="heroe-titulo">
            <div class="contenedor heroe__texto">
                <h1 id="heroe-titulo">
                    <span class="heroe__clave">{{ __('Software para restaurantes en Costa Rica') }}</span>
                    {{ __('Deje la libreta. El pedido llega solo a la cocina.') }}
                </h1>
                <p class="heroe__bajada">
                    {{ __('Pedidos, mesas, cocina, caja, inventario y reportes en una sola plataforma. El mesero anota en el celular, la cocina lo ve en su pantalla al momento y la caja cobra con el IVA y el 10 % de servicio ya sumados. Usted revisa cómo van las ventas desde donde esté.') }}
                </p>
                <div class="heroe__acciones">
                    <a class="boton boton--accion boton--grande" href="#planes" data-evento="clic_planes" data-ubicacion="heroe">{{ __('Ver planes y precios') }} @include('inicio.icono', ['n' => 'flecha'])</a>
                    <a class="boton boton--borde boton--grande" href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="heroe">{{ __('Pedir una demostración') }}</a>
                </div>
                <ul class="heroe__garantias">
                    <li>@include('inicio.icono', ['n' => 'check']) {{ __('Sin permanencia en el plan mensual') }}</li>
                    <li>@include('inicio.icono', ['n' => 'check']) {{ __('Sirve en el celular que ya tiene') }}</li>
                    <li>@include('inicio.icono', ['n' => 'check']) {{ __('Factura electrónica v4.4 en certificación') }}</li>
                </ul>
                @if ($whatsapp)
                    <p class="heroe__contacto">
                        {{ __('¿Prefiere preguntar antes?') }} <a href="{{ $wa(__("¡Hola, equipo de :marca! 👋\nTengo una consulta sobre el sistema.", ['marca' => $marca])) }}" target="_blank" rel="noopener">@include('inicio.icono', ['n' => 'whatsapp']) {{ __('Escríbanos por WhatsApp') }}<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span></a>
                    </p>
                @endif
            </div>

            <div class="contenedor heroe__producto">
                <figure class="ventana-navegador ventana-navegador--heroe">
                    <div class="ventana-navegador__barra" aria-hidden="true"><i></i><i></i><i></i><span>arqenta.app/mesero</span></div>
                    <picture>
                        <source srcset="{{ asset('img/sistema/salon.webp') }}" type="image/webp">
                        <img src="{{ asset('img/sistema/salon.jpg') }}" width="1440" height="900" fetchpriority="high"
                            alt="{{ __('Pantalla completa del salón: mesas del restaurante y el pedido de la mesa 4 con sus platos, subtotal, IVA y servicio') }}">
                    </picture>
                </figure>
            </div>
        </section>

        {{-- ============================================================ El sistema (pantallas completas) --}}
        <section id="sistema" class="seccion seccion--niebla" aria-labelledby="sistema-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera seccion__cabecera--centro">
                    <h2 id="sistema-titulo">{{ __('Así se ve por dentro') }}</h2>
                    <p>{{ __('Son pantallas del sistema tal cual, con un restaurante de prueba. Cada persona entra con su propio usuario y solo ve lo que le toca.') }}</p>
                </header>

                <div class="galeria" data-galeria>
                    <div class="galeria__pestanas" role="tablist" aria-label="{{ __('Pantallas del sistema') }}" hidden>
                        @foreach ($pantallas as $i => [$clave, $nombre])
                            <button type="button" class="galeria__pestana" role="tab" id="pestana-{{ $clave }}" aria-controls="pantalla-{{ $clave }}"
                                aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? '0' : '-1' }}">{{ __($nombre) }}</button>
                        @endforeach
                    </div>

                    @foreach ($pantallas as $i => [$clave, $nombre, $texto])
                        <section class="galeria__panel" id="pantalla-{{ $clave }}" role="tabpanel" aria-labelledby="pestana-{{ $clave }}" aria-label="{{ __($nombre) }}">
                            <h3 class="galeria__titulo">{{ __($nombre) }}</h3>
                            <p class="galeria__texto">{{ __($texto) }}</p>
                            <figure class="ventana-navegador">
                                <div class="ventana-navegador__barra" aria-hidden="true"><i></i><i></i><i></i></div>
                                <picture>
                                    <source srcset="{{ asset('img/sistema/' . $clave . '.webp') }}" type="image/webp">
                                    <img src="{{ asset('img/sistema/' . $clave . '.jpg') }}" width="1440" height="900" loading="{{ $i === 0 ? 'eager' : 'lazy' }}" decoding="async"
                                        alt="{{ __('Pantalla completa de :pantalla del sistema con datos de demostración', ['pantalla' => mb_strtolower(__($nombre))]) }}">
                                </picture>
                            </figure>
                        </section>
                    @endforeach
                </div>
                <p class="nota-centro">{{ __('Pantallas reales del sistema con un restaurante y datos de demostración.') }}</p>
            </div>
        </section>

        {{-- ============================================================ Funciones por puesto --}}
        <section id="funciones" class="seccion" aria-labelledby="funciones-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera">
                    <h2 id="funciones-titulo">{{ __('Lo que hace cada quien') }}</h2>
                    <p>{{ __('Mesero, cocina y caja trabajan sobre el mismo pedido, sin papelitos de por medio. Usted ve todo desde la administración.') }}</p>
                </header>

                <ul class="puestos">
                    @foreach ($puestos as [$icono, $nombre, $tareas])
                        <li class="puesto">
                            <h3 class="puesto__nombre">@include('inicio.icono', ['n' => $icono]) {{ __($nombre) }}</h3>
                            <ul class="puesto__tareas">
                                @foreach ($tareas as $tarea)
                                    <li>@include('inicio.icono', ['n' => 'check']) {{ __($tarea) }}</li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>

                <div class="hacienda">
                    <span class="hacienda__icono">@include('inicio.icono', ['n' => 'tiquete'])</span>
                    <div>
                        <h3 class="hacienda__titulo">{{ __('Factura electrónica de Hacienda: en certificación') }}</h3>
                        <p>{{ __('El sistema ya arma y firma el tiquete, la factura y la nota de crédito electrónicos (versión 4.4) al cobrar, y los envía a Hacienda; si no hay internet, los manda apenas vuelva. Estamos terminando las pruebas con el ambiente de Hacienda: le avisamos antes de activarla en su restaurante.') }} <a href="{{ route('soluciones.facturacion') }}">{{ __('Cómo funciona') }}</a></p>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================ Soluciones (enlaces a las páginas de cada necesidad) --}}
        <section id="soluciones" class="seccion seccion--linea" aria-labelledby="soluciones-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera">
                    <h2 id="soluciones-titulo">{{ __('Lo que puede resolver con :marca', ['marca' => $marca]) }}</h2>
                    <p>{{ __('Vea con más detalle cómo funciona cada parte del sistema y para qué tipo de negocio sirve.') }}</p>
                </header>
                <ul class="soluciones">
                    @foreach ($soluciones as $claveSolucion => $solucion)
                        <li class="solucion-tarjeta">
                            <span class="solucion-tarjeta__icono">@include('inicio.icono', ['n' => $solucion['icono']])</span>
                            <h3><a href="{{ route('soluciones.' . $claveSolucion) }}">{{ __($solucion['menu']) }}</a></h3>
                            <p>{{ __($solucion['resumen']) }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- ============================================================ Acompañamiento --}}
        <section id="acompanamiento" class="seccion seccion--niebla" aria-labelledby="acompanamiento-titulo">
            <div class="contenedor acompanamiento">
                <header class="seccion__cabecera">
                    <h2 id="acompanamiento-titulo">{{ __('Le ayudamos a arrancar') }}</h2>
                    <p>{{ __('Cuando nos escribe, le contesta una persona. Vemos con usted cómo trabaja su restaurante y le dejamos el sistema listo para el primer servicio.') }}</p>
                    @if ($whatsapp)
                        <a class="boton boton--borde acompanamiento__boton" href="{{ $wa(__("¡Hola, equipo de :marca! 👋\nQuiero empezar con el sistema. ¿Me ayudan a configurarlo?", ['marca' => $marca])) }}" target="_blank" rel="noopener">
                            @include('inicio.icono', ['n' => 'whatsapp']) {{ __('Escribirnos por WhatsApp') }}<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span>
                        </a>
                    @endif
                </header>

                <ol class="pasos">
                    <li class="paso">
                        <span class="paso__numero cifra" aria-hidden="true">1</span>
                        <div>
                            <h3>{{ __('Elija su plan y escríbanos') }}</h3>
                            <p>{{ __('Por WhatsApp o correo. Cuéntenos cuántas mesas y cuánto personal tiene, y le decimos qué plan le sirve.') }}</p>
                        </div>
                    </li>
                    <li class="paso">
                        <span class="paso__numero cifra" aria-hidden="true">2</span>
                        <div>
                            <h3>{{ __('Activamos su restaurante el mismo día') }}</h3>
                            <p>{{ __('Le pasamos su acceso de administrador y creamos los usuarios de su gente: meseros, cocina y caja.') }}</p>
                        </div>
                    </li>
                    <li class="paso">
                        <span class="paso__numero cifra" aria-hidden="true">3</span>
                        <div>
                            <h3>{{ __('Cargamos su menú con usted') }}</h3>
                            <p>{{ __('Platos, precios y factura electrónica. En el plan Premium, además, vamos a instalarlo y le enseñamos a su personal a usarlo.') }}</p>
                        </div>
                    </li>
                </ol>
            </div>
        </section>

        {{-- ============================================================ Arme su equipo --}}
        <section class="seccion" aria-labelledby="armador-titulo">
            <div class="contenedor">
                <form class="armador" id="armador" action="{{ route('contratar.formulario') }}" method="GET"
                    data-planes="{{ $datosArmador->toJson() }}" data-simbolo="{{ $simbolo }}" data-iva="{{ $iva }}"
                    data-textos="{{ json_encode([
                        'extra_uno' => __(':monto del plan + :n usuario extra de :extra.'),
                        'extra_varios' => __(':monto del plan + :n usuarios extra de :extra.'),
                        'sin_extra' => __('Todo su equipo cabe en el plan, sin usuarios extra.'),
                        'con_iva' => __('Con IVA: :monto.'),
                        'alternativa' => __('Por :monto más al mes, el plan :plan cubre a su equipo y suma más funciones.'),
                    ], JSON_UNESCAPED_UNICODE) }}">
                    <div class="armador__cuerpo">
                        <h2 id="armador-titulo">{{ __('¿Qué plan le alcanza?') }}</h2>
                        <p class="armador__ayuda">{{ __('Cuente a las personas de cada puesto. Las cuentas de administrador ya vienen en todos los planes.') }}</p>

                        <div class="armador__contadores">
                            @foreach ($rolesEquipo as $rol)
                                <div class="contador" data-rol="{{ $rol }}">
                                    <label class="contador__nombre" for="equipo-{{ $rol }}">
                                        @include('inicio.icono', ['n' => $roles[$rol]['icono']]) {{ __($roles[$rol]['plural']) }}
                                    </label>
                                    <div class="paso-numero">
                                        <button type="button" class="paso-numero__boton" data-paso="-1" aria-controls="equipo-{{ $rol }}" aria-label="{{ __('Quitar uno en :puesto', ['puesto' => mb_strtolower(__($roles[$rol]['plural']))]) }}">@include('inicio.icono', ['n' => 'menos'])</button>
                                        <input class="paso-numero__valor cifra" type="number" inputmode="numeric" id="equipo-{{ $rol }}" name="{{ $rol }}" value="{{ $equipoInicial[$rol] }}" min="0" max="40">
                                        <button type="button" class="paso-numero__boton" data-paso="1" aria-controls="equipo-{{ $rol }}" aria-label="{{ __('Agregar uno en :puesto', ['puesto' => mb_strtolower(__($roles[$rol]['plural']))]) }}">@include('inicio.icono', ['n' => 'mas'])</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="armador__resultado" role="status" aria-live="polite" aria-atomic="true">
                        <p class="resultado__plan">{{ __('Su equipo cabe en') }} <span data-resultado="plan">{{ $inicial['plan']['nombre'] }}</span></p>
                        <p class="resultado__precio">
                            <span class="cifra" data-resultado="precio">{{ $simbolo }}{{ $precio($inicial['costo']) }}</span>
                            <span class="resultado__unidad">{{ __('al mes + IVA') }}</span>
                        </p>
                        <p class="resultado__detalle" data-resultado="detalle">
                            @if ($inicial['faltan'] > 0)
                                {{ __($inicial['faltan'] === 1 ? ':monto del plan + :n usuario extra de :extra.' : ':monto del plan + :n usuarios extra de :extra.', ['monto' => $simbolo . $precio($inicial['plan']['mensual']), 'n' => $inicial['faltan'], 'extra' => $simbolo . $precio($inicial['plan']['usuario_extra'])]) }}
                            @else
                                {{ __('Todo su equipo cabe en el plan, sin usuarios extra.') }}
                            @endif
                            {{ __('Con IVA: :monto.', ['monto' => $simbolo . $conIva($inicial['costo'])]) }}
                        </p>
                        <p class="resultado__alternativa" data-resultado="alternativa"></p>
                        <input type="hidden" name="plan" value="{{ $inicial['plan']['clave'] }}" data-resultado="clave">
                        <button type="submit" class="boton boton--accion boton--grande boton--ancho" data-abrir-pago data-desde-armador>
                            @if ($pagoDisponible)
                                @include('inicio.icono', ['n' => 'tarjeta']) {{ __('Pagar con tarjeta') }}
                            @else
                                @include('inicio.icono', ['n' => 'whatsapp']) {{ __('Contratar este plan') }}
                            @endif
                        </button>
                        <a class="resultado__enlace" data-resultado="enlace" href="#plan-{{ $inicial['plan']['clave'] }}">{{ __('Ver qué incluye el plan') }} <span data-resultado="nombre">{{ $inicial['plan']['nombre'] }}</span></a>
                    </div>
                </form>
            </div>
        </section>

        {{-- ============================================================ Planes --}}
        <section id="planes" class="seccion seccion--niebla planes" aria-labelledby="planes-titulo">
            <div class="contenedor">
                <header class="seccion__cabecera seccion__cabecera--centro">
                    <h2 id="planes-titulo">{{ __('Planes con su personal incluido') }}</h2>
                    <p>{{ __('Cada plan trae las cuentas de su equipo por rol. Agregue usuarios de cualquier rol cuando quiera.') }}</p>

                    <fieldset class="segmentado segmentado--grande periodo">
                        <legend class="solo-lectores">{{ __('Forma de pago') }}</legend>
                        <label><input type="radio" name="periodo-planes" value="mensual" checked><span>{{ __('Mensual') }}</span></label>
                        <label><input type="radio" name="periodo-planes" value="anual"><span>{{ __('Anual') }} <small>{{ __(':n meses gratis', ['n' => $mesesGratis]) }}</small></span></label>
                    </fieldset>
                    <p class="planes__moneda">{{ __('Precios en :moneda más IVA del :iva %.', ['moneda' => \App\Support\Preferencias::nombreMoneda(), 'iva' => $precio($iva)]) }}</p>
                    @include('comercial.partials.moneda')
                </header>
                <p class="solo-lectores" id="anuncio-periodo" aria-live="polite" data-anual="{{ __('Mostrando precios con pago anual, con dos meses gratis.') }}" data-mensual="{{ __('Mostrando precios con pago mensual.') }}"></p>

                <ul class="planes__lista">
                    @foreach ($planes as $plan)
                        <li class="plan {{ $plan['destacado'] ? 'plan--destacado' : '' }}" id="plan-{{ $plan['clave'] }}">
                            <article aria-labelledby="plan-titulo-{{ $plan['clave'] }}">
                                <div class="plan__cabeza">
                                    <h3 id="plan-titulo-{{ $plan['clave'] }}" class="plan__nombre">{{ $plan['nombre'] }}</h3>
                                    @if ($plan['destacado'])
                                        <p class="plan__insignia">{{ __('Recomendado') }}</p>
                                    @endif
                                </div>
                                <p class="plan__descripcion">{{ $plan['descripcion'] }}</p>
                                @if ($plan['etiqueta_promocion'] ?? null)
                                    <p class="plan__promocion">{{ $plan['etiqueta_promocion'] }} · {{ __('hasta el :fecha', ['fecha' => \Illuminate\Support\Carbon::parse($plan['promocion']['hasta'])->locale(app()->getLocale())->translatedFormat(__('j \d\e F'))]) }}</p>
                                @endif

                                @foreach (['mensual', 'anual'] as $periodo)
                                    <div class="plan__periodo plan__periodo--{{ $periodo }}">
                                        @if ($plan['antes'] ?? null)
                                            <p class="plan__antes"><s><span class="solo-lectores">{{ __('Antes:') }} </span><span class="cifra">{{ $simbolo }}{{ $precio($periodo === 'anual' ? $plan['antes']['anual'] / 12 : $plan['antes']['mensual']) }}</span></s></p>
                                        @endif
                                        <p class="plan__precio">
                                            <span class="plan__monto cifra">{{ $simbolo }}{{ $precio($periodo === 'anual' ? $plan['anual_por_mes'] : $plan['mensual']) }}</span>
                                            <span class="plan__unidad">{{ __('/mes + IVA') }}</span>
                                        </p>
                                        <p class="plan__nota">
                                            @if ($periodo === 'anual')
                                                {{ __('Un pago de') }} <span class="cifra">{{ $simbolo }}{{ $precio($plan['anual']) }}</span> {{ __('al año. Ahorra') }} <span class="cifra">{{ $simbolo }}{{ $precio($plan['ahorro_anual']) }}</span>.
                                            @else
                                                {{ __('Con IVA:') }} <span class="cifra">{{ $simbolo }}{{ $conIva($plan['mensual']) }}</span> {{ __('al mes. Sin permanencia.') }}
                                            @endif
                                        </p>
                                        <a class="boton {{ $plan['destacado'] ? 'boton--accion' : 'boton--oscuro' }} boton--ancho" href="{{ $contratar($plan['clave'], $periodo) }}"
                                            data-abrir-pago data-plan="{{ $plan['clave'] }}" data-periodo="{{ $periodo }}">
                                            {{ __('Contratar :plan', ['plan' => $plan['nombre']]) }}<span class="solo-lectores">, {{ $periodo === 'anual' ? __('pago anual') : __('pago mensual') }}</span>
                                        </a>
                                    </div>
                                @endforeach

                                <div class="plan__usuarios">
                                    <p class="plan__subtitulo"><span class="cifra">{{ $plan['total_usuarios'] }}</span> {{ __('usuarios incluidos') }}</p>
                                    <ul>
                                        @foreach ($plan['usuarios'] as $rol => $cantidad)
                                            <li><span>{{ __($cantidad === 1 ? $roles[$rol]['nombre'] : $roles[$rol]['plural']) }}</span><span class="cifra">{{ $cantidad }}</span></li>
                                        @endforeach
                                    </ul>
                                    <p class="plan__extra">{{ __('Usuario extra, cualquier rol:') }} <span class="cifra">{{ $simbolo }}{{ $precio($plan['usuario_extra']) }}</span>{{ __('/mes') }}</p>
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
                                        <p class="plan__mas">{{ __('y :n más en la comparación', ['n' => count($plan['incluye']) - 5]) }}</p>
                                    @endif
                                </div>
                            </article>
                        </li>
                    @endforeach
                </ul>

                {{-- Comparación detallada, plegada --}}
                <details class="comparacion">
                    <summary>{{ __('Comparar todas las funciones') }} @include('inicio.icono', ['n' => 'chevron', 'clase' => 'comparacion__flecha'])</summary>
                    <div class="comparacion__marco" tabindex="0" role="region" aria-label="{{ __('Tabla comparativa de planes') }}">
                        <table>
                            <caption class="solo-lectores">{{ __('Funciones incluidas en cada plan') }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Función') }}</th>
                                    @foreach ($planes as $plan)
                                        <th scope="col" class="{{ $plan['destacado'] ? 'columna-destacada' : '' }}">{{ $plan['nombre'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <th scope="row">{{ __('Usuarios incluidos') }}</th>
                                    @foreach ($planes as $plan)
                                        <td class="{{ $plan['destacado'] ? 'columna-destacada' : '' }}">
                                            <span class="cifra">{{ $plan['total_usuarios'] }}</span>
                                            <span class="comparacion__detalle">{{ collect($plan['usuarios'])->map(fn ($n, $rol) => $n . ' ' . mb_strtolower(__($n === 1 ? $roles[$rol]['nombre'] : $roles[$rol]['plural'])))->implode(', ') }}</span>
                                        </td>
                                    @endforeach
                                </tr>
                                @foreach ($comparacion as $fila)
                                    <tr>
                                        <th scope="row">{{ __($fila[0]) }}</th>
                                        @foreach (array_values($planes) as $i => $plan)
                                            @php($valor = $fila[$i + 1])
                                            <td class="{{ $plan['destacado'] ? 'columna-destacada' : '' }}">
                                                @if ($valor === true)
                                                    @include('inicio.icono', ['n' => 'check', 'clase' => 'icono--si'])<span class="solo-lectores">{{ __('Incluido') }}</span>
                                                @elseif ($valor === false)
                                                    @include('inicio.icono', ['n' => 'menos', 'clase' => 'icono--no'])<span class="solo-lectores">{{ __('No incluido') }}</span>
                                                @else
                                                    {{ is_string($valor) ? __($valor) : $valor }}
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
                    <p class="planes__seguridad">@include('inicio.icono', ['n' => 'candado']) {{ __('Pago con tarjeta en el formulario seguro de ONVO. Los datos de su tarjeta nunca pasan por nuestro sistema.') }}</p>
                @else
                    <p class="planes__seguridad">@include('inicio.icono', ['n' => 'whatsapp']) {{ __('Elija su plan y envíelo a nuestro equipo por WhatsApp: le ayudamos a activarlo el mismo día.') }}</p>
                @endif
            </div>
        </section>

        {{-- ============================================================ Preguntas --}}
        <section id="preguntas" class="seccion" aria-labelledby="preguntas-titulo">
            <div class="contenedor preguntas__rejilla">
                <header class="seccion__cabecera">
                    <h2 id="preguntas-titulo">{{ __('Preguntas frecuentes') }}</h2>
                    <p>{{ __('Lo que nos suelen preguntar antes de contratar.') }}</p>
                </header>
                <div class="preguntas">
                    @foreach ($preguntas as [$pregunta, $respuesta])
                        <details class="pregunta">
                            <summary>{{ __($pregunta) }} @include('inicio.icono', ['n' => 'mas', 'clase' => 'pregunta__signo'])</summary>
                            <p>{{ __($respuesta) }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ============================================================ Cierre --}}
        <section id="contacto" class="cierre" aria-labelledby="contacto-titulo">
            <div class="contenedor cierre__rejilla">
                <div>
                    <h2 id="contacto-titulo">{{ __('Hablemos de su restaurante') }}</h2>
                    <p>{{ $pagoDisponible ? __('Puede contratar con tarjeta o escribirnos primero') : __('Escríbanos con el plan que le gustó') }}. {{ __('Le ayudamos a escoger y a cargar el menú.') }}</p>
                </div>
                <div class="cierre__acciones">
                    <a class="boton boton--claro boton--grande" href="{{ $contratar($destacado['clave']) }}" data-abrir-pago data-plan="{{ $destacado['clave'] }}" data-periodo="mensual">
                        @include('inicio.icono', ['n' => $pagoDisponible ? 'tarjeta' : 'whatsapp']) {{ __('Contratar :plan', ['plan' => $destacado['nombre']]) }}
                    </a>
                    <a class="boton boton--transparente boton--grande" href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="cierre">{{ __('Pedir una demostración') }}</a>
                </div>
                <ul class="cierre__datos">
                    @if ($waVisible)<li>WhatsApp <a class="cifra" href="{{ $wa(__("¡Hola, equipo de :marca! 👋\nQuiero empezar con el sistema para mi restaurante.", ['marca' => $marca])) }}" target="_blank" rel="noopener">{{ $waVisible }}</a></li>@endif
                    @if ($correoVentas)<li>{{ __('Correo') }} <a href="mailto:{{ $correoVentas }}">{{ $correoVentas }}</a></li>@endif
                </ul>

                @if ($whatsapp)
                    {{-- Se muestra con JavaScript: arma el mensaje y abre WhatsApp (no se guarda nada en el servidor) --}}
                    <form class="contacto-rapido" data-contacto-rapido data-numero="{{ $whatsapp }}" data-marca="{{ $marca }}" hidden aria-labelledby="contacto-rapido-titulo" novalidate
                        data-textos="{{ json_encode([
                            'saludo' => __("¡Hola, equipo de :marca! 👋"),
                            'presentacion' => __('Soy *:nombre*, y me interesa el sistema para mi negocio.'),
                            'presentacion_restaurante' => __('Soy *:nombre*, de *:restaurante*, y me interesa el sistema para mi negocio.'),
                            'consulta' => __('*Mi consulta:* :consulta'),
                        ], JSON_UNESCAPED_UNICODE) }}">
                        <div class="contacto-rapido__intro">
                            <h3 id="contacto-rapido-titulo">{{ __('¿Prefiere que le escribamos?') }}</h3>
                            <p>{{ __('Ponga su nombre y se abre WhatsApp con el mensaje listo. Solo le da enviar.') }}</p>
                        </div>
                        <div class="contacto-rapido__cuerpo">
                        <div class="contacto-rapido__campos">
                            <div class="campo">
                                <label for="contacto-nombre">{{ __('Su nombre') }}</label>
                                <input id="contacto-nombre" name="nombre" type="text" autocomplete="name" maxlength="80" required>
                            </div>
                            <div class="campo">
                                <label for="contacto-restaurante">{{ __('Restaurante') }}</label>
                                <input id="contacto-restaurante" name="restaurante" type="text" autocomplete="organization" maxlength="100">
                            </div>
                            <div class="campo campo--ancho">
                                <label for="contacto-consulta">{{ __('¿En qué le ayudamos?') }} <span class="contacto-rapido__opcional">{{ __('(opcional)') }}</span></label>
                                <input id="contacto-consulta" name="consulta" type="text" maxlength="200" placeholder="{{ __('Por ejemplo: tenemos 8 mesas y 2 cajeras') }}">
                            </div>
                        </div>
                        <p class="campo__error" id="contacto-rapido-error" data-contacto-error role="alert" hidden>{{ __('Escriba su nombre para que sepamos a quién contestar.') }}</p>
                        <button type="submit" class="boton boton--claro boton--grande boton--ancho">
                            @include('inicio.icono', ['n' => 'whatsapp']) {{ __('Enviar por WhatsApp') }}
                        </button>
                        </div>
                    </form>
                @endif
            </div>
        </section>
@endsection

@section('despues')
    {{-- Barra fija en celulares: el plan recomendado siempre a mano --}}
    <div class="barra-movil" data-barra-movil hidden>
        <p><strong>{{ $destacado['nombre'] }}</strong> <span class="cifra">{{ $simbolo }}{{ $precio($destacado['mensual']) }}</span>{{ __('/mes + IVA') }}</p>
        <a class="boton boton--accion boton--compacto" href="{{ $contratar($destacado['clave']) }}" data-abrir-pago data-plan="{{ $destacado['clave'] }}" data-periodo="mensual">{{ __('Contratar') }}</a>
    </div>

    {{-- ============================================================ Ventana de pago --}}
    <dialog class="dialogo-pago" id="dialogo-pago" aria-labelledby="pago-titulo" @if ($abrirPago) data-abrir-al-cargar @endif>
        <div class="dialogo-pago__cabeza">
            <div>
                <h2 id="pago-titulo">{{ __('Contratar :marca', ['marca' => $marca]) }}</h2>
                <p>{{ $pagoDisponible ? __('Revise su plan y pague con tarjeta en el formulario seguro de ONVO.') : __('Revise su plan y envíelo a nuestro equipo por WhatsApp o correo.') }}</p>
            </div>
            <button type="button" class="dialogo-pago__cerrar" data-cerrar-pago aria-label="{{ __('Cerrar la ventana de pago') }}">@include('inicio.icono', ['n' => 'cerrar'])</button>
        </div>
        @include('contratar.ventana', [
            'titulo' => 'pago-titulo',
            'seleccion' => ['plan' => $destacado['clave'], 'periodo' => 'mensual', 'extra' => 0],
        ])
    </dialog>
@endsection
