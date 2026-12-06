<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pago de los planes con PayPal (API REST «Orders v2»), en dólares: PayPal no acepta colones.
 *
 * 1. Se crea una orden con el monto calculado aquí y se lleva al cliente a aprobarla en PayPal.
 * 2. PayPal lo devuelve a /contratar/paypal/retorno?token={orden}; ahí el servidor captura el
 *    pago y lo da por bueno solo si la captura quedó COMPLETED con el mismo monto y moneda.
 * 3. Si el cliente aprobó pero no volvió, la tarea onvo:conciliar captura la orden aprobada.
 *
 * Credenciales: en developer.paypal.com → Apps & Credentials, una app REST (Client ID y Secret).
 * PAYPAL_MODO=sandbox usa cuentas de prueba; live cobra de verdad.
 */
final class PayPal
{
    /** PAYPAL_ACTIVO=false no ofrece PayPal aunque haya credenciales. */
    public static function activo(): bool
    {
        return (bool) config('services.paypal.activo', true);
    }

    public static function configurado(): bool
    {
        return self::activo()
            && (string) config('services.paypal.client_id') !== ''
            && (string) config('services.paypal.secret') !== '';
    }

    /** «live» o «sandbox». */
    public static function modo(): string
    {
        return config('services.paypal.modo') === 'live' ? 'live' : 'sandbox';
    }

    public static function enVivo(): bool
    {
        return self::configurado() && self::modo() === 'live';
    }

    /** Pago simulado para desarrollo: sin credenciales, PAYPAL_SIMULAR=true y fuera de producción. */
    public static function simulada(): bool
    {
        return self::activo() && ! self::configurado() && (bool) config('services.paypal.simular') && ! app()->environment('production');
    }

    public static function disponible(): bool
    {
        return self::configurado() || self::simulada();
    }

    /**
     * Crea la orden y devuelve [id, enlace para aprobarla]. El número de orden del sistema va como
     * referencia, factura y clave de idempotencia: reintentar no crea dos cobros.
     */
    public static function crearOrden(float $total, string $moneda, string $descripcion, string $orden, string $retorno, string $cancelar, string $idioma = 'es'): array
    {
        $respuesta = self::cliente()
            ->withHeaders(['PayPal-Request-Id' => 'orden-' . $orden])
            ->post('/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $orden,
                    'custom_id' => $orden,
                    'invoice_id' => $orden,
                    'description' => mb_substr($descripcion, 0, 127),
                    'amount' => ['currency_code' => strtoupper($moneda), 'value' => number_format($total, 2, '.', '')],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'brand_name' => mb_substr((string) (config('restaurante.marca.nombre') ?: 'Arqenta System'), 0, 127),
                    'locale' => $idioma === 'en' ? 'en-US' : 'es-XC',
                    'shipping_preference' => 'NO_SHIPPING',
                    'user_action' => 'PAY_NOW',
                    'return_url' => $retorno,
                    'cancel_url' => $cancelar,
                ]]],
            ]);

        $datos = self::exigir($respuesta, 'crear la orden');
        $enlace = collect($datos['links'] ?? [])->first(fn ($l) => in_array($l['rel'] ?? '', ['payer-action', 'approve'], true))['href'] ?? null;

        if (empty($datos['id']) || ! $enlace) {
            throw new RuntimeException('PayPal no devolvió el enlace para aprobar el pago.');
        }

        return [(string) $datos['id'], (string) $enlace];
    }

    /**
     * Estado de la orden, capturándola si el cliente ya la aprobó. Devuelve el resultado con la
     * misma forma que Onvo::consultar, o null si todavía no hay nada que decidir.
     */
    public static function consultar(string $idOrden): ?array
    {
        $orden = self::exigir(self::cliente()->get('/v2/checkout/orders/' . rawurlencode($idOrden)), 'consultar la orden');

        return match ($orden['status'] ?? '') {
            'APPROVED' => self::capturar($idOrden),
            'COMPLETED' => self::resultado($orden),
            'VOIDED' => self::resultado($orden, rechazada: true),
            default => null, // CREATED o PAYER_ACTION_REQUIRED: el cliente no ha terminado
        };
    }

    public static function capturar(string $idOrden): ?array
    {
        $respuesta = self::cliente()
            ->withHeaders(['PayPal-Request-Id' => 'captura-' . $idOrden])
            ->withBody('{}', 'application/json')
            ->post('/v2/checkout/orders/' . rawurlencode($idOrden) . '/capture');

        // Ya capturada en otra petición (retorno y conciliación a la vez): se lee como quedó
        if ($respuesta->status() === 422 && str_contains((string) $respuesta->body(), 'ORDER_ALREADY_CAPTURED')) {
            return self::resultado(self::exigir(self::cliente()->get('/v2/checkout/orders/' . rawurlencode($idOrden)), 'consultar la orden'));
        }

        // Fondos rechazados u otro error del pagador: la orden queda rechazada, no es una falla nuestra
        if ($respuesta->status() === 422) {
            return self::resultado(['id' => $idOrden, 'status' => 'DECLINED'], rechazada: true, mensaje: self::mensaje($respuesta->json()));
        }

        return self::resultado(self::exigir($respuesta, 'capturar el pago'));
    }

    /** Prueba las credenciales pidiendo un token. Devuelve [ok, detalle]. */
    public static function probarCredenciales(): array
    {
        try {
            self::token();

            return [true, 'Credenciales válidas (' . self::modo() . ').'];
        } catch (\Throwable $e) {
            return [false, $e->getMessage()];
        }
    }

    private static function resultado(array $orden, bool $rechazada = false, ?string $mensaje = null): array
    {
        $captura = $orden['purchase_units'][0]['payments']['captures'][0] ?? [];
        $completada = ! $rechazada && ($orden['status'] ?? '') === 'COMPLETED' && ($captura['status'] ?? '') === 'COMPLETED';

        return [
            'aprobada' => $completada,
            'auth' => $captura['id'] ?? null,
            'id' => $captura['id'] ?? ($orden['id'] ?? null),
            'last' => null,
            'amount' => isset($captura['amount']['value']) ? (float) $captura['amount']['value'] : null,
            'currency' => $captura['amount']['currency_code'] ?? null,
            'response' => $mensaje ?? ('PayPal: ' . ($captura['status'] ?? $orden['status'] ?? 'sin estado')
                . (isset($orden['payer']['email_address']) ? ' · ' . $orden['payer']['email_address'] : '')),
            'environment' => strtoupper(self::modo()),
        ];
    }

    private static function cliente(): PendingRequest
    {
        return Http::baseUrl(self::url())->acceptJson()->asJson()->timeout(20)->withToken(self::token());
    }

    private static function token(): string
    {
        if (! self::configurado()) {
            throw new RuntimeException('PayPal no está configurado.');
        }

        $respuesta = Http::baseUrl(self::url())->acceptJson()->asForm()->timeout(20)
            ->withBasicAuth((string) config('services.paypal.client_id'), (string) config('services.paypal.secret'))
            ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        $token = self::exigir($respuesta, 'iniciar sesión')['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('PayPal no devolvió un token de acceso.');
        }

        return $token;
    }

    private static function url(): string
    {
        return self::modo() === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private static function exigir(\Illuminate\Http\Client\Response $respuesta, string $accion): array
    {
        if ($respuesta->failed()) {
            throw new RuntimeException("PayPal no pudo {$accion} (HTTP {$respuesta->status()}): " . self::mensaje($respuesta->json()));
        }

        return (array) $respuesta->json();
    }

    private static function mensaje(mixed $cuerpo): string
    {
        if (! is_array($cuerpo)) {
            return 'sin detalle';
        }

        $detalle = $cuerpo['details'][0]['description'] ?? $cuerpo['details'][0]['issue'] ?? null;

        return trim(($cuerpo['message'] ?? $cuerpo['error_description'] ?? $cuerpo['name'] ?? 'sin detalle') . ($detalle ? ' ' . $detalle : ''));
    }
}
