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

    /** 13 → «13», 13.5 → «13,5» (sin ceros sobrantes) */
    public static function porcentaje(float|int|string|null $valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 2, ',', ''), '0'), ',');
    }
}
