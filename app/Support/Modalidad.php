<?php

namespace App\Support;

/**
 * Cómo trabaja el negocio (EMPRESA, actualización 010). Lo eligen en Administración → Modalidad de servicio.
 *
 * - Operación: RESTAURANTE (meseros toman pedidos por mesa) o MOSTRADOR (soda o cafetería: la
 *   caja registra lo que se vendió, sin mesas ni meseros).
 * - Cocina: PANTALLA (pantalla de cocina), COMANDERA (cada pedido sale impreso en la cocina o el
 *   bar; para quien no tiene pantalla táctil) o SIN_COCINA (no hay nada que preparar).
 * - Venta rápida: ventas de mostrador (para llevar). Siempre encendida en MOSTRADOR.
 *
 * Sin las columnas (base sin la actualización 010 o pruebas en SQLite) vale lo de siempre:
 * restaurante con pantalla de cocina y sin venta rápida.
 */
final class Modalidad
{
    public const OPERACIONES = [
        'RESTAURANTE' => 'Restaurante con meseros',
        'MOSTRADOR' => 'Soda o cafetería (venta en mostrador)',
    ];

    public const COCINAS = [
        'PANTALLA' => 'Pantalla de cocina',
        'COMANDERA' => 'Comandera (impresora en cocina o bar)',
        'SIN_COCINA' => 'Sin cocina que avisar',
    ];

    /** Estados en que un pedido de mesa sigue abierto. */
    public const ESTADOS_ABIERTOS = ['ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO'];

    public static function operacion(): string
    {
        $valor = (string) (Empresa::datos()->modo_operacion ?? 'RESTAURANTE');

        return isset(self::OPERACIONES[$valor]) ? $valor : 'RESTAURANTE';
    }

    public static function cocina(): string
    {
        $valor = (string) (Empresa::datos()->modo_cocina ?? 'PANTALLA');

        return isset(self::COCINAS[$valor]) ? $valor : 'PANTALLA';
    }

    public static function esMostrador(): bool
    {
        return self::operacion() === 'MOSTRADOR';
    }

    public static function conPantalla(): bool
    {
        return self::cocina() === 'PANTALLA';
    }

    public static function conComandera(): bool
    {
        return self::cocina() === 'COMANDERA';
    }

    public static function ventaRapida(): bool
    {
        return self::esMostrador() || (int) (Empresa::datos()->venta_rapida ?? 0) === 1;
    }

    /**
     * Estados en que la caja puede cobrar un pedido de mesa. Con pantalla de cocina, cuando la
     * cocina lo terminó; sin pantalla nadie lo marca listo, así que se cobra cuando el cliente pide la cuenta.
     */
    public static function estadosCobrables(): array
    {
        return self::conPantalla() ? ['LISTO', 'ENTREGADO'] : self::ESTADOS_ABIERTOS;
    }

    /** Estados desde los que el mesero puede marcar entregado un pedido. */
    public static function estadosEntregables(): array
    {
        return self::conPantalla() ? ['LISTO'] : ['ABIERTO', 'EN_PREPARACION', 'LISTO'];
    }

    /** ¿Tiene sentido esta pantalla en la modalidad actual? (el menú esconde las que no). */
    public static function pantallaVisible(string $ruta): bool
    {
        return match ($ruta) {
            'mesero.index' => ! self::esMostrador(),
            'cocina.index' => self::conPantalla(),
            'comandera.index' => self::conComandera(),
            'venta-rapida.index' => self::ventaRapida(),
            // Factura electrónica de Hacienda: solo en Costa Rica
            'admin.fe.index', 'admin.fe.edit' => Pais::facturacionElectronica(),
            default => true,
        };
    }

    /** Texto del lugar de un pedido: «Mesa 4» o «Mostrador · Ana». */
    public static function lugar(?int $numeroMesa, ?string $tipoServicio = null, ?string $nombreCliente = null): string
    {
        if ($tipoServicio === 'MOSTRADOR' || $numeroMesa === null) {
            return 'Mostrador' . (filled($nombreCliente) ? ' · ' . $nombreCliente : '');
        }

        return 'Mesa ' . $numeroMesa;
    }
}
