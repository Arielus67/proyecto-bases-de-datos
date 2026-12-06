<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;

/**
 * Idioma (español o inglés) y moneda (colones o dólares) de las páginas públicas: la página
 * comercial, las soluciones, la contratación, los documentos legales y el inicio de sesión.
 *
 * Se eligen con ?idioma=en|es y ?moneda=USD|CRC en cualquier página pública y se recuerdan en la
 * sesión y en una cookie de un año. Sin elección: español y colones (el idioma del navegador no
 * se usa: en Costa Rica muchos equipos están en inglés). Al elegir inglés sin elegir moneda, dólares.
 *
 * El sistema interno (caja, cocina, administración, consola) sigue en español: el middleware
 * «preferencias» solo se aplica a las rutas públicas.
 */
final class Preferencias
{
    public const IDIOMAS = ['es' => 'Español', 'en' => 'English'];

    public const MONEDAS = ['CRC', 'USD'];

    private const COOKIE_IDIOMA = 'arqenta_idioma';

    private const COOKIE_MONEDA = 'arqenta_moneda';

    private static string $idioma = 'es';

    private static ?string $moneda = null;

    public static function aplicar(Request $request): void
    {
        $idioma = self::elegir($request, 'idioma', self::COOKIE_IDIOMA, array_keys(self::IDIOMAS));
        $idioma ??= 'es';

        $moneda = self::elegir($request, 'moneda', self::COOKIE_MONEDA, self::MONEDAS, strtoupper(...));
        $moneda ??= $idioma === 'en' ? 'USD' : 'CRC';

        self::fijar($idioma, $moneda);
    }

    /** Fija idioma y moneda de esta petición (también lo usan las pruebas). */
    public static function fijar(string $idioma, string $moneda): void
    {
        self::$idioma = array_key_exists($idioma, self::IDIOMAS) ? $idioma : 'es';
        self::$moneda = in_array($moneda, self::MONEDAS, true) ? $moneda : 'CRC';

        App::setLocale(self::$idioma);
        config([
            'planes.moneda' => self::$moneda,
            'planes.simbolo' => config('planes.monedas.' . self::$moneda . '.simbolo', self::$moneda === 'USD' ? '$' : '₡'),
        ]);
    }

    public static function idioma(): string
    {
        return self::$idioma;
    }

    public static function ingles(): bool
    {
        return self::$idioma === 'en';
    }

    /** Moneda en que se muestran los precios de los planes. */
    public static function moneda(): string
    {
        return self::$moneda ?? (string) config('planes.moneda', 'CRC');
    }

    /** «colones» / «dólares» (o en inglés) para los textos. */
    public static function nombreMoneda(?string $moneda = null): string
    {
        $moneda ??= self::moneda();

        return (string) config('planes.monedas.' . $moneda . '.' . (self::ingles() ? 'nombre_en' : 'nombre'), $moneda);
    }

    /** La misma página con otro idioma o moneda (para los selectores). */
    public static function enlace(array $cambios): string
    {
        $request = request();

        return $request->url() . '?' . http_build_query(array_merge($request->except(['idioma', 'moneda']), $cambios));
    }

    /** Vuelve al español y colones (entre peticiones de las pruebas). */
    public static function reiniciar(): void
    {
        self::$idioma = 'es';
        self::$moneda = null;
    }

    /** Valor pedido en la URL (se guarda) o recordado en la sesión o la cookie. */
    private static function elegir(Request $request, string $parametro, string $cookie, array $validos, ?\Closure $normalizar = null): ?string
    {
        $normalizar ??= strtolower(...);
        $pedido = $request->query($parametro);

        if (is_string($pedido) && in_array($normalizar($pedido), $validos, true)) {
            $valor = $normalizar($pedido);
            if ($request->hasSession()) {
                $request->session()->put('preferencia_' . $parametro, $valor);
            }
            Cookie::queue($cookie, $valor, 60 * 24 * 365, null, null, null, true, false, 'lax');

            return $valor;
        }

        $guardado = ($request->hasSession() ? $request->session()->get('preferencia_' . $parametro) : null) ?? $request->cookie($cookie);

        return is_string($guardado) && in_array($normalizar($guardado), $validos, true) ? $normalizar($guardado) : null;
    }
}
