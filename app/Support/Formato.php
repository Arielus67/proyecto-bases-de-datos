<?php

namespace App\Support;

/**
 * Formato único de cifras en pantalla (estilo Costa Rica): ₡4 200,00.
 * El separador de miles es un espacio que no se parte, para que un monto nunca quede en dos líneas.
 */
final class Formato
{
    private const MILES = "\u{00A0}";

    public static function numero(float|int|string|null $valor, int $decimales = 2): string
    {
        return number_format((float) $valor, $decimales, ',', self::MILES);
    }

    public static function colones(float|int|string|null $valor, int $decimales = 2): string
    {
        return '₡' . self::numero($valor, $decimales);
    }

    /** Monto en la moneda del restaurante, con el formato de su país: ₡4 200,00 · Q4,200.00 */
    public static function dinero(float|int|string|null $valor, int $decimales = 2): string
    {
        return Pais::dinero($valor, $decimales);
    }

    /**
     * Cifra de un precio: 12 900 o 14 577,50, sin decimales cuando es entera. Los miles van con un
     * espacio fino que no se parte (U+202F): en la letra monoespaciada de los precios, el espacio
     * normal deja un hueco del ancho de un dígito.
     */
    public static function cifra(float|int|string|null $valor, ?string $moneda = null): string
    {
        $valor = round((float) $valor, 2);
        $decimales = fmod($valor, 1.0) == 0.0 ? 0 : 2;

        // Dólares al estilo de EE. UU.: $1,250.50
        if (strtoupper((string) $moneda) === 'USD') {
            return number_format($valor, $decimales, '.', ',');
        }

        return number_format($valor, $decimales, ',', "\u{202F}");
    }

    /** Monto en una moneda (por defecto, la de los planes): ₡12 900 o ₡14 577,50. En dólares: $29. */
    public static function monto(float|int|string|null $valor, ?string $moneda = null): string
    {
        $moneda = strtoupper($moneda ?? (string) config('planes.moneda', 'CRC'));
        $simbolo = ['CRC' => '₡', 'USD' => '$'][$moneda] ?? $moneda . self::MILES;

        return $simbolo . self::cifra($valor, $moneda);
    }

    /** «colones» o «dólares», para los textos. */
    public static function nombreMoneda(?string $moneda = null): string
    {
        $moneda = strtoupper($moneda ?? (string) config('planes.moneda', 'CRC'));

        return ['CRC' => 'colones', 'USD' => 'dólares'][$moneda] ?? $moneda;
    }

    /** 13 → «13», 13.5 → «13,5» (sin ceros sobrantes) */
    public static function porcentaje(float|int|string|null $valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 2, ',', ''), '0'), ',');
    }
}
