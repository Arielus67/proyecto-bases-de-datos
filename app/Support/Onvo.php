<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo de la API de ONVO Pay (https://docs.onvopay.com).
 *
 * - POST /v1/payment-intents: el servidor crea el cobro con el monto calculado aquí.
 * - El formulario de ONVO (SDK https://sdk.onvopay.com/sdk.js, dentro de un iframe de ONVO) se
 *   muestra en nuestra página con la llave pública y el id del cobro; el número de tarjeta se
 *   escribe allí y nunca pasa por este servidor.
 * - GET /v1/payment-intents/{id}: estado real del cobro. El aviso del formulario, el retorno y los
 *   webhooks solo dicen qué revisar; el resultado se decide con esta consulta.
 *
 * Los montos van en la unidad menor de la moneda (céntimos de colón o centavos de dólar). Las llaves deciden el modo:
 * onvo_test_… cobra con tarjetas de prueba, onvo_live_… cobra de verdad.
 */
class Onvo
{
    public const SDK = 'https://sdk.onvopay.com/sdk.js';

    /**
     * Las dos llaves existen y son del mismo modo: una secreta de pruebas con una pública en vivo
     * (o al revés) crearía cobros que el formulario no puede pagar.
     */
    public static function configurado(): bool
    {
        if (! self::activo()) {
            return false;
        }

        $modo = self::modoDe((string) config('services.onvo.secret_key'), 'secret');

        return $modo !== null && $modo === self::modoDe((string) config('services.onvo.public_key'), 'publishable');
    }

    /** ONVO_ACTIVO: con false no se ofrece ningún pago con tarjeta (tampoco el simulado). */
    public static function activo(): bool
    {
        return (bool) config('services.onvo.activo', true);
    }

    /** «live» (cobra de verdad), «test» (tarjetas de prueba) o null si las llaves faltan o no coinciden. */
    public static function modo(): ?string
    {
        return self::configurado() ? self::modoDe((string) config('services.onvo.secret_key'), 'secret') : null;
    }

    public static function enVivo(): bool
    {
        return self::modo() === 'live';
    }

    /** Modo de una llave según su prefijo (onvo_live_secret_key_…, onvo_test_publishable_key_…). */
    public static function modoDe(string $llave, string $tipo): ?string
    {
        return preg_match('/^onvo_(live|test)_' . $tipo . '_key_\S+$/', $llave, $m) ? $m[1] : null;
    }

    public static function llavePublica(): string
    {
        return (string) config('services.onvo.public_key');
    }

    /**
     * Pasarela simulada para desarrollo: solo cuando no hay llave, se pidió
     * explícitamente (ONVO_SIMULAR=true) y la aplicación no está en producción.
     */
    public static function simulada(): bool
    {
        return self::activo()
            && ! self::configurado()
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

    /** Crea el cobro y devuelve su id. */
    public static function crearIntento(float $total, string $moneda, string $descripcion, array $metadatos = []): string
    {
        $respuesta = self::cliente()->post('payment-intents', array_filter([
            'amount' => self::centavos($total),
            'currency' => $moneda,
            'description' => $descripcion,
            // ONVO lo devuelve en los webhooks: así el aviso dice directamente qué orden revisar
            'metadata' => $metadatos ?: null,
        ], fn ($v) => $v !== null));

        $id = $respuesta->json('id');
        if (! $respuesta->successful() || ! is_string($id) || $id === '') {
            throw new RuntimeException('ONVO no creó el cobro (' . $respuesta->status() . '): ' . self::mensaje($respuesta->json()));
        }

        return $id;
    }

    /**
     * Resultado del cobro según ONVO, o null si todavía no hay uno definitivo
     * (sin pagar, o un intento fallido que el cliente puede repetir).
     *
     * @return array{aprobada: bool, auth: ?string, id: ?string, last: ?string, amount: ?string, currency: ?string, response: ?string, environment: ?string}|null
     */
    public static function consultar(string $intento): ?array
    {
        $respuesta = self::cliente()->get('payment-intents/' . rawurlencode($intento));
        if (! $respuesta->successful()) {
            throw new RuntimeException('No se pudo consultar el cobro en ONVO (' . $respuesta->status() . ').');
        }

        $i = $respuesta->json();
        $estado = $i['status'] ?? null;

        if (! in_array($estado, ['succeeded', 'canceled'], true)) {
            return null;
        }

        $aprobada = $estado === 'succeeded';
        $last = $i['paymentMethod']['card']['last4'] ?? null;
        $error = $i['lastPaymentError']['message'] ?? null;

        return [
            'aprobada' => $aprobada,
            'auth' => null,
            'id' => $i['id'] ?? $intento,
            'last' => $last !== null ? substr(preg_replace('/\D+/', '', (string) $last), -4) : null,
            'amount' => isset($i['amount']) ? number_format(((int) $i['amount']) / 100, 2, '.', '') : null,
            'currency' => $i['currency'] ?? null,
            'response' => $aprobada ? 'Pago aprobado' : ($error ?: 'Cobro cancelado'),
            'environment' => $i['mode'] ?? null,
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

    /**
     * Comprueba que ONVO acepta la llave secreta: consulta un cobro que no existe y espera
     * «no encontrado» (401 o 403 = llave rechazada). Devuelve [ok, detalle].
     *
     * @return array{0: bool, 1: string}
     */
    public static function probarLlave(): array
    {
        try {
            $respuesta = self::cliente()->get('payment-intents/verificacion_' . bin2hex(random_bytes(4)));
        } catch (\Throwable $e) {
            return [false, 'Sin conexión con ONVO: ' . $e->getMessage()];
        }

        return match (true) {
            in_array($respuesta->status(), [401, 403], true) => [false, 'ONVO rechazó la llave secreta (' . $respuesta->status() . ').'],
            $respuesta->status() >= 500 => [false, 'ONVO respondió con un error (' . $respuesta->status() . '); intente más tarde.'],
            default => [true, 'ONVO aceptó la llave secreta.'],
        };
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
