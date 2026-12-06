<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Monto a cobrar por un plan, calculado solo con config/planes.php.
 *
 * - Mensual: precio del plan + usuarios extra × precio del usuario extra (un mes).
 * - Anual: precio anual del plan + usuarios extra × precio del usuario extra × 12
 *   (el descuento anual aplica al plan, no a los usuarios extra).
 * - IVA: config('planes.iva_porcentaje') sobre el subtotal, redondeado a céntimos.
 */
final class Cotizacion
{
    public const MAX_EXTRA = 120;

    private function __construct(
        public readonly string $clave,
        public readonly array $plan,
        public readonly string $periodo,
        public readonly int $usuariosExtra,
        public readonly float $precioPlan,
        public readonly float $precioExtras,
        public readonly float $subtotal,
        public readonly float $iva,
        public readonly float $total,
        public readonly float $ivaPorcentaje,
        public readonly string $moneda,
    ) {}

    public static function calcular(string $clave, string $periodo, int $usuariosExtra = 0, ?string $moneda = null): self
    {
        $plan = config("planes.lista.{$clave}");

        if (! is_array($plan)) {
            throw new InvalidArgumentException('El plan no existe.');
        }
        if (! in_array($periodo, ['mensual', 'anual'], true)) {
            throw new InvalidArgumentException('El periodo debe ser mensual o anual.');
        }
        if ($usuariosExtra < 0 || $usuariosExtra > self::MAX_EXTRA) {
            throw new InvalidArgumentException('Cantidad de usuarios extra fuera de rango.');
        }

        // En dólares (PayPal) rigen los precios fijos en dólares del plan, no un tipo de cambio
        $moneda = strtoupper($moneda ?? 'CRC');
        if ($moneda === 'USD') {
            if (empty($plan['usd']['mensual'])) {
                throw new InvalidArgumentException('El plan no tiene precio en dólares.');
            }
            $plan = array_replace($plan, array_intersect_key((array) $plan['usd'], PreciosPlanes::CAMPOS));
        }

        $meses = $periodo === 'anual' ? 12 : 1;
        $precioPlan = (float) ($periodo === 'anual' ? $plan['anual'] : $plan['mensual']);
        $precioExtras = round($usuariosExtra * (float) $plan['usuario_extra'] * $meses, 2);
        $subtotal = round($precioPlan + $precioExtras, 2);
        $porcentaje = (float) config('planes.iva_porcentaje', 13);
        $iva = round($subtotal * $porcentaje / 100, 2);

        return new self(
            $clave, $plan + ['clave' => $clave], $periodo, $usuariosExtra, $precioPlan, $precioExtras,
            $subtotal, $iva, round($subtotal + $iva, 2), $porcentaje, $moneda,
        );
    }

    /** Usuarios extra que necesita un equipo (por rol) sobre lo que incluye el plan. */
    public static function usuariosExtraPara(string $clave, array $equipo): int
    {
        $incluidos = config("planes.lista.{$clave}.usuarios", []);
        $faltan = 0;

        foreach (['mesero', 'cajero', 'cocina'] as $rol) {
            $faltan += max(0, (int) ($equipo[$rol] ?? 0) - (int) ($incluidos[$rol] ?? 0));
        }

        return min($faltan, self::MAX_EXTRA);
    }

    /** Monto con dos decimales y punto, como lo guarda la base de datos. */
    public static function monto(float $valor): string
    {
        return number_format($valor, 2, '.', '');
    }
}
