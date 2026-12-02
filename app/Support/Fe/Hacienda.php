<?php

namespace App\Support\Fe;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * API de recepción de comprobantes de Hacienda.
 *
 *   token      OAuth2 «password grant» contra el IDP (Keycloak) con el usuario y la clave del
 *              ATV. Se guarda en caché hasta poco antes de vencer.
 *   enviar     POST /recepcion con la clave, el emisor, el receptor y el XML firmado (base64).
 *              202 = recibido; 400 = rechazado de entrada (X-Error-Cause dice por qué).
 *   consultar  GET /recepcion/{clave}: «ind-estado» (recibido, procesando, aceptado,
 *              rechazado, error) y el MensajeHacienda en «respuesta-xml».
 */
final class Hacienda
{
    public const RECIBIDO = 'recibido';
    public const YA_RECIBIDO = 'ya_recibido';
    public const RECHAZADO = 'rechazado';
    public const TRANSITORIO = 'transitorio';

    public function __construct(
        private readonly string $ambiente,
        private readonly string $usuario,
        private readonly string $clave,
    ) {}

    public static function desdeConfiguracion(Configuracion $config): self
    {
        if (! $config->tieneCredenciales() || $config->claveAtv() === null) {
            throw new RuntimeException('Faltan el usuario y la contraseña del ATV para enviar comprobantes a Hacienda.');
        }

        return new self($config->ambiente(), (string) $config->usuarioAtv(), (string) $config->claveAtv());
    }

    private const CLAVE_SIN_CONEXION = 'fe.sin_conexion';

    /**
     * ¿La última comunicación con Hacienda falló por falta de conexión (en los últimos 30 min)?
     * Los comprobantes generados mientras tanto llevan la situación 3 («sin internet»).
     */
    public static function sinConexion(): bool
    {
        try {
            return (bool) Cache::get(self::CLAVE_SIN_CONEXION, false);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function registrarConexion(bool $hay): void
    {
        try {
            $hay ? Cache::forget(self::CLAVE_SIN_CONEXION) : Cache::put(self::CLAVE_SIN_CONEXION, true, now()->addMinutes(30));
        } catch (\Throwable) {
            // Sin caché no se marca la situación; el comprobante sale como normal
        }
    }

    /** Pide un token nuevo (sin caché). Sirve para «Probar conexión». */
    public function probarCredenciales(): void
    {
        Cache::forget($this->claveCache());
        $this->token();
    }

    /**
     * @return array{resultado: string, estado_http: int, detalle: ?string}
     */
    public function enviar(string $clave, string $fecha, array $emisor, ?array $receptor, string $xmlFirmado): array
    {
        $cuerpo = [
            'clave' => $clave,
            'fecha' => $fecha,
            'emisor' => [
                'tipoIdentificacion' => $emisor['tipo'],
                'numeroIdentificacion' => $emisor['numero'],
            ],
            'comprobanteXml' => base64_encode($xmlFirmado),
        ];

        if ($receptor) {
            $cuerpo['receptor'] = [
                'tipoIdentificacion' => $receptor['tipo'],
                'numeroIdentificacion' => $receptor['numero'],
            ];
        }

        try {
            $respuesta = $this->conToken(fn (PendingRequest $p) => $p->post($this->url('recepcion'), $cuerpo));
        } catch (ConnectionException $e) {
            self::registrarConexion(false);

            return ['resultado' => self::TRANSITORIO, 'estado_http' => 0, 'detalle' => 'Sin conexión con Hacienda: ' . $e->getMessage()];
        } catch (RuntimeException $e) {
            return ['resultado' => self::TRANSITORIO, 'estado_http' => 0, 'detalle' => $e->getMessage()];
        }

        $causa = $respuesta->header('X-Error-Cause') ?: null;

        if ($respuesta->successful()) {
            return ['resultado' => self::RECIBIDO, 'estado_http' => $respuesta->status(), 'detalle' => null];
        }

        // Reenvío de algo que Hacienda ya tenía (p. ej. se cortó la conexión tras el POST)
        if ($respuesta->status() === 400 && $causa && preg_match('/ya fue recibid/iu', $causa) && str_contains($causa, $clave)) {
            return ['resultado' => self::YA_RECIBIDO, 'estado_http' => 400, 'detalle' => $causa];
        }

        if ($respuesta->status() === 400) {
            return ['resultado' => self::RECHAZADO, 'estado_http' => 400, 'detalle' => $causa ?? mb_substr($respuesta->body(), 0, 500)];
        }

        return ['resultado' => self::TRANSITORIO, 'estado_http' => $respuesta->status(), 'detalle' => $causa ?? mb_substr($respuesta->body(), 0, 300)];
    }

    /**
     * @return array{estado: ?string, xml_respuesta: ?string, detalle: ?string, transitorio: bool}
     */
    public function consultar(string $clave): array
    {
        try {
            $respuesta = $this->conToken(fn (PendingRequest $p) => $p->get($this->url('recepcion') . $clave));
        } catch (ConnectionException $e) {
            self::registrarConexion(false);

            return ['estado' => null, 'xml_respuesta' => null, 'detalle' => 'Sin conexión con Hacienda: ' . $e->getMessage(), 'transitorio' => true];
        } catch (RuntimeException $e) {
            return ['estado' => null, 'xml_respuesta' => null, 'detalle' => $e->getMessage(), 'transitorio' => true];
        }

        if ($respuesta->status() === 404) {
            return ['estado' => null, 'xml_respuesta' => null, 'detalle' => 'Hacienda no tiene registrado el comprobante.', 'transitorio' => false];
        }

        if (! $respuesta->successful()) {
            return ['estado' => null, 'xml_respuesta' => null, 'detalle' => 'Hacienda respondió HTTP ' . $respuesta->status(), 'transitorio' => true];
        }

        $estado = mb_strtolower((string) ($respuesta->json('ind-estado') ?? $respuesta->json('indEstado') ?? ''));
        $xml = base64_decode((string) ($respuesta->json('respuesta-xml') ?? $respuesta->json('respuestaXml') ?? ''), true) ?: null;

        return [
            'estado' => $estado ?: null,
            'xml_respuesta' => $xml,
            'detalle' => $xml ? self::detalleMensaje($xml) : null,
            'transitorio' => false,
        ];
    }

    /** Texto «DetalleMensaje» del MensajeHacienda (motivo del rechazo). */
    public static function detalleMensaje(string $xml): ?string
    {
        $doc = new \DOMDocument();

        if (! @$doc->loadXML($xml, LIBXML_NONET)) {
            return null;
        }

        $nodo = $doc->getElementsByTagName('DetalleMensaje')->item(0);

        return $nodo ? trim(mb_substr($nodo->textContent, 0, 1000)) : null;
    }

    private function conToken(callable $peticion): Response
    {
        $respuesta = $peticion($this->http()->withToken($this->token())->acceptJson());

        if ($respuesta->status() === 401) {
            Cache::forget($this->claveCache());
            $respuesta = $peticion($this->http()->withToken($this->token())->acceptJson());
        }

        // Hubo respuesta (aunque sea un error HTTP): hay conexión
        self::registrarConexion(true);

        return $respuesta;
    }

    private function token(): string
    {
        $guardado = Cache::get($this->claveCache());

        if (is_string($guardado) && $guardado !== '') {
            return $guardado;
        }

        try {
            $respuesta = $this->http()->asForm()->post($this->url('idp'), [
                'grant_type' => 'password',
                'client_id' => $this->url('client_id'),
                'username' => $this->usuario,
                'password' => $this->clave,
            ]);
        } catch (ConnectionException $e) {
            self::registrarConexion(false);

            throw new RuntimeException('No se pudo conectar con Hacienda: ' . $e->getMessage());
        }

        if (in_array($respuesta->status(), [400, 401], true)) {
            throw new RuntimeException('Hacienda rechazó el usuario o la contraseña del ATV (' . $this->ambiente . ').');
        }

        if (! $respuesta->successful() || ! $respuesta->json('access_token')) {
            throw new RuntimeException('Hacienda no entregó el token de acceso (HTTP ' . $respuesta->status() . ').');
        }

        $token = (string) $respuesta->json('access_token');
        $segundos = max(30, (int) $respuesta->json('expires_in', 300) - 30);
        Cache::put($this->claveCache(), $token, $segundos);

        return $token;
    }

    private function http(): PendingRequest
    {
        return Http::timeout((int) config('factura_electronica.http.timeout', 20))
            ->connectTimeout((int) config('factura_electronica.http.connect_timeout', 8));
    }

    private function url(string $clave): string
    {
        return (string) config("factura_electronica.ambientes.{$this->ambiente}.{$clave}");
    }

    private function claveCache(): string
    {
        return 'fe.token.' . hash('sha256', $this->ambiente . '|' . $this->usuario);
    }
}
