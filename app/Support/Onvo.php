<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo de la API de ONVO Pay (https://docs.onvopay.com).
 *
 * - POST /v1/checkout/sessions/one-time-link: crea una sesión de cobro y devuelve la URL del
 *   formulario alojado por ONVO; el número de tarjeta se escribe allí y nunca pasa por este servidor.
 * - GET /v1/checkout/sessions/{id} y GET /v1/payment-intents/{id}: estado real del cobro. El
 *   retorno del navegador y los webhooks solo avisan; el resultado se decide con esta consulta.
 *
 * Los montos van en la unidad menor de la moneda (centavos de dólar). La llave secreta decide el
 * modo: onvo_test_secret_key_… cobra con tarjetas de prueba, onvo_live_secret_key_… cobra de verdad.
 */
class Onvo
{
    public static function configurado(): bool
    {
        return str_starts_with((string) config('services.onvo.secret_key'), 'onvo_');
    }

    /**
     * Pasarela simulada para desarrollo: solo cuando no hay llave, se pidió
     * explícitamente (ONVO_SIMULAR=true) y la aplicación no está en producción.
     */
    public static function simulada(): bool
    {
        return ! self::configurado()
            && (bool) config('services.onvo.simular')
            && ! app()->environment('production');
    }

    public static function disponible(): bool
    {
        return self::configurado() || self::simulada();
    }

    /** Monto en centavos, como lo pide ONVO. */
    public static function centavos(float $monto): int
    {
        return (int) round($monto * 100);
    }

    /**
     * Crea la sesión de cobro.
     *
     * @return array{id: string, url: string}
     */
    public static function crearSesion(array $datos): array
    {
        $respuesta = self::cliente()->post('checkout/sessions/one-time-link', [
            'lineItems' => [[
                'quantity' => 1,
                'unitAmount' => self::centavos($datos['total']),
                'currency' => $datos['moneda'],
                'description' => $datos['descripcion'],
            ]],
            'customerEmail' => $datos['correo'],
            'redirectUrl' => $datos['retorno'],
            'cancelUrl' => $datos['cancelado'],
            'metadata' => ['orden' => $datos['orden']],
        ]);

        $id = $respuesta->json('id');
        $url = $respuesta->json('url');

        if (! $respuesta->successful() || ! is_string($id) || $id === '' || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new RuntimeException('ONVO no generó el formulario de pago (' . $respuesta->status() . '): ' . self::mensaje($respuesta->json()));
        }

        return ['id' => $id, 'url' => $url];
    }

    /**
     * Resultado de la sesión según ONVO, o null si todavía no hay resultado (el cliente no ha pagado).
     *
     * @return array{aprobada: bool, auth: ?string, id: ?string, last: ?string, amount: ?string, currency: ?string, response: ?string, environment: ?string}|null
     */
    public static function consultar(string $sesion, bool $cancelada = false): ?array
    {
        $respuesta = self::cliente()->get('checkout/sessions/' . rawurlencode($sesion));
        if (! $respuesta->successful()) {
            throw new RuntimeException('No se pudo consultar la sesión en ONVO (' . $respuesta->status() . ').');
        }

        $s = $respuesta->json();
        $pagada = ($s['paymentStatus'] ?? null) === 'paid';
        $intento = null;

        if (! empty($s['paymentIntentId'])) {
            $consulta = self::cliente()->get('payment-intents/' . rawurlencode($s['paymentIntentId']));
            $intento = $consulta->successful() ? $consulta->json() : null;
        }

        if ($pagada) {
            // Con el intento a mano, solo cuenta si ONVO lo da por cobrado
            $aprobada = $intento === null || ($intento['status'] ?? null) === 'succeeded';
        } elseif (($s['status'] ?? null) === 'expired' || $cancelada) {
            $aprobada = false;
        } else {
            return null; // Sesión abierta: el cliente todavía puede pagar
        }

        $centavos = $intento['amount'] ?? $s['amountTotal'] ?? null;
        $last = $intento['paymentMethod']['card']['last4'] ?? null;
        $error = $intento['lastPaymentError']['message'] ?? null;

        return [
            'aprobada' => $aprobada,
            'auth' => null,
            'id' => $s['paymentIntentId'] ?? null,
            'last' => $last !== null ? substr(preg_replace('/\D+/', '', (string) $last), -4) : null,
            'amount' => $centavos !== null ? number_format(((int) $centavos) / 100, 2, '.', '') : null,
            'currency' => $intento['currency'] ?? $s['currency'] ?? null,
            'response' => $aprobada ? 'Pago aprobado' : ($error ?: ($cancelada ? 'Pago cancelado' : 'La sesión de pago venció')),
            'environment' => $s['mode'] ?? null,
        ];
    }

    /**
     * Verifica que un webhook venga de ONVO.
     * Formato actual: X-Onvo-Signature «t=…,v1=…» = HMAC-SHA256 de «t.cuerpo» con el secreto whsec_….
     * Formato anterior: X-Webhook-Secret con el secreto webhook_secret_… tal cual.
     */
    public static function webhookValido(Request $request): bool
    {
        $secreto = (string) config('services.onvo.webhook_secret');
        if ($secreto === '') {
            return false;
        }

        if (! str_starts_with($secreto, 'whsec_')) {
            return hash_equals($secreto, (string) $request->header('X-Webhook-Secret'));
        }

        $tiempo = null;
        $firmas = [];
        foreach (explode(',', (string) $request->header('X-Onvo-Signature')) as $parte) {
            [$clave, $valor] = array_pad(explode('=', trim($parte), 2), 2, '');
            if ($clave === 't') {
                $tiempo = $valor;
            } elseif ($clave === 'v1') {
                $firmas[] = $valor;
            }
        }

        if (! ctype_digit((string) $tiempo) || abs(time() - (int) $tiempo) > 300) {
            return false;
        }

        $esperada = hash_hmac('sha256', $tiempo . '.' . $request->getContent(), $secreto);
        foreach ($firmas as $firma) {
            if (hash_equals($esperada, $firma)) {
                return true;
            }
        }

        return false;
    }

    private static function cliente(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.onvo.url', 'https://api.onvopay.com/v1'), '/') . '/')
            ->withToken((string) config('services.onvo.secret_key'))
            ->acceptJson()->asJson()->timeout(20);
    }

    private static function mensaje(mixed $cuerpo): string
    {
        if (! is_array($cuerpo)) {
            return 'sin detalle';
        }

        $mensaje = $cuerpo['message'] ?? $cuerpo['error'] ?? 'sin detalle';

        return is_array($mensaje) ? implode('; ', array_map('strval', $mensaje)) : (string) $mensaje;
    }
}
