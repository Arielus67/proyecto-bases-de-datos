<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Models\Contratacion;
use App\Models\CuentaEmpresa;
use App\Support\AprovisionadorEmpresa;
use App\Support\Inquilino;
use App\Support\Cotizacion;
use App\Support\Onvo;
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
 * Contratación de un plan con pago con tarjeta (ONVO Pay).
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

    /** Provincias de Costa Rica (ISO 3166-2) con el código postal de su distrito central. */
    public const PROVINCIAS = [
        'CR-SJ' => ['San José', '10101'],
        'CR-A' => ['Alajuela', '20101'],
        'CR-C' => ['Cartago', '30101'],
        'CR-H' => ['Heredia', '40101'],
        'CR-G' => ['Guanacaste', '50101'],
        'CR-P' => ['Puntarenas', '60101'],
        'CR-L' => ['Limón', '70101'],
    ];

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

        return view('contratar.pagina', self::datosVentana() + [
            'seleccion' => ['plan' => $clave, 'periodo' => $periodo, 'extra' => $extra],
            'renovacion' => $renovacion,
            'prellenado' => $renovacion ? self::datosRenovacion($request) : [],
        ]);
    }

    public function crear(Request $request): RedirectResponse
    {
        // Sin pago con tarjeta no se guarda nada: la contratación se coordina por WhatsApp o correo
        if (! Onvo::disponible()) {
            return back()->withInput()->with('pago_error', 'El pago con tarjeta todavía no está disponible. Envíenos su plan por WhatsApp o correo y le ayudamos a contratar.');
        }

        $datos = $request->validate([
            'plan' => ['required', 'string', Rule::in(array_keys(config('planes.lista')))],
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
            'provincia' => ['required', Rule::in(array_keys(self::PROVINCIAS))],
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

        // Plataforma multiempresa: un administrador con sesión renueva (o cambia) el plan de su empresa;
        // cualquier otro pago crea una empresa nueva, y su correo no puede pertenecer ya a otra cuenta
        $renovacion = self::puedeRenovar($request) && $request->boolean('renovar');

        if (Inquilino::habilitado() && ! $renovacion && CuentaEmpresa::find(Str::lower(trim($datos['correo'])))) {
            return back()->withInput()->withErrors([
                'correo' => 'Ese correo ya tiene una cuenta en el sistema. Inicie sesión y renueve o cambie su plan desde «Mi plan», o use otro correo para un restaurante nuevo.',
            ]);
        }

        $cotizacion = Cotizacion::calcular($datos['plan'], $datos['periodo'], (int) $datos['usuarios_extra']);
        $orden = 'ARQ-' . now()->format('ymd') . '-' . Str::upper(Str::random(8));

        $contratacion = Contratacion::create([
            'numero_orden' => $orden,
            'plan' => $cotizacion->clave,
            'periodo' => $cotizacion->periodo,
            'usuarios_extra' => $cotizacion->usuariosExtra,
            'moneda' => $cotizacion->moneda,
            'subtotal' => Cotizacion::monto($cotizacion->subtotal),
            'iva' => Cotizacion::monto($cotizacion->iva),
            'total' => Cotizacion::monto($cotizacion->total),
            'nombre_restaurante' => trim($datos['nombre_restaurante']),
            'nombre_contacto' => trim($datos['nombre_contacto']),
            'apellido_contacto' => trim($datos['apellido_contacto']),
            'correo' => Str::lower(trim($datos['correo'])),
            'telefono' => trim($datos['telefono']),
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

        if (Onvo::simulada()) {
            return redirect()->route('contratar.simulador', $orden);
        }

        try {
            $this->crearCobro($contratacion);
        } catch (Throwable $e) {
            Log::error('ONVO: no se pudo crear el cobro', ['orden' => $orden, 'error' => $e->getMessage()]);

            return back()->withInput()->with('pago_error', 'No pudimos abrir el formulario de pago en este momento. Intente de nuevo en unos minutos o escríbanos y le ayudamos.');
        }

        return redirect()->route('contratar.pagar', $orden);
    }

    /** Página con el formulario de tarjeta de ONVO para la orden. */
    public function pagar(Request $request, string $orden)
    {
        abort_unless(Onvo::configurado(), 404);
        abort_unless(in_array($orden, (array) $request->session()->get('contrataciones', []), true), 404);

        $contratacion = Contratacion::where('numero_orden', $orden)->firstOrFail();
        if ($contratacion->estado !== Contratacion::PENDIENTE) {
            return redirect()->route('contratar.resultado', $orden);
        }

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
            'plan' => PaginaInicialController::planes()[$contratacion->plan] ?? null,
            'llavePublica' => Onvo::llavePublica(),
            'sdk' => Onvo::SDK,
        ])->withHeaders([
            'Content-Security-Policy' => \App\Http\Middleware\CabecerasSeguridad::politica(pagoOnvo: true),
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(self "https://sdk.onvopay.com")',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function crearCobro(Contratacion $contratacion): void
    {
        $plan = PaginaInicialController::planes()[$contratacion->plan]['nombre'] ?? $contratacion->plan;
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
            'plan' => PaginaInicialController::planes()[$contratacion->plan] ?? null,
            'empresaCliente' => $contratacion->estado === Contratacion::PAGADA && Inquilino::habilitado() ? $contratacion->empresa : null,
            'enlaceAcceso' => $contratacion->estado === Contratacion::PAGADA ? self::enlaceAcceso($contratacion) : null,
        ]);
    }

    /** Pasarela simulada (solo desarrollo, sin llave de ONVO y con ONVO_SIMULAR=true). */
    public function simulador(Request $request, string $orden)
    {
        abort_unless(Onvo::simulada(), 404);
        abort_unless(in_array($orden, (array) $request->session()->get('contrataciones', []), true), 404);

        $contratacion = Contratacion::where('numero_orden', $orden)->where('estado', Contratacion::PENDIENTE)->firstOrFail();

        return view('contratar.simulador', self::datosVentana() + [
            'contratacion' => $contratacion,
            'plan' => PaginaInicialController::planes()[$contratacion->plan] ?? null,
        ]);
    }

    /**
     * Revisa en ONVO una contratación que quedó pendiente (el cliente cerró el navegador y el
     * webhook no llegó). La usa la tarea onvo:conciliar.
     */
    public function conciliar(Contratacion $contratacion): void
    {
        if ($contratacion->estado === Contratacion::PENDIENTE && $contratacion->sesion_pasarela && Onvo::configurado()) {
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
        if (Onvo::simulada()) {
            if ($contratacion->estado !== Contratacion::PENDIENTE) {
                return;
            }
            $resultado = [
                'aprobada' => $request->query('code') === '1',
                'auth' => $request->query('code') === '1' ? 'SIM' . random_int(100000, 999999) : null,
                'id' => null,
                'last' => '1111',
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
                $resultado = Onvo::consultar($contratacion->sesion_pasarela);
            } catch (Throwable $e) {
                Log::error('ONVO: no se pudo consultar el cobro', ['orden' => $contratacion->numero_orden, 'error' => $e->getMessage()]);

                return; // Queda PENDIENTE; la página de resultado lo explica
            }

            if ($resultado === null) {
                return;
            }
        }

        // El monto y la moneda cobrados tienen que venir y coincidir con lo calculado; si ONVO no
        // los informa, no se da por pagada (queda para revisar a mano en la consola)
        $montoCorrecto = $resultado['amount'] !== null && $resultado['currency'] !== null
            && abs((float) $resultado['amount'] - (float) $contratacion->total) < 0.005
            && strtoupper($resultado['currency']) === $contratacion->moneda;

        $pagada = $resultado['aprobada'] && $montoCorrecto;

        if (! $montoCorrecto) {
            Log::critical('ONVO: el monto aprobado no coincide con la contratación', [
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

        $datos = self::datosVentana();
        $plan = $datos['planes'][$contratacion->plan] ?? ['nombre' => Str::ucfirst($contratacion->plan)];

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
                    ->subject("{$contratacion->nombre_restaurante}: su plan {$plan['nombre']} está activo · {$datos['marca']}");
                if ($datos['correoVentas']) {
                    $mensaje->replyTo($datos['correoVentas'], $datos['marca']);
                }
            });
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el comprobante de la contratación', ['orden' => $contratacion->numero_orden, 'error' => $e->getMessage()]);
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
                'Nueva contratación pagada con tarjeta.',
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
            'plan' => PaginaInicialController::planes()[$contratacion->plan] ?? null,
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

    /** Datos que comparten la ventana de pago y las páginas de contratación. */
    public static function datosVentana(): array
    {
        return [
            'planes' => PaginaInicialController::planes(),
            'roles' => config('planes.roles'),
            'simbolo' => config('planes.simbolo'),
            'moneda' => config('planes.moneda', 'CRC'),
            'iva' => (float) config('planes.iva_porcentaje', 13),
            'provincias' => self::PROVINCIAS,
            'pagoDisponible' => Onvo::disponible(),
            'pagoSimulado' => Onvo::simulada(),
            'correoVentas' => config('restaurante.marca.correo'),
            'whatsapp' => config('restaurante.marca.whatsapp'),
            'marca' => config('restaurante.marca.nombre') ?: 'Arqenta System',
        ];
    }
}
