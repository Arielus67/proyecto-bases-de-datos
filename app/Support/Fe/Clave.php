<?php

namespace App\Support\Fe;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Numeración de los comprobantes electrónicos de Hacienda.
 *
 * Consecutivo (20 dígitos): sucursal (3) + terminal (5) + tipo de documento (2) + número (10).
 * Clave (50 dígitos): país 506 (3) + día, mes y año de emisión DDMMAA (6) + identificación del
 * emisor rellenada con ceros a 12 (12) + consecutivo (20) + situación (1) + código de
 * seguridad (8).
 */
final class Clave
{
    public const SITUACION_NORMAL = '1';
    public const SITUACION_CONTINGENCIA = '2';
    public const SITUACION_SIN_INTERNET = '3';

    public static function consecutivo(string $sucursal, string $terminal, string $tipo, int $numero): string
    {
        if (! preg_match('/^\d{3}$/', $sucursal) || ! preg_match('/^\d{5}$/', $terminal)) {
            throw new InvalidArgumentException('La sucursal lleva 3 dígitos y la terminal 5.');
        }
        if (! in_array($tipo, Documento::TIPOS, true)) {
            throw new InvalidArgumentException('Tipo de comprobante no válido: ' . $tipo);
        }
        if ($numero < 1 || $numero > 9999999999) {
            throw new InvalidArgumentException('El número del consecutivo debe estar entre 1 y 9 999 999 999.');
        }

        return $sucursal . $terminal . $tipo . str_pad((string) $numero, 10, '0', STR_PAD_LEFT);
    }

    public static function generar(
        DateTimeInterface $fecha,
        string $identificacionEmisor,
        string $consecutivo,
        string $situacion = self::SITUACION_NORMAL,
        ?string $codigoSeguridad = null,
    ): string {
        $identificacion = preg_replace('/\D/', '', $identificacionEmisor);

        if ($identificacion === '' || strlen($identificacion) > 12) {
            throw new InvalidArgumentException('La identificación del emisor debe tener entre 1 y 12 dígitos.');
        }
        if (! preg_match('/^\d{20}$/', $consecutivo)) {
            throw new InvalidArgumentException('El consecutivo debe tener 20 dígitos.');
        }
        if (! in_array($situacion, [self::SITUACION_NORMAL, self::SITUACION_CONTINGENCIA, self::SITUACION_SIN_INTERNET], true)) {
            throw new InvalidArgumentException('Situación del comprobante no válida.');
        }

        $codigoSeguridad ??= str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        if (! preg_match('/^\d{8}$/', $codigoSeguridad)) {
            throw new InvalidArgumentException('El código de seguridad debe tener 8 dígitos.');
        }

        return '506'
            . $fecha->format('dmy')
            . str_pad($identificacion, 12, '0', STR_PAD_LEFT)
            . $consecutivo
            . $situacion
            . $codigoSeguridad;
    }
}
