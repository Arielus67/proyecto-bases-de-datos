<?php

namespace App\Support\Fe;

/**
 * Aritmética decimal exacta (bcmath) para los montos del comprobante. Hacienda revisa que
 * cada total sea la suma exacta de sus partes con 5 decimales: con float los centésimos
 * acumulados terminan en rechazos.
 */
final class Decimal
{
    private const ESCALA = 10;

    public static function de(int|float|string|null $valor): string
    {
        if ($valor === null || $valor === '') {
            return '0';
        }

        if (is_float($valor)) {
            // Un float con más de 10 decimales no aparece en montos de caja
            $valor = number_format($valor, self::ESCALA, '.', '');
        }

        $valor = trim((string) $valor);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $valor)) {
            throw new \InvalidArgumentException('Monto no válido: ' . $valor);
        }

        return $valor;
    }

    public static function sumar(string ...$valores): string
    {
        $total = '0';

        foreach ($valores as $v) {
            $total = bcadd($total, $v, self::ESCALA);
        }

        return $total;
    }

    public static function restar(string $a, string $b): string
    {
        return bcsub($a, $b, self::ESCALA);
    }

    public static function multiplicar(string $a, string $b): string
    {
        return bcmul($a, $b, self::ESCALA);
    }

    public static function dividir(string $a, string $b): string
    {
        return bccomp($b, '0', self::ESCALA) === 0 ? '0' : bcdiv($a, $b, self::ESCALA);
    }

    public static function porcentaje(string $base, string $porcentaje): string
    {
        return self::dividir(self::multiplicar($base, $porcentaje), '100');
    }

    /** Redondeo «mitad hacia arriba» (alejándose de cero) a $decimales. */
    public static function redondear(string $valor, int $decimales = 5): string
    {
        $mitad = '0.' . str_repeat('0', $decimales) . '5';

        return bccomp($valor, '0', self::ESCALA) < 0
            ? bcsub($valor, $mitad, $decimales)
            : bcadd($valor, $mitad, $decimales);
    }

    /** Texto para el XML: 5 decimales con punto. */
    public static function xml(string $valor, int $decimales = 5): string
    {
        return self::redondear($valor, $decimales);
    }

    public static function comparar(string $a, string $b): int
    {
        return bccomp($a, $b, self::ESCALA);
    }

    public static function esCero(string $valor): bool
    {
        return bccomp($valor, '0', self::ESCALA) === 0;
    }
}
