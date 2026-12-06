<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Models\Contratacion;
use App\Models\CuentaEmpresa;
use App\Support\AprovisionadorEmpresa;
use App\Support\Inquilino;
use App\Support\Cotizacion;
use App\Support\Onvo;
use App\Support\PayPal;
use App\Support\Preferencias;
use App\Support\VerificadorCorreo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Contratación de un plan: con tarjeta en colones (ONVO Pay) o con PayPal en dólares. La moneda
 * que eligió el visitante decide la pasarela (PayPal no acepta colones).
 *
 * Con PayPal: se crea la orden, el cliente la aprueba en PayPal y vuelve a /contratar/paypal/retorno,
 * donde el servidor la captura y la verifica (App\Support\PayPal). Con ONVO:
 *
 * 1. La ventana de pago (o la página /contratar sin JavaScript) envía plan, periodo, usuarios extra
 *    y los datos del restaurante. El monto se calcula aquí con config/planes.php.
 * 2. Se guarda la contratación PENDIENTE, se crea el cobro en ONVO y se muestra su formulario de
 *    tarjeta en /contratar/pagar/{orden}.
 * 3. Al terminar, el formulario lleva a /contratar/retorno (y ONVO avisa por webhook); el resultado
 *    se confirma consultando el cobro en ONVO desde el servidor, nunca con lo que diga el navegador.
 */
class ContratacionController extends Controller
{
    /** Cookie que recuerda en este dispositivo la contratación pagada del cliente. */
    public const COOKIE_CLIENTE = 'arqenta_cliente';

    /**
     * Países donde se vende el sistema, con su provincia o departamento (ISO 3166-2), de
     * config/paises.php: [código => [nombre, división, [código región => nombre]]].
     */
    public static function paises(): array
    {
        return collect(\App\Support\Pais::lista())
            ->map(fn (array $p) => [$p['nombre'], $p['division'], $p['regiones']])
            ->all();
    }

    /** Página de pago completa (sin JavaScript o al abrir el enlace directo). */
    public function formulario(Request $request)
    {
        $planes = PaginaInicialController::planes();
        $clave = (string) $request->query('plan', '');

        if (! isset($planes[$clave])) {
            $clave = (string) (collect($planes)->firstWhere('destacado', true)['clave'] ?? array_key_first($planes));
        }

        $periodo = $request->query('periodo') === 'anual' ? 'anual' : 'mensual';
        $extra = $request->has('extra')
            ? max(0, min(Cotizacion::MAX_EXTRA, (int) $request->query('extra')))
            : Cotizacion::usuariosExtraPara($clave, $request->only(['mesero', 'cajero', 'cocina']));

        $renovacion = $request->boolean('renovar') && self::puedeRenovar($request);
        $datos = self::datosVentana();

        // Quien renueva puede seguir en su plan aunque ya no se muestre en la página comercial
        $actual = $renovacion ? (string) Inquilino::actual()?->plan : '';
        if ($actual !== '' && ! isset($datos['planes'][$actual]) && isset(($todos = PaginaInicialController::planes(false))[$actual])) {
            $datos['planes'][$actual] = $todos[$actual];
            if (! $request->filled('plan')) {
                $clave = $actual;
            }
        }

        return view('contratar.pagina', $datos + [
            'seleccion' => ['plan' => $clave, 'periodo' => $periodo, 'extra' => $extra],
            'renovacion' => $renovacion,
            'prellenado' => $renovacion ? self::datosRenovacion($request) : [],
        ]);
    }

    public function crear(Request $request): RedirectResponse
    {
        // Colones: tarjeta con ONVO. Dólares: PayPal (no acepta colones)
        $moneda = strtoupper((string) $request->input('moneda', 'CRC')) === 'USD' ? 'USD' : 'CRC';
        $pasarela = $moneda === 'USD' ? Contratacion::PAYPAL : Contratacion::ONVO;

        // Sin la pasarela no se guarda nada: la contratación se coordina por WhatsApp o correo
        if (! self::pasarelaDisponible($pasarela)) {
            return back()->withInput()->with('pago_error', $pasarela === Contratacion::PAYPAL
                ? __('El pago con PayPal todavía no está disponible. Pague en colones con tarjeta, o envíenos su plan por WhatsApp o correo y le ayudamos a contratar.')
                : __('El pago con tarjeta todavía no está disponible. Envíenos su plan por WhatsApp o correo y le ayudamos a contratar.'));
        }

        // Plataforma multiempresa: un administrador con sesión renueva (o cambia) el plan de su empresa;
        // cualquier otro pago crea una empresa nueva, y su correo no puede pertenecer ya a otra cuenta
        $renovacion = self::puedeRenovar($request) && $request->boolean('renovar');

        // Se contratan los planes que se muestran (con precio en esa moneda); quien renueva, también el suyo
        $contratables = array_keys(PaginaInicialController::planes(true, $moneda));
        if ($renovacion && ($actual = Inquilino::actual()?->plan) && config("planes.lista.{$actual}.usd.mensual")) {
            $contratables[] = $actual;
        }

        $datos = $request->validate([
            'plan' => ['required', 'string', Rule::in($contratables)],
            'periodo' => ['required', Rule::in(['mensual', 'anual'])],
            'usuarios_extra' => ['required', 'integer', 'min:0', 'max:' . Cotizacion::MAX_EXTRA],
            'nombre_restaurante' => ['required', 'string', 'max:100'],
            'nombre_contacto' => ['required', 'string', 'max:60'],
            'apellido_contacto' => ['required', 'string', 'max:60'],
            'correo' => ['required', 'email:rfc', 'max:100', function (string $atributo, mixed $valor, \Closure $fallar) {
                // Antes de cobrar, el correo tiene que poder recibir el comprobante
                $verificador = app(VerificadorCorreo::class);
                $correo = Str::lower(trim((string) $valor));
                $sugerencia = $verificador->sugerencia($correo);
                if (! $verificador->dominioRecibeCorreo($correo)) {
                    $fallar($sugerencia
                        ? "Ese correo no puede recibir mensajes. ¿Quiso escribir {$sugerencia}?"
                        : 'Ese correo no puede recibir mensajes: revise lo que va después de la @.');
                } elseif ($sugerencia && session('correo_confirmado') !== $correo) {
                    // El dominio existe pero se parece a uno común: se pide confirmarlo una vez
                    session()->put('correo_confirmado', $correo);
                    $fallar("¿Quiso escribir {$sugerencia}? Si su correo sí es {$correo}, presione Pagar de nuevo.");
                }
            }],
            'telefono' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-()]{8,}$/'],
            // Sin país (un formulario de antes) se entiende Costa Rica
            'pais' => ['nullable', Rule::in(array_keys(self::paises()))],
            'provincia' => ['required', 'string', function (string $atributo, mixed $valor, \Closure $fallar) use ($request) {
                $pais = $request->input('pais') ?: 'CR';
                if (! array_key_exists((string) $valor, self::paises()[$pais][2] ?? [])) {
                    $fallar(__('Elija una provincia o departamento de :pais.', ['pais' => __(self::paises()[$pais][0] ?? 'Costa Rica')]));
                }
            }],
            'direccion' => ['required', 'string', 'max:150'],
            'acepto' => ['accepted'],
        ], [
            'telefono.regex' => 'Escriba un teléfono de al menos 8 dígitos.',
            'acepto.accepted' => 'Para pagar debe aceptar las condiciones de contratación.',
        ], [
            'nombre_restaurante' => 'nombre del restaurante',
            'nombre_contacto' => 'nombre',
            'apellido_contacto' => 'apellidos',
            'direccion' => 'dirección',
        ]);

        if (Inquilino::habilitado() && ! $renovacion && CuentaEmpresa::find(Str::lower(trim($datos['correo'])))) {
            return back()->withInput()->withErrors([
                'correo' => 'Ese correo ya tiene una cuenta en el sistema. Inicie sesión y renueve o cambie su plan desde «Mi plan», o use otro correo para un restaurante nuevo.',
            ]);
        }

        $cotizacion = Cotizacion::calcular($datos['plan'], $datos['periodo'], (int) $datos['usuarios_extra'], $moneda);
        $orden = 'ARQ-' . now()->format('ymd') . '-' . Str::upper(Str::random(8));

        $contratacion = Contratacion::create([
            'numero_orden' => $orden,
            'plan' => $cotizacion->clave,
            'periodo' => $cotizacion->periodo,
            'usuarios_extra' => $cotizacion->usuariosExtra,
            'moneda' => $cotizacion->moneda,
            'pasarela' => $pasarela,
            'idioma' => Preferencias::idioma(),
            'subtotal' => Cotizacion::monto($cotizacion->subtotal),
            'iva' => Cotizacion::monto($cotizacion->iva),
            'total' => Cotizacion::monto($cotizacion->total),
            'nombre_restaurante' => trim($datos['nombre_restaurante']),
            'nombre_contacto' => trim($datos['nombre_contacto']),
            'apellido_contacto' => trim($datos['apellido_contacto']),
            'correo' => Str::lower(trim($datos['correo'])),
            'telefono' => trim($datos['telefono']),
            'pais' => $datos['pais'] ?? 'CR',
            'provincia' => $datos['provincia'],
            'direccion' => trim($datos['direccion']),
            'estado' => Contratacion::PENDIENTE,
            'fecha_creacion' => now(),
        ] + (Inquilino::habilitado() ? [
            'tipo' => $renovacion ? Contratacion::RENOVACION : Contratacion::NUEVA,
            'id_empresa' => $renovacion ? Inquilino::id() : null,
        ] : []));

        // Solo quien inició la contratación puede ver su resultado
        $request->session()->push('contrataciones', $orden);

        if (self::simulada($contratacion)) {
            return redirect()->route('contratar.simulador', $orden);
        }

        try {
            if ($pasarela === Contratacion::PAYPAL) {
                return redirect()->away($this->crearOrdenPayPal($contratacion));
            }

            $this->crearCobro($contratacion);
        } catch (Throwable $e) {
            Log::error("{$pasarela}: no se pudo crear el cobro", ['orden' => $orden, 'error' => $e->getMessage()]);

            return back()->withInput()->with('pago_error', __('No pudimos abrir el formulario de pago en este momento. Intente de nuevo en unos minutos o escríbanos y le ayudamos.'));
        }

        return redirect()->route('contratar.pagar', $orden);
    }

    /** Página con el formulario de tarjeta de ONVO para la orden. */
    public function pagar(Request $request, string $orden)
    {
        abort_unless(in_array($orden, (array) $request->session()->get('contrataciones', []), true), 404);

        $contratacion = Contratacion::where('numero_orden', $orden)->firstOrFail();
        if ($contratacion->estado !== Contratacion::PENDIENTE) {
            return redirect()->route('contratar.resultado', $orden);
        }

        // PayPal: se vuelve a la misma orden (o a una nueva si venció) para aprobarla en PayPal
        if ($contratacion->pasarela === Contratacion::PAYPAL) {
            abort_unless(PayPal::configurado(), 404);

            try {
                return redirect()->away($this->crearOrdenPayPal($contratacion));
            } catch (Throwable $e) {
                Log::error('PAYPAL: no se pudo crear la orden', ['orden' => $orden, 'error' => $e->getMessage()]);
                abort(503);
            }
        }

        abort_unless(Onvo::configurado(), 404);

        if (! $contratacion->sesion_pasarela) {
            try {
                $this->crearCobro($contratacion);
            } catch (Throwable $e) {
                Log::error('ONVO: no se pudo crear el cobro', ['orden' => $orden, 'error' => $e->getMessage()]);
                abort(503);
            }
        }

        // El formulario de ONVO vive en un iframe de sdk.onvopay.com y pone estilos en línea en esta
        // página: solo aquí se permiten su script, su iframe y esos estilos (los scripts siguen estrictos)
        return response()->view('contratar.pagar', self::datosVentana() + [
            'contratacion' => $contratacion,
            'plan' => PaginaInicialController::planes(false, $contratacion->moneda)[$contratacion->plan] ?? null,
            'llavePublica' => Onvo::llavePublica(),
            'sdk' => Onvo::SDK,
        ])->withHeaders([
            'Content-Security-Policy' => \App\Http\Middleware\CabecerasSeguridad::politica(pagoOnvo: true),
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(self "https://sdk.onvopay.com")',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Crea la orden en PayPal, guarda su id y devuelve el enlace donde el cliente la aprueba. */
    private function crearOrdenPayPal(Contratacion $contratacion): string
    {
        $plan = PaginaInicialController::planes(false, 'USD')[$contratacion->plan]['nombre'] ?? $contratacion->plan;

        [$id, $enlace] = PayPal::crearOrden(
            (float) $contratacion->total,
            $contratacion->moneda,
            self::datosVentana()['marca'] . ": {$plan} ({$contratacion->periodo}), " . $contratacion->usuarios_extra . ' extra. ' . $contratacion->numero_orden,
            $contratacion->numero_orden,
            route('contratar.paypal.retorno'),
            route('contratar.paypal.cancelado'),
            (string) ($contratacion->idioma ?? 'es'),
        );

        $contratacion->update(['sesion_pasarela' => $id]);

        return $enlace;
    }

    /** PayPal trae aquí al cliente después de aprobar: se captura el pago y se verifica. */
    public function paypalRetorno(Request $request): RedirectResponse
    {
        $contratacion = $this->contratacionPayPal($request);

        if ($contratacion->estado !== Contratacion::PAGADA) {
            $this->confirmar($contratacion, $request);
        }

        return redirect()->route('contratar.resultado', $contratacion->numero_orden);
    }

    /** El cliente canceló en PayPal: la contratación queda rechazada (puede volver a intentarlo). */
    public function paypalCancelado(Request $request): RedirectResponse
    {
        $contratacion = $this->contratacionPayPal($request);

        Contratacion::whereKey($contratacion->getKey())->where('estado', Contratacion::PENDIENTE)->update([
            'estado' => Contratacion::RECHAZADA,
            'respuesta_pasarela' => 'Pago cancelado en PayPal',
            'entorno_pasarela' => strtoupper(PayPal::modo()),
        ]);

        return redirect()->route('contratar.resultado', $contratacion->numero_orden);
    }

    private function contratacionPayPal(Request $request): Contratacion
    {
        $token = (string) $request->query('token', '');
        abort_unless(preg_match('/^[A-Z0-9]{8,40}$/', $token) === 1, 404);

        return Contratacion::where('pasarela', Contratacion::PAYPAL)->where('sesion_pasarela', $token)->firstOrFail();
    }

    private function crearCobro(Contratacion $contratacion): void
    {
        $plan = PaginaInicialController::planes(false, $contratacion->moneda)[$contratacion->plan]['nombre'] ?? $contratacion->plan;
        $extras = $contratacion->usuarios_extra > 0 ? ' + ' . $contratacion->usuarios_extra . ' ' . ($contratacion->usuarios_extra === 1 ? 'usuario extra' : 'usuarios extra') : '';

        $intento = Onvo::crearIntento(
            (float) $contratacion->total,
            $contratacion->moneda,
            self::datosVentana()['marca'] . ": plan {$plan} ({$contratacion->periodo}){$extras}, IVA incluido. Orden {$contratacion->numero_orden}",
            ['orden' => $contratacion->numero_orden],
        );

        $contratacion->update(['sesion_pasarela' => $intento]);
    }


    /** El formulario de ONVO trae aquí al visitante al terminar; el resultado se confirma consultando el cobro. */
    public function retorno(Request $request): RedirectResponse
    {
        $orden = (string) $request->query('order', '');
        $contratacion = Contratacion::where('numero_orden', $orden)->first();

        if (! $contratacion) {
            abort(404);
        }

        // Una rechazada se vuelve a consultar: el cliente pudo cancelar y luego pagar en la misma sesión
        if ($contratacion->estado !== Contratacion::PAGADA) {
            $this->confirmar($contratacion, $request);
        }

        return redirect()->route('contratar.resultado', $contratacion->numero_orden);
    }

    /**
     * Webhook de ONVO: si el cliente cierra el navegador antes de volver, el pago se confirma igual.
     * El aviso solo dice qué orden revisar; el resultado se decide consultando a ONVO.
     */
    public function webhook(Request $request): JsonResponse
    {
        if (! Onvo::webhookValido($request)) {
            Log::warning('ONVO: webhook con firma inválida', ['ip' => $request->ip()]);

            return response()->json(['recibido' => false], 401);
        }

        $tipo = str_replace('-', '_', (string) $request->input('type'));
        $objeto = $request->input('data.object') ?? $request->input('data') ?? [];

        if (in_array($tipo, ['checkout_session.succeeded', 'payment_intent.succeeded', 'payment_intent.failed', 'payment_intent.canceled'], true) && is_array($objeto)) {
            $orden = $objeto['metadata']['orden'] ?? null;
            $contratacion = Contratacion::query()
                ->when(is_string($orden), fn ($q) => $q->where('numero_orden', $orden))
                ->when(! is_string($orden), fn ($q) => $q->where('sesion_pasarela', (string) ($objeto['id'] ?? ''))->where('sesion_pasarela', '!=', ''))
                ->first();

            if ($contratacion && $contratacion->estado !== Contratacion::PAGADA && $contratacion->sesion_pasarela) {
                $this->confirmar($contratacion, $request);
            }
        }

        return response()->json(['recibido' => true]);
    }

    public function resultado(Request $request, string $orden)
    {
        abort_unless(in_array($orden, (array) $request->session()->get('contrataciones', []), true), 404);

        $contratacion = Contratacion::where('numero_orden', $orden)->firstOrFail();

        if ($contratacion->estado === Contratacion::PAGADA) {
            self::recordarCliente($contratacion);
        }

        return view('contratar.resultado', self::datosVentana() + [
            'contratacion' => $contratacion,
            'plan' => PaginaInicialController::planes(false, $contratacion->moneda)[$contratacion->plan] ?? null,
            'empresaCliente' => $contratacion->estado === Contratacion::PAGADA && Inquilino::habilitado() ? $contratacion->empresa : null,
            'enlaceAcceso' => $contratacion->estado === Contratacion::PAGADA ? self::enlaceAcceso($contratacion) : null,
        ]);
    }

    /** Pasarela simulada (solo desarrollo: ONVO_SIMULAR o PAYPAL_SIMULAR sin credenciales). */
    public function simulador(Request $request, string $orden)
    {
        abort_unless(in_array($orden, (array) $request->session()->get('contrataciones', []), true), 404);

        $contratacion = Contratacion::where('numero_orden', $orden)->where('estado', Contratacion::PENDIENTE)->firstOrFail();
        abort_unless(self::simulada($contratacion), 404);

        return view('contratar.simulador', self::datosVentana() + [
            'contratacion' => $contratacion,
            'plan' => PaginaInicialController::planes(false, $contratacion->moneda)[$contratacion->plan] ?? null,
        ]);
    }

    /**
     * Revisa en ONVO una contratación que quedó pendiente (el cliente cerró el navegador y el
     * webhook no llegó). La usa la tarea onvo:conciliar.
     */
    public function conciliar(Contratacion $contratacion): void
    {
        $configurada = $contratacion->pasarela === Contratacion::PAYPAL ? PayPal::configurado() : Onvo::configurado();

        if ($contratacion->estado === Contratacion::PENDIENTE && $contratacion->sesion_pasarela && $configurada) {
            $this->confirmar($contratacion, request());
        } elseif ($contratacion->estado === Contratacion::PAGADA) {
            // Pagada pero la empresa no se terminó de crear (o la renovación no se aplicó): se reintenta
            self::aprovisionar($contratacion);
        }
    }

    /** Crea la empresa de la contratación pagada o le aplica la renovación. Si falla, se reintenta al conciliar. */
    private static function aprovisionar(Contratacion $contratacion): void
    {
        try {
            AprovisionadorEmpresa::procesar($contratacion);
        } catch (Throwable $e) {
            Log::critical('No se pudo crear o renovar la empresa de una contratación pagada', [
                'orden' => $contratacion->numero_orden, 'error' => $e->getMessage(),
            ]);
        }
    }

    /** Enlace para que el administrador de la empresa recién creada cree su contraseña. */
    private static function enlaceAcceso(Contratacion $contratacion): ?string
    {
        if (! Inquilino::habilitado() || ($contratacion->tipo ?? null) !== Contratacion::NUEVA || ! $contratacion->id_empresa) {
            return null;
        }

        $empresa = $contratacion->empresa;

        try {
            return $empresa ? AprovisionadorEmpresa::enlaceBienvenida($empresa, Str::lower(trim($contratacion->correo))) : null;
        } catch (Throwable $e) {
            Log::warning('No se pudo generar el enlace de acceso de la empresa nueva', ['orden' => $contratacion->numero_orden, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** Datos de la última contratación de la empresa (o del administrador) para no volver a escribirlos. */
    private static function datosRenovacion(Request $request): array
    {
        $empresa = Inquilino::actual();
        $ultima = Contratacion::where('id_empresa', $empresa->id_empresa)->where('estado', Contratacion::PAGADA)->latest('fecha_pago')->first();
        $empleado = $request->user();

        return [
            'nombre_restaurante' => $empresa->nombre,
            'nombre_contacto' => $ultima->nombre_contacto ?? $empleado->nombre,
            'apellido_contacto' => $ultima->apellido_contacto ?? $empleado->apellido,
            'correo' => $ultima->correo ?? $empleado->correo,
            'telefono' => $ultima->telefono ?? '',
            'pais' => $ultima->pais ?? 'CR',
            'provincia' => $ultima->provincia ?? '',
            'direccion' => $ultima->direccion ?? '',
        ];
    }

    /** Un administrador con sesión en una empresa de la plataforma puede renovar o cambiar su plan. */
    public static function puedeRenovar(Request $request): bool
    {
        return Inquilino::actual() !== null && (bool) $request->user()?->can('empresa.configurar');
    }

    private function confirmar(Contratacion $contratacion, Request $request): void
    {
        $pasarela = $contratacion->pasarela === Contratacion::PAYPAL ? 'PAYPAL' : 'ONVO';

        if (self::simulada($contratacion)) {
            if ($contratacion->estado !== Contratacion::PENDIENTE) {
                return;
            }
            $resultado = [
                'aprobada' => $request->query('code') === '1',
                'auth' => $request->query('code') === '1' ? 'SIM' . random_int(100000, 999999) : null,
                'id' => null,
                'last' => $pasarela === 'PAYPAL' ? null : '1111',
                'amount' => Cotizacion::monto((float) $contratacion->total),
                'currency' => $contratacion->moneda,
                'response' => $request->query('code') === '1' ? 'Pago simulado aprobado' : 'Pago simulado rechazado',
                'environment' => 'SIMULADO',
            ];
        } else {
            try {
                if (! $contratacion->sesion_pasarela) {
                    return;
                }
                $resultado = $pasarela === 'PAYPAL'
                    ? PayPal::consultar($contratacion->sesion_pasarela)
                    : Onvo::consultar($contratacion->sesion_pasarela);
            } catch (Throwable $e) {
                Log::error("{$pasarela}: no se pudo consultar el cobro", ['orden' => $contratacion->numero_orden, 'error' => $e->getMessage()]);

                return; // Queda PENDIENTE; la página de resultado lo explica
            }

            if ($resultado === null) {
                return;
            }
        }

        // El monto y la moneda cobrados tienen que venir y coincidir con lo calculado; si la pasarela no
        // los informa, no se da por pagada (queda para revisar a mano en la consola)
        $montoCorrecto = $resultado['amount'] !== null && $resultado['currency'] !== null
            && abs((float) $resultado['amount'] - (float) $contratacion->total) < 0.005
            && strtoupper($resultado['currency']) === $contratacion->moneda;

        $pagada = $resultado['aprobada'] && $montoCorrecto;

        if (! $montoCorrecto) {
            Log::critical("{$pasarela}: el monto aprobado no coincide con la contratación", [
                'orden' => $contratacion->numero_orden, 'esperado' => (string) $contratacion->total, 'recibido' => $resultado['amount'],
            ]);
        }

        DB::connection(Inquilino::conexionCentral())->transaction(function () use ($contratacion, $resultado, $pagada) {
            // Un pago confirmado gana aunque antes se haya marcado rechazada (canceló y luego pagó)
            $actualizadas = Contratacion::whereKey($contratacion->getKey())
                ->whereIn('estado', $pagada ? [Contratacion::PENDIENTE, Contratacion::RECHAZADA] : [Contratacion::PENDIENTE])
                ->update([
                    'estado' => $pagada ? Contratacion::PAGADA : Contratacion::RECHAZADA,
                    'autorizacion' => $resultado['auth'] ? Str::limit($resultado['auth'], 40, '') : null,
                    'id_transaccion' => $resultado['id'] ? Str::limit($resultado['id'], 40, '') : null,
                    'ultimos_digitos' => $resultado['last'] ?: null,
                    'respuesta_pasarela' => $resultado['response'] ? Str::limit($resultado['response'], 255, '') : null,
                    'entorno_pasarela' => $resultado['environment'] ? Str::limit($resultado['environment'], 10, '') : null,
                    'fecha_pago' => $pagada ? now() : null,
                ]);

            if ($actualizadas === 0) {
                return; // Otra petición ya la confirmó
            }

            $contratacion->refresh();

            if ($pagada) {
                $detalle = "Orden {$contratacion->numero_orden}: plan {$contratacion->plan} ({$contratacion->periodo}), {$contratacion->moneda} {$contratacion->total}, {$contratacion->nombre_restaurante}.";
                // En la plataforma multiempresa la bitácora es de cada restaurante: la venta va al log
                Inquilino::habilitado() ? Log::info('Contratación pagada. ' . $detalle) : BitacoraEvento::registrar('contratacion_pagada', $detalle);
                DB::connection(Inquilino::conexionCentral())->afterCommit(function () use ($contratacion) {
                    self::aprovisionar($contratacion);
                    $this->enviarComprobante($contratacion);
                    $this->avisarVentas($contratacion);
                });
            }
        });
    }

    /** Correo personalizado al cliente con el comprobante y los pasos siguientes. */
    private function enviarComprobante(Contratacion $contratacion): void
    {
        // Se vuelve a verificar justo antes de enviar: el dominio pudo dejar de recibir correo desde el formulario
        if (! app(VerificadorCorreo::class)->dominioRecibeCorreo($contratacion->correo)) {
            Log::warning('Comprobante de contratación no enviado: el correo no puede recibir mensajes', ['orden' => $contratacion->numero_orden]);

            return;
        }

        // El comprobante va en el idioma en que contrató el cliente
        $idiomaAntes = Preferencias::idioma();
        $monedaAntes = Preferencias::moneda();
        Preferencias::fijar((string) ($contratacion->idioma ?? 'es'), (string) $contratacion->moneda);

        $datos = self::datosVentana();
        $plan = PaginaInicialController::planes(false, $contratacion->moneda)[$contratacion->plan] ?? ['nombre' => Str::ucfirst($contratacion->plan)];

        try {
            Mail::send('correos.contratacion-pagada', [
                'contratacion' => $contratacion,
                'plan' => $plan,
                'marca' => $datos['marca'],
                'whatsapp' => $datos['whatsapp'],
                'correoVentas' => $datos['correoVentas'],
                'enlace' => self::enlaceMiPlan($contratacion),
                'enlaceAcceso' => self::enlaceAcceso($contratacion),
            ], function ($mensaje) use ($contratacion, $plan, $datos) {
                $mensaje->to($contratacion->correo, $contratacion->nombre_contacto . ' ' . $contratacion->apellido_contacto)
                    ->subject(__(':restaurante: su plan :plan está activo · :marca', ['restaurante' => $contratacion->nombre_restaurante, 'plan' => $plan['nombre'], 'marca' => $datos['marca']]));
                if ($datos['correoVentas']) {
                    $mensaje->replyTo($datos['correoVentas'], $datos['marca']);
                }
            });
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el comprobante de la contratación', ['orden' => $contratacion->numero_orden, 'error' => $e->getMessage()]);
        } finally {
            Preferencias::fijar($idiomaAntes, $monedaAntes);
        }
    }

    private function avisarVentas(Contratacion $contratacion): void
    {
        $correo = config('restaurante.marca.correo');
        if (! $correo) {
            return;
        }

        try {
            Mail::send(['html' => 'correos.aviso-contratacion', 'raw' => implode("\n", [
                'Nueva contratación pagada' . ($contratacion->pasarela === Contratacion::PAYPAL ? ' con PayPal.' : ' con tarjeta.'),
                '',
                "Orden: {$contratacion->numero_orden}",
                "Plan: {$contratacion->plan} ({$contratacion->periodo}), {$contratacion->usuarios_extra} usuarios extra",
                "Total: {$contratacion->moneda} {$contratacion->total} (IVA {$contratacion->iva})",
                "Restaurante: {$contratacion->nombre_restaurante}",
                "Contacto: {$contratacion->nombre_contacto} {$contratacion->apellido_contacto}, {$contratacion->correo}, {$contratacion->telefono}",
                "Autorización: {$contratacion->autorizacion}",
            ])], ['contratacion' => $contratacion, 'marca' => self::datosVentana()['marca']], fn ($mensaje) => $mensaje->to($correo)->subject("Contratación pagada: {$contratacion->nombre_restaurante}"));
        } catch (Throwable $e) {
            Log::warning('No se pudo avisar a ventas de la contratación pagada', ['orden' => $contratacion->numero_orden, 'error' => $e->getMessage()]);
        }
    }

    /** Página del cliente que ya pagó: su plan, la vigencia y cómo pedir ayuda. */
    public function miPlan(Request $request)
    {
        $contratacion = self::clienteDe($request);
        if (! $contratacion) {
            return redirect()->route('inicio');
        }

        return view('contratar.mi-plan', self::datosVentana() + [
            'contratacion' => $contratacion,
            'plan' => PaginaInicialController::planes(false, $contratacion->moneda)[$contratacion->plan] ?? null,
        ]);
    }

    /** Enlace firmado del comprobante: reconoce al cliente en otro dispositivo. */
    public function accesoMiPlan(string $orden): RedirectResponse
    {
        $contratacion = Contratacion::where('numero_orden', $orden)->where('estado', Contratacion::PAGADA)->firstOrFail();
        self::recordarCliente($contratacion);

        return redirect()->route('mi-plan');
    }

    /** «No soy yo»: el dispositivo deja de reconocer al cliente (equipos compartidos). */
    public function olvidarMiPlan(Request $request): RedirectResponse
    {
        Cookie::queue(Cookie::forget(self::COOKIE_CLIENTE));
        $request->session()->forget('contrataciones');

        return redirect()->route('inicio')->with('cliente_olvidado', true);
    }

    /** La contratación pagada de quien visita, si este dispositivo la conoce. */
    public static function clienteDe(Request $request): ?Contratacion
    {
        $orden = $request->cookie(self::COOKIE_CLIENTE);
        if (! is_string($orden) || ! preg_match('/^ARQ-\d{6}-[A-Z0-9]{8}$/', $orden)) {
            return null;
        }

        return Contratacion::where('numero_orden', $orden)->where('estado', Contratacion::PAGADA)->first();
    }

    /** Enlace para el comprobante; vence a los 90 días. */
    public static function enlaceMiPlan(Contratacion $contratacion): string
    {
        return URL::temporarySignedRoute('mi-plan.acceso', now()->addDays(90), ['orden' => $contratacion->numero_orden]);
    }

    private static function recordarCliente(Contratacion $contratacion): void
    {
        // Cookie cifrada y solo HTTP: guarda el número de orden, nunca datos de la tarjeta
        Cookie::queue(self::COOKIE_CLIENTE, $contratacion->numero_orden, 60 * 24 * 365, null, null, null, true, false, 'lax');
    }

    public static function pasarelaDisponible(string $pasarela): bool
    {
        return $pasarela === Contratacion::PAYPAL ? PayPal::disponible() : Onvo::disponible();
    }

    /** ¿La pasarela de esta contratación está simulada (desarrollo)? */
    private static function simulada(Contratacion $contratacion): bool
    {
        return $contratacion->pasarela === Contratacion::PAYPAL ? PayPal::simulada() : Onvo::simulada();
    }

    /** Datos que comparten la ventana de pago y las páginas de contratación. */
    public static function datosVentana(): array
    {
        return [
            'planes' => PaginaInicialController::planes(),
            'roles' => config('planes.roles'),
            'simbolo' => config('planes.simbolo'),
            'moneda' => Preferencias::moneda(),
            'iva' => (float) config('planes.iva_porcentaje', 13),
            'paises' => self::paises(),
            // La moneda elegida decide la pasarela: colones con tarjeta (ONVO), dólares con PayPal
            'pasarela' => Preferencias::moneda() === 'USD' ? Contratacion::PAYPAL : Contratacion::ONVO,
            'pagoDisponible' => self::pasarelaDisponible(Preferencias::moneda() === 'USD' ? Contratacion::PAYPAL : Contratacion::ONVO),
            'pagoSimulado' => Preferencias::moneda() === 'USD' ? PayPal::simulada() : Onvo::simulada(),
            'paypalDisponible' => PayPal::disponible(),
            'tarjetaDisponible' => Onvo::disponible(),
            'correoVentas' => config('restaurante.marca.correo'),
            'whatsapp' => config('restaurante.marca.whatsapp'),
            'marca' => config('restaurante.marca.nombre') ?: 'Arqenta System',
        ];
    }
}
