<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * País donde opera el restaurante (config/paises.php): moneda, formato de cifras, impuesto,
 * formas de pago y si hay facturación electrónica de Hacienda (solo Costa Rica).
 */
final class Pais
{
    /** @return array<string, array> Los países disponibles, por código ISO. */
    public static function lista(): array
    {
        return (array) config('paises', []);
    }

    public static function existe(?string $codigo): bool
    {
        return is_string($codigo) && array_key_exists($codigo, self::lista());
    }

    /** Código del país del restaurante. Uno fuera de la lista se trata como Costa Rica. */
    public static function codigo(): string
    {
        $codigo = (string) (Empresa::datos()->pais ?? 'CR');

        return self::existe($codigo) ? $codigo : 'CR';
    }

    public static function datos(?string $codigo = null): array
    {
        return self::lista()[$codigo ?? self::codigo()] ?? self::lista()['CR'];
    }

    public static function moneda(): string
    {
        return self::datos()['moneda'];
    }

    public static function simbolo(): string
    {
        return self::datos()['simbolo'];
    }

    /** Nombre del impuesto al consumo: IVA, ITBMS o ISV. */
    public static function impuesto(): string
    {
        return self::datos()['impuesto'];
    }

    public static function esCostaRica(): bool
    {
        return self::codigo() === 'CR';
    }

    /** La facturación electrónica (Hacienda) existe solo en Costa Rica. */
    public static function facturacionElectronica(): bool
    {
        return (bool) (self::datos()['facturacion_electronica'] ?? false);
    }

    /** ¿Se puede recibir dólares en caja? Solo con moneda propia y tipo de cambio conocido. */
    public static function aceptaDolares(): bool
    {
        return self::moneda() !== 'USD' && TipoCambio::actual() !== null;
    }

    /** 4 200,00 en Costa Rica; 4,200.00 en el resto de la región. */
    public static function numero(float|int|string|null $valor, int $decimales = 2): string
    {
        [$decimal, $miles] = self::datos()['formato'];

        return number_format((float) $valor, $decimales, $decimal, $miles === ' ' ? "\u{00A0}" : $miles);
    }

    /** ₡4 200,00 · Q4,200.00 · C$4,200.00 · L4,200.00 · $4,200.00 */
    public static function dinero(float|int|string|null $valor, int $decimales = 2): string
    {
        $valor = (float) $valor;

        return ($valor < 0 ? '-' : '') . self::simbolo() . self::numero(abs($valor), $decimales);
    }

    /** Lo que el JavaScript necesita para escribir montos igual que el servidor. */
    public static function paraJs(): array
    {
        $datos = self::datos();

        return [
            'pais' => self::codigo(),
            'moneda' => $datos['moneda'],
            'simbolo' => $datos['simbolo'],
            'decimal' => $datos['formato'][0],
            'miles' => $datos['formato'][1],
            'impuesto' => $datos['impuesto'],
            'tipoCambio' => self::aceptaDolares() ? TipoCambio::actual() : null,
        ];
    }

    /**
     * Deja el restaurante listo para su país: moneda, tasas de impuesto y servicio, y sus formas de
     * pago más comunes. Fuera de Costa Rica quita SINPE Móvil (si nunca se usó).
     */
    public static function configurar(string $codigo, bool $conTasas = true): void
    {
        $datos = self::lista()[$codigo] ?? throw new \InvalidArgumentException("País no disponible: {$codigo}");
        $actual = Empresa::datos();

        $valores = [
            'pais' => $codigo,
            'moneda' => $datos['moneda'],
            'tasa_iva' => $conTasas ? $datos['tasa_iva'] : $actual->tasa_iva,
            'tasa_servicio' => $conTasas ? $datos['tasa_servicio'] : $actual->tasa_servicio,
        ];

        // Sin procedimientos (pruebas automáticas sobre SQLite) se escribe directo
        Sp::disponibles()
            ? Sp::ejecutar('sp_empresa_pais', $valores)
            : DB::connection()->table('EMPRESA')->where('id_empresa', 1)->update($valores);

        self::sincronizarMetodosPago($codigo);
        Empresa::olvidar();
    }

    private static function sincronizarMetodosPago(string $codigo): void
    {
        $existentes = DB::connection()->table('METODO_PAGO')->pluck('id_metodo_pago', 'nombre_metodo');
        $normalizados = $existentes->keys()->map(fn ($n) => mb_strtolower(trim($n)))->all();

        foreach (self::lista()[$codigo]['metodos_pago'] as $nombre) {
            if (! in_array(mb_strtolower($nombre), $normalizados, true)) {
                Sp::disponibles()
                    ? Sp::insertar('sp_metodo_pago_insertar', ['nombre_metodo' => $nombre], 'id_metodo_pago')
                    : DB::connection()->table('METODO_PAGO')->insert(['nombre_metodo' => $nombre]);
            }
        }

        if ($codigo === 'CR') {
            return;
        }

        foreach ($existentes as $nombre => $id) {
            if (self::esSinpe($nombre)) {
                try {
                    Sp::disponibles()
                        ? Sp::ejecutar('sp_metodo_pago_eliminar', ['id_metodo_pago' => $id])
                        : DB::connection()->table('METODO_PAGO')->where('id_metodo_pago', $id)->delete();
                } catch (\Throwable) {
                    // Ya tiene pagos registrados: se conserva por el historial
                }
            }
        }
    }

    public static function esSinpe(string $nombre): bool
    {
        return str_contains(mb_strtolower($nombre), 'sinpe');
    }
}
