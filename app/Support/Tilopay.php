<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo de la API de Tilopay (https://tilopay.com/developers).
 *
 * - login: POST /login {apiuser, password} → access_token (24 h; se guarda en caché 23 h).
 * - processPayment: devuelve la URL del formulario de pago alojado por Tilopay; el número de
 *   tarjeta se escribe allí y nunca pasa por este servidor.
 * - consult: estado real de la transacción por número de orden. El retorno del navegador solo
 *   identifica la orden; el resultado se decide con esta consulta.
 *
 * Pruebas y producción usan el mismo host; el modo de pruebas se activa en el panel de Tilopay.
 */
class Tilopay
{
    public static function configurado(): bool
    {
        return filled(config('services.tilopay.api_user'))
            && filled(config('services.tilopay.api_password'))
            && filled(config('services.tilopay.key'));
    }

    /**
     * Pasarela simulada para desarrollo: solo cuando no hay credenciales, se pidió
     * explícitamente (TILOPAY_SIMULAR=true) y la aplicación no está en producción.
     */
    public static function simulada(): bool
    {
        return ! self::configurado()
            && (bool) config('services.tilopay.simular')
            && ! app()->environment('production');
    }

    public static function disponible(): bool
    {
        return self::configurado() || self::simulada();
    }

    /** URL del formulario de pago de Tilopay para la orden. */
    public static function crearPago(array $datos): string
    {
        $respuesta = self::post('processPayment', $datos + [
            'key' => config('services.tilopay.key'),
            'capture' => '1',
            'subscription' => '0',
            'platform' => 'arqenta-system',
            'hashVersion' => 'V2',
            'token_version' => 'v2',
        ]);

        $url = $respuesta->json('url');

        if (! $respuesta->successful() || (string) $respuesta->json('type') !== '100' || ! is_string($url)
            || ! str_starts_with($url, 'https://')) {
            throw new RuntimeException('Tilopay no generó el formulario de pago: ' . ($respuesta->json('message') ?? $respuesta->status()));
        }

        return $url;
    }

    /**
     * Última transacción de la orden según Tilopay, o null si todavía no hay ninguna.
     *
     * @return array{code: string, aprobada: bool, auth: ?string, id: ?string, last: ?string, amount: ?string, currency: ?string, response: ?string, environment: ?string}|null
     */
    public static function consultar(string $orden): ?array
    {
        $respuesta = self::post('consult', [
            'key' => config('services.tilopay.key'),
            'orderNumber' => $orden,
        ]);

        if (! $respuesta->successful()) {
            throw new RuntimeException('No se pudo consultar la orden en Tilopay (' . $respuesta->status() . ').');
        }

        $transacciones = $respuesta->json('response');
        if (! is_array($transacciones) || $transacciones === []) {
            return null;
        }

        // Si hubo varios intentos, cuenta uno aprobado; si no, el último
        $aprobada = collect($transacciones)->first(fn ($t) => (string) ($t['code'] ?? '') === '1');
        $t = $aprobada ?? end($transacciones);

        return [
            'code' => (string) ($t['code'] ?? ''),
            'aprobada' => (string) ($t['code'] ?? '') === '1',
            'auth' => isset($t['auth']) ? (string) $t['auth'] : null,
            'id' => isset($t['id_tilopay']) ? (string) $t['id_tilopay'] : null,
            'last' => isset($t['last']) ? substr(preg_replace('/\D+/', '', (string) $t['last']), -4) : null,
            'amount' => isset($t['amount']) ? (string) $t['amount'] : null,
            'currency' => isset($t['currency']) ? (string) $t['currency'] : null,
            'response' => isset($t['response']) ? (string) $t['response'] : null,
            'environment' => isset($t['environment']) ? (string) $t['environment'] : null,
        ];
    }

    private static function token(): string
    {
        return Cache::remember('tilopay.token', now()->addHours(23), function () {
            $respuesta = Http::baseUrl(self::base())->acceptJson()->asJson()->timeout(15)
                ->post('login', [
                    'apiuser' => config('services.tilopay.api_user'),
                    'password' => config('services.tilopay.api_password'),
                ]);

            $token = $respuesta->json('access_token');
            if (! $respuesta->successful() || ! is_string($token) || $token === '') {
                throw new RuntimeException('Tilopay rechazó las credenciales de la API (' . $respuesta->status() . ').');
            }

            return $token;
        });
    }

    /** POST autenticado; si el token venció antes de tiempo (401), se pide otro una vez. */
    private static function post(string $ruta, array $datos): Response
    {
        $enviar = fn () => Http::baseUrl(self::base())->acceptJson()->asJson()->timeout(20)
            ->withToken(self::token())->post($ruta, $datos);

        $respuesta = $enviar();
        if ($respuesta->status() === 401) {
            Cache::forget('tilopay.token');
            $respuesta = $enviar();
        }

        return $respuesta;
    }

    private static function base(): string
    {
        return rtrim((string) config('services.tilopay.url', 'https://app.tilopay.com/api/v1'), '/') . '/';
    }
}
