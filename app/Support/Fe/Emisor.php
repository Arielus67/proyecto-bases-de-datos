<?php

namespace App\Support\Fe;

use App\Support\Empresa;
use App\Support\Ubicaciones;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Emisión de comprobantes electrónicos a partir de las facturas de caja.
 *
 *   emitirVenta()        Tras el cobro: reserva el consecutivo, arma y firma el tiquete (o la
 *                        factura, si el cliente tiene cédula) y lo deja PENDIENTE de envío.
 *   emitirNotaCredito()  Tras anular una factura cuyo comprobante llegó (o puede llegar) a
 *                        Hacienda: nota de crédito que lo anula.
 *   procesar()           Envía lo PENDIENTE y consulta lo ENVIADO; reprograma con espera
 *                        creciente si Hacienda no responde. Lo llama el comando fe:procesar
 *                        (cada minuto) y, justo después del cobro, la propia caja.
 *
 * Estados: PENDIENTE (firmado, por enviar) → ENVIADO (Hacienda lo recibió) → ACEPTADO o
 * RECHAZADO. ERROR = no se pudo armar o firmar (faltan datos o credenciales): necesita que un
 * administrador lo corrija y lo reintente desde el panel.
 *
 * Nada de esto detiene la caja: si algo falla, el cobro ya quedó hecho y el comprobante se
 * puede reprocesar.
 */
final class Emisor
{
    public const PENDIENTE = 'PENDIENTE';
    public const ENVIADO = 'ENVIADO';
    public const ACEPTADO = 'ACEPTADO';
    public const RECHAZADO = 'RECHAZADO';
    public const ERROR = 'ERROR';

    // ------------------------------------------------------------------
    // Validaciones previas
    // ------------------------------------------------------------------

    /**
     * Datos del restaurante que faltan para emitir. Lista vacía = todo listo.
     *
     * @return list<string>
     */
    public static function faltantes(?Configuracion $config = null): array
    {
        $config ??= Configuracion::actual();
        $e = Empresa::datos();
        $faltan = [];

        if (! $config) {
            return ['Falta aplicar la actualización 006 de la base de datos (php artisan restaurante:actualizar).'];
        }

        if (blank($e->identificacion ?? null)) {
            $faltan[] = 'La identificación (cédula) de la empresa.';
        }
        if (mb_strlen(trim((string) ($e->razon_social ?: $e->nombre_comercial))) < 5) {
            $faltan[] = 'La razón social (al menos 5 caracteres).';
        }
        if (! preg_match('/^\d{6}$/', preg_replace('/\D/', '', (string) ($e->actividad_economica ?? '')))) {
            $faltan[] = 'El código de actividad económica de 6 dígitos.';
        }
        if (($e->pais ?? 'CR') !== 'CR' || ! self::ubicacionEmisor()) {
            $faltan[] = 'La provincia, el cantón y el distrito de la empresa (Costa Rica).';
        }
        if (mb_strlen(trim((string) ($e->direccion ?? ''))) < 5) {
            $faltan[] = 'La dirección exacta de la empresa (otras señas).';
        }
        if (! filter_var($e->correo ?? null, FILTER_VALIDATE_EMAIL)) {
            $faltan[] = 'El correo electrónico de la empresa.';
        }
        if (! $config->tieneLlave()) {
            $faltan[] = 'La llave criptográfica (.p12) y su PIN.';
        }
        if (! $config->tieneCredenciales()) {
            $faltan[] = 'El usuario y la contraseña del ATV.';
        }

        return $faltan;
    }

    /**
     * Antes de cobrar: si la emisión está activa, cada producto del pedido debe tener CABYS.
     * Devuelve el mensaje de error para la caja o null si se puede cobrar.
     */
    public static function validarPedido(int $idPedido): ?string
    {
        if (! Configuracion::emisionActiva()) {
            return null;
        }

        $sinCabys = DB::connection()->table('DETALLE_PEDIDO as d')
            ->join('PRODUCTO as p', 'p.id_producto', '=', 'd.id_producto')
            ->where('d.id_pedido', $idPedido)
            ->where(fn ($q) => $q->whereNull('p.cabys')->orWhere('p.cabys', ''))
            ->distinct()
            ->pluck('p.nombre_producto');

        if ($sinCabys->isEmpty()) {
            return null;
        }

        return 'No se puede emitir el comprobante electrónico: ' . $sinCabys->implode(', ')
            . ' no ' . ($sinCabys->count() === 1 ? 'tiene' : 'tienen') . ' código CABYS. Un administrador debe agregarlo en Productos.';
    }

    // ------------------------------------------------------------------
    // Emisión
    // ------------------------------------------------------------------

    /** Crea el comprobante de una factura recién cobrada. Devuelve su id o null si la emisión está apagada. */
    public static function emitirVenta(int $idFactura): ?int
    {
        $config = Configuracion::actual();

        if (! $config?->activa()) {
            return null;
        }

        $bd = DB::connection();
        $existente = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_factura', $idFactura)->whereIn('tipo', [Documento::FACTURA, Documento::TIQUETE])->value('id_comprobante');

        if ($existente) {
            return (int) $existente;
        }

        $receptor = self::receptorDeFactura($idFactura);
        $tipo = $receptor ? Documento::FACTURA : Documento::TIQUETE;

        $id = self::reservar($config, $idFactura, $tipo, null, $receptor);
        self::firmar($id);

        return $id;
    }

    /**
     * Nota de crédito que anula el comprobante de venta de una factura. No se emite si la
     * venta nunca llegó a Hacienda (ERROR) o Hacienda ya la rechazó: no hay nada que anular.
     */
    public static function emitirNotaCredito(int $idFactura, string $motivo): ?int
    {
        $config = Configuracion::actual();

        if (! $config) {
            return null;
        }

        $bd = DB::connection();
        $venta = $bd->table('COMPROBANTE_ELECTRONICO')
            ->where('id_factura', $idFactura)
            ->whereIn('tipo', [Documento::FACTURA, Documento::TIQUETE])
            ->first();

        if (! $venta || in_array($venta->estado, [self::ERROR, self::RECHAZADO], true)) {
            return null;
        }

        $existente = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_factura', $idFactura)->where('tipo', Documento::NOTA_CREDITO)->value('id_comprobante');

        if ($existente) {
            return (int) $existente;
        }

        $receptor = $venta->tipo === Documento::FACTURA ? self::receptorDeFactura($idFactura) : null;
        $id = self::reservar($config, $idFactura, Documento::NOTA_CREDITO, (int) $venta->id_comprobante, $receptor, $motivo);
        self::firmar($id);

        return $id;
    }

    /**
     * Reserva el siguiente consecutivo y crea la fila del comprobante, en una sola transacción:
     * dos cajas cobrando a la vez nunca obtienen el mismo número.
     */
    private static function reservar(Configuracion $config, int $idFactura, string $tipo, ?int $idReferencia, ?array $receptor, ?string $motivo = null): int
    {
        $e = Empresa::datos();
        $identificacion = preg_replace('/\D/', '', (string) ($e->identificacion ?? ''));
        $fecha = Carbon::now('America/Costa_Rica');

        return DB::connection()->transaction(function () use ($config, $idFactura, $tipo, $idReferencia, $receptor, $motivo, $identificacion, $fecha) {
            $bd = DB::connection();
            $llave = ['tipo' => $tipo, 'sucursal' => $config->sucursal(), 'terminal' => $config->terminal()];

            $fila = $bd->table('CONSECUTIVO_FE')->where($llave)->lockForUpdate()->first();

            if ($fila) {
                $numero = (int) $fila->ultimo + 1;
                $bd->table('CONSECUTIVO_FE')->where($llave)->update(['ultimo' => $numero]);
            } else {
                $numero = 1;
                $bd->table('CONSECUTIVO_FE')->insert($llave + ['ultimo' => $numero]);
            }

            $consecutivo = Clave::consecutivo($config->sucursal(), $config->terminal(), $tipo, $numero);
            // Situación 3 («sin internet»): el comprobante se genera mientras no hay conexión con
            // Hacienda; se envía igual en cuanto vuelva (fe:procesar)
            $situacion = Hacienda::sinConexion() ? Clave::SITUACION_SIN_INTERNET : Clave::SITUACION_NORMAL;
            $clave = Clave::generar($fecha, $identificacion !== '' ? $identificacion : '0', $consecutivo, $situacion);

            return (int) $bd->table('COMPROBANTE_ELECTRONICO')->insertGetId([
                'id_factura' => $idFactura,
                'tipo' => $tipo,
                'clave' => $clave,
                'consecutivo' => $consecutivo,
                'fecha_emision' => $fecha->format('Y-m-d H:i:s'),
                'ambiente' => $config->ambiente(),
                'estado' => self::PENDIENTE,
                'receptor_nombre' => $receptor['nombre'] ?? null,
                'receptor_correo' => $receptor['correo'] ?? null,
                'detalle_estado' => $motivo ? mb_substr('Motivo: ' . $motivo, 0, 1000) : null,
                'id_referencia' => $idReferencia,
            ], 'id_comprobante');
        });
    }

    /**
     * Arma y firma el XML de un comprobante ya reservado (con su clave y fecha originales). Si
     * falla, queda en ERROR con el motivo; se puede reintentar tras corregir los datos.
     */
    public static function firmar(int $idComprobante): bool
    {
        $bd = DB::connection();
        $c = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->first();

        if (! $c) {
            return false;
        }

        try {
            $config = Configuracion::actual();
            $faltan = self::faltantes($config);

            if ($faltan) {
                throw new \RuntimeException('Faltan datos para emitir: ' . implode(' ', $faltan));
            }

            $xml = XmlComprobante::construir(self::datos($c));
            $firmado = Firmador::firmar($xml->xml(), (string) $config->llaveP12(), (string) $config->pinP12());

            $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->update([
                'xml_firmado' => $firmado,
                'total' => $xml->resumen()['total_comprobante'],
                'estado' => self::PENDIENTE,
                'detalle_estado' => $c->tipo === Documento::NOTA_CREDITO ? $c->detalle_estado : null,
                'proximo_intento' => null,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Factura electrónica: no se pudo firmar el comprobante', ['comprobante' => $idComprobante, 'error' => $e->getMessage()]);

            $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->update([
                'estado' => self::ERROR,
                'detalle_estado' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            return false;
        }
    }

    // ------------------------------------------------------------------
    // Envío y consulta
    // ------------------------------------------------------------------

    /** Avanza un comprobante un paso: enviar si está PENDIENTE, consultar si está ENVIADO. */
    public static function procesar(int $idComprobante): ?string
    {
        $bd = DB::connection();
        $c = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->first();

        if (! $c || ! in_array($c->estado, [self::PENDIENTE, self::ENVIADO], true)) {
            return $c->estado ?? null;
        }

        if ($c->estado === self::PENDIENTE && blank($c->xml_firmado) && ! self::firmar($idComprobante)) {
            return self::ERROR;
        }

        $c = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->first();

        try {
            $hacienda = Hacienda::desdeConfiguracion(Configuracion::actual());
        } catch (\Throwable $e) {
            return self::reprogramar($c, $e->getMessage());
        }

        return $c->estado === self::PENDIENTE ? self::enviar($c, $hacienda) : self::consultar($c, $hacienda);
    }

    /**
     * Intenta el envío apenas se haya respondido al navegador. Solo con PHP-FPM la respuesta
     * sale antes (fastcgi_finish_request); con Apache + mod_php la caja esperaría a Hacienda,
     * así que ahí el envío queda para fe:procesar, que corre cada minuto.
     */
    public static function enviarDespues(int $idComprobante): void
    {
        if (! function_exists('fastcgi_finish_request') || app()->runningInConsole()) {
            return;
        }

        defer(function () use ($idComprobante) {
            try {
                self::procesar($idComprobante);
            } catch (\Throwable $e) {
                Log::warning('Factura electrónica: envío diferido fallido', ['comprobante' => $idComprobante, 'error' => $e->getMessage()]);
            }
        });
    }

    /**
     * Comprobantes listos para otro intento (el comando fe:procesar recorre esta lista).
     *
     * @return list<int>
     */
    public static function porProcesar(int $limite = 50): array
    {
        return DB::connection()->table('COMPROBANTE_ELECTRONICO')
            ->whereIn('estado', [self::PENDIENTE, self::ENVIADO])
            ->where(fn ($q) => $q->whereNull('proximo_intento')->orWhere('proximo_intento', '<=', now()->format('Y-m-d H:i:s')))
            ->orderBy('id_comprobante')
            ->limit($limite)
            ->pluck('id_comprobante')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Vuelve a firmar y deja en cola un comprobante en ERROR (o reprograma uno atascado). */
    public static function reintentar(int $idComprobante): void
    {
        $bd = DB::connection();
        $c = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->first();

        if (! $c) {
            return;
        }

        if ($c->estado === self::ERROR) {
            self::firmar($idComprobante);
        }

        $bd->table('COMPROBANTE_ELECTRONICO')
            ->where('id_comprobante', $idComprobante)
            ->whereIn('estado', [self::PENDIENTE, self::ENVIADO])
            ->update(['proximo_intento' => null, 'intentos' => 0]);
    }

    private static function enviar(object $c, Hacienda $hacienda): string
    {
        $e = Empresa::datos();
        $receptor = null;

        if ($c->tipo === Documento::FACTURA || ($c->tipo === Documento::NOTA_CREDITO && $c->receptor_nombre)) {
            $r = self::receptorDeFactura((int) $c->id_factura);
            $receptor = $r ? ['tipo' => $r['tipo_identificacion'], 'numero' => preg_replace('/\D/', '', $r['identificacion'])] : null;
        }

        $resultado = $hacienda->enviar(
            $c->clave,
            Carbon::parse($c->fecha_emision, 'America/Costa_Rica')->format('Y-m-d\TH:i:sP'),
            ['tipo' => Documento::TIPOS_IDENTIFICACION[$e->tipo_identificacion] ?? '02', 'numero' => preg_replace('/\D/', '', (string) $e->identificacion)],
            $receptor,
            $c->xml_firmado,
        );

        return match ($resultado['resultado']) {
            Hacienda::RECIBIDO, Hacienda::YA_RECIBIDO => self::actualizar($c, self::ENVIADO, null, null, programarConsulta: true),
            Hacienda::RECHAZADO => self::actualizar($c, self::RECHAZADO, $resultado['detalle']),
            default => self::reprogramar($c, $resultado['detalle']),
        };
    }

    private static function consultar(object $c, Hacienda $hacienda): string
    {
        $r = $hacienda->consultar($c->clave);

        if ($r['transitorio']) {
            return self::reprogramar($c, $r['detalle']);
        }

        return match ($r['estado']) {
            'aceptado' => self::actualizar($c, self::ACEPTADO, $r['detalle'], $r['xml_respuesta']),
            'rechazado' => self::actualizar($c, self::RECHAZADO, $r['detalle'] ?? 'Rechazado por Hacienda.', $r['xml_respuesta']),
            // 404: Hacienda no lo tiene; se vuelve a enviar
            null => self::actualizar($c, self::PENDIENTE, $r['detalle'], programarConsulta: true),
            // recibido / procesando: todavía no hay respuesta
            default => self::reprogramar($c, 'Hacienda lo está procesando (' . $r['estado'] . ').'),
        };
    }

    private static function actualizar(object $c, string $estado, ?string $detalle, ?string $xmlRespuesta = null, bool $programarConsulta = false): string
    {
        $cambios = [
            'estado' => $estado,
            'detalle_estado' => $detalle !== null ? mb_substr($detalle, 0, 1000) : ($c->tipo === Documento::NOTA_CREDITO ? $c->detalle_estado : null),
            'intentos' => (int) $c->intentos + 1,
            // Hacienda tarda unos segundos en validar: la primera consulta va al minuto siguiente
            'proximo_intento' => $programarConsulta ? now()->addMinute()->format('Y-m-d H:i:s') : null,
        ];

        if ($xmlRespuesta !== null) {
            $cambios['xml_respuesta'] = $xmlRespuesta;
        }

        DB::connection()->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $c->id_comprobante)->update($cambios);

        // Aceptado: el cliente recibe su comprobante por correo (si dio uno)
        if ($estado === self::ACEPTADO) {
            Correo::enviar((int) $c->id_comprobante);
        }

        return $estado;
    }

    /** Hacienda no respondió: otro intento más tarde (1, 2, 4, 8 … minutos, con tope). */
    private static function reprogramar(object $c, ?string $detalle): string
    {
        $intentos = (int) $c->intentos + 1;
        $minutos = min(2 ** min($intentos - 1, 10), (int) config('factura_electronica.reintentos.espera_maxima_minutos', 60));

        DB::connection()->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $c->id_comprobante)->update([
            'intentos' => $intentos,
            'proximo_intento' => now()->addMinutes($minutos)->format('Y-m-d H:i:s'),
            'detalle_estado' => $detalle !== null ? mb_substr($detalle, 0, 1000) : $c->detalle_estado,
        ]);

        return $c->estado;
    }

    // ------------------------------------------------------------------
    // Datos del comprobante
    // ------------------------------------------------------------------

    /** Datos para XmlComprobante a partir de la fila del comprobante y su factura. */
    public static function datos(object $c): array
    {
        $bd = DB::connection();
        $e = Empresa::datos();
        $factura = $bd->table('FACTURA')->where('id_factura', $c->id_factura)->first();

        if (! $factura) {
            throw new \RuntimeException('La factura del comprobante no existe.');
        }

        $ubicacion = self::ubicacionEmisor();
        $identificacion = preg_replace('/\D/', '', (string) $e->identificacion);

        $datos = [
            'tipo' => $c->tipo,
            'clave' => $c->clave,
            'consecutivo' => $c->consecutivo,
            'fecha' => Carbon::parse($c->fecha_emision, 'America/Costa_Rica')->toDateTimeImmutable(),
            'proveedor_sistemas' => filled(config('factura_electronica.proveedor_sistemas')) ? config('factura_electronica.proveedor_sistemas') : $identificacion,
            'actividad' => preg_replace('/\D/', '', (string) $e->actividad_economica),
            'emisor' => [
                'nombre' => trim((string) ($e->razon_social ?: $e->nombre_comercial)),
                'tipo_identificacion' => Documento::TIPOS_IDENTIFICACION[$e->tipo_identificacion] ?? '02',
                'identificacion' => $identificacion,
                'nombre_comercial' => $e->razon_social ? $e->nombre_comercial : null,
                'provincia' => $ubicacion['provincia'] ?? null,
                'canton' => $ubicacion['canton'] ?? null,
                'distrito' => $ubicacion['distrito'] ?? null,
                'otras_senas' => (string) $e->direccion,
                'telefono' => $e->telefono,
                'correo' => (string) $e->correo,
            ],
            'receptor' => null,
            'lineas' => self::lineas($factura),
            'servicio' => self::servicio($factura),
            'medios_pago' => $bd->table('PAGO as pg')
                ->join('METODO_PAGO as mp', 'mp.id_metodo_pago', '=', 'pg.id_metodo_pago')
                ->where('pg.id_factura', $factura->id_factura)
                ->get(['mp.nombre_metodo', 'pg.monto'])
                ->map(fn ($p) => ['codigo' => Documento::medioPago($p->nombre_metodo), 'monto' => (string) $p->monto])
                ->all(),
            'referencia' => null,
        ];

        if ($c->tipo === Documento::FACTURA || ($c->tipo === Documento::NOTA_CREDITO && $c->receptor_nombre)) {
            $datos['receptor'] = self::receptorDeFactura((int) $c->id_factura);
        }

        if ($c->tipo === Documento::NOTA_CREDITO) {
            $original = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $c->id_referencia)->first();

            if (! $original) {
                throw new \RuntimeException('No se encontró el comprobante que anula la nota de crédito.');
            }

            $datos['referencia'] = [
                'tipo' => $original->tipo,
                'numero' => $original->clave,
                'fecha' => Carbon::parse($original->fecha_emision, 'America/Costa_Rica')->toDateTimeImmutable(),
                'codigo' => Documento::REFERENCIA_ANULA,
                'razon' => $factura->motivo_anulacion ?: 'Anulación del comprobante',
            ];
        }

        return $datos;
    }

    /**
     * Líneas del pedido con el descuento de la factura repartido en proporción al monto de
     * cada línea (la última absorbe el redondeo, así la suma es exactamente el descuento).
     */
    private static function lineas(object $factura): array
    {
        $filas = DB::connection()->table('DETALLE_PEDIDO as d')
            ->join('PRODUCTO as p', 'p.id_producto', '=', 'd.id_producto')
            ->where('d.id_pedido', $factura->id_pedido)
            ->orderBy('d.num_linea')
            ->get(['p.nombre_producto', 'p.cabys', 'd.cantidad', 'd.precio_unitario', 'd.notas']);

        $subtotal = Decimal::de((string) $factura->subtotal);
        $descuento = Decimal::de((string) $factura->descuento);
        $base = Decimal::restar($subtotal, $descuento);
        $tarifa = Decimal::comparar($base, '0') > 0
            ? (string) round((float) Decimal::dividir(Decimal::multiplicar(Decimal::de((string) $factura->impuesto_ventas), '100'), $base))
            : '13';

        $lineas = [];
        $repartido = '0';
        $ultima = count($filas) - 1;

        foreach ($filas as $i => $f) {
            $monto = Decimal::multiplicar(Decimal::de((string) $f->cantidad), Decimal::de((string) $f->precio_unitario));

            $parte = $i === $ultima
                ? Decimal::restar($descuento, $repartido)
                : Decimal::redondear(Decimal::dividir(Decimal::multiplicar($monto, $descuento), $subtotal));
            $repartido = Decimal::sumar($repartido, $parte);

            $lineas[] = [
                'cabys' => $f->cabys,
                'detalle' => $f->nombre_producto,
                'cantidad' => (string) $f->cantidad,
                'precio_unitario' => (string) $f->precio_unitario,
                'descuento' => $parte,
                'tarifa_iva' => $tarifa,
            ];
        }

        return $lineas;
    }

    private static function servicio(object $factura): ?array
    {
        $monto = Decimal::de((string) $factura->servicio);

        if (Decimal::esCero($monto)) {
            return null;
        }

        $base = Decimal::restar(Decimal::de((string) $factura->subtotal), Decimal::de((string) $factura->descuento));
        $porcentaje = Decimal::comparar($base, '0') > 0
            ? Decimal::redondear(Decimal::dividir(Decimal::multiplicar($monto, '100'), $base), 2)
            : '10';

        return ['porcentaje' => $porcentaje, 'monto' => $monto];
    }

    /** Receptor de la factura: el cliente, si tiene una cédula reconocible. */
    private static function receptorDeFactura(int $idFactura): ?array
    {
        $bd = DB::connection();
        $idCliente = $bd->table('FACTURA')->where('id_factura', $idFactura)->value('id_cliente');

        if (! $idCliente) {
            return null;
        }

        try {
            // vw_cliente devuelve la cédula descifrada
            $cliente = $bd->table('vw_cliente')->where('id_cliente', $idCliente)->first();
        } catch (\Throwable) {
            return null;
        }

        $cedula = preg_replace('/\D/', '', (string) ($cliente->cedula ?? ''));
        $tipo = $cedula !== '' ? Documento::tipoIdentificacionPorNumero($cedula) : null;

        if (! $tipo) {
            return null;
        }

        $nombre = trim($cliente->nombre . ' ' . $cliente->apellido);

        return [
            'nombre' => mb_strlen($nombre) >= 3 ? $nombre : str_pad($nombre, 3, '.'),
            'tipo_identificacion' => $tipo,
            'identificacion' => $cedula,
            'correo' => filter_var($cliente->correo, FILTER_VALIDATE_EMAIL) ? $cliente->correo : null,
        ];
    }

    /** Códigos de Hacienda de la ubicación del emisor: provincia (1), cantón (2), distrito (2). */
    private static function ubicacionEmisor(): ?array
    {
        $e = Empresa::datos();

        if (blank($e->provincia ?? null) || blank($e->canton ?? null) || blank($e->distrito ?? null)) {
            return null;
        }

        $provincia = collect(Ubicaciones::provincias('CR'))->first(fn ($p) => $p['codigo'] === $e->provincia || mb_strtolower($p['nombre']) === mb_strtolower($e->provincia));
        $canton = $provincia ? collect(Ubicaciones::cantones('CR', $provincia['codigo']))->first(fn ($c) => $c['codigo'] === $e->canton || mb_strtolower($c['nombre']) === mb_strtolower($e->canton)) : null;
        $distrito = $canton ? collect(Ubicaciones::distritos('CR', $provincia['codigo'], $canton['codigo']))->first(fn ($d) => $d['codigo'] === $e->distrito || mb_strtolower($d['nombre']) === mb_strtolower($e->distrito)) : null;

        if (! $distrito || ! preg_match('/^\d{5}$/', $distrito['codigo'])) {
            return null;
        }

        // Los códigos del archivo son acumulativos: cantón 701, distrito 70101
        return [
            'provincia' => $provincia['codigo'],
            'canton' => substr($canton['codigo'], -2),
            'distrito' => substr($distrito['codigo'], -2),
        ];
    }
}
