<?php

namespace App\Support\Fe;

/**
 * Tipos de comprobante y catálogos de Hacienda (anexos v4.4) que usa un restaurante.
 */
final class Documento
{
    public const FACTURA = '01';
    public const NOTA_CREDITO = '03';
    public const TIQUETE = '04';

    public const TIPOS = [self::FACTURA, self::NOTA_CREDITO, self::TIQUETE];

    public const NOMBRES = [
        self::FACTURA => 'Factura electrónica',
        self::NOTA_CREDITO => 'Nota de crédito electrónica',
        self::TIQUETE => 'Tiquete electrónico',
    ];

    /** Elemento raíz y espacio de nombres del XML de cada tipo. */
    private const RAICES = [
        self::FACTURA => ['FacturaElectronica', 'facturaElectronica'],
        self::NOTA_CREDITO => ['NotaCreditoElectronica', 'notaCreditoElectronica'],
        self::TIQUETE => ['TiqueteElectronico', 'tiqueteElectronico'],
    ];

    private const BASE_NS = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/';

    /** Tipo de identificación de EMPRESA / CLIENTE → código de Hacienda. */
    public const TIPOS_IDENTIFICACION = [
        'FISICA' => '01',
        'JURIDICA' => '02',
        'DIMEX' => '03',
        'NITE' => '04',
    ];

    /** Medios de pago v4.4 (TipoMedioPago). */
    public const MEDIO_EFECTIVO = '01';
    public const MEDIO_TARJETA = '02';
    public const MEDIO_TRANSFERENCIA = '04';
    public const MEDIO_SINPE_MOVIL = '06';
    public const MEDIO_OTROS = '99';

    /** Otros cargos: impuesto de servicio 10 % (restaurantes). */
    public const CARGO_SERVICIO = '06';

    /** Código del impuesto: IVA. */
    public const IMPUESTO_IVA = '01';

    /** Código del descuento: descuento comercial. */
    public const DESCUENTO_COMERCIAL = '07';

    /** Código de referencia: anula el documento de referencia. */
    public const REFERENCIA_ANULA = '01';

    /** Tarifa de IVA (porcentaje) → CodigoTarifaIVA. */
    private const TARIFAS_IVA = [
        '13.00' => '08',
        '8.00' => '07',
        '4.00' => '04',
        '2.00' => '03',
        '1.00' => '02',
        '0.50' => '09',
    ];

    public static function raiz(string $tipo): string
    {
        return self::RAICES[$tipo][0];
    }

    public static function espacioNombres(string $tipo): string
    {
        return self::BASE_NS . self::RAICES[$tipo][1];
    }

    public static function nombre(string $tipo): string
    {
        return self::NOMBRES[$tipo] ?? 'Comprobante';
    }

    public static function codigoTarifaIva(float $tarifa): ?string
    {
        return self::TARIFAS_IVA[number_format($tarifa, 2, '.', '')] ?? null;
    }

    /**
     * Código de medio de pago a partir del nombre del método de pago del restaurante
     * (tabla METODO_PAGO). Los nombres los define cada restaurante: se reconocen los usuales.
     */
    public static function medioPago(string $nombreMetodo): string
    {
        $nombre = mb_strtolower(trim($nombreMetodo));

        return match (true) {
            str_contains($nombre, 'efectivo') => self::MEDIO_EFECTIVO,
            str_contains($nombre, 'sinpe') => self::MEDIO_SINPE_MOVIL,
            str_contains($nombre, 'tarjeta'), str_contains($nombre, 'datáfono'), str_contains($nombre, 'datafono') => self::MEDIO_TARJETA,
            str_contains($nombre, 'transferencia'), str_contains($nombre, 'depósito'), str_contains($nombre, 'deposito') => self::MEDIO_TRANSFERENCIA,
            default => self::MEDIO_OTROS,
        };
    }

    /**
     * Tipo de identificación de Hacienda a partir del número (para clientes, que solo
     * guardan la cédula): física 9 dígitos, jurídica 10 que empiezan con 3, DIMEX 11 o 12,
     * NITE 10 dígitos que no empiezan con 3. Devuelve null si no calza con ninguno.
     */
    public static function tipoIdentificacionPorNumero(string $numero): ?string
    {
        $digitos = preg_replace('/\D/', '', $numero);

        return match (true) {
            strlen($digitos) === 9 && $digitos[0] !== '0' => '01',
            // Jurídicas: 2 (Gobierno Central), 3 (personas jurídicas), 4 (instituciones autónomas)
            strlen($digitos) === 10 && in_array($digitos[0], ['2', '3', '4'], true) => '02',
            in_array(strlen($digitos), [11, 12], true) => '03',
            strlen($digitos) === 10 => '04',
            default => null,
        };
    }

    /**
     * El catálogo CABYS separa bienes (secciones 0 a 4) de servicios (5 a 9); el resumen del
     * comprobante los suma por separado.
     */
    public static function esServicio(string $cabys): bool
    {
        return (int) $cabys[0] >= 5;
    }
}
