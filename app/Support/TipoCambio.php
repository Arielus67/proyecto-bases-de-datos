<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Tipo de cambio del dólar en la moneda del restaurante, para recibir dólares en caja.
 *
 * Una vez al día (tipo-cambio:actualizar) se bajan los tipos de cambio de la región de un servicio
 * público y se guardan en storage/app/tipos-cambio.json, compartido por todas las empresas. El
 * administrador puede fijar uno propio (EMPRESA.tipo_cambio), que manda sobre el automático.
 */
final class TipoCambio
{
    /** Servicio público, sin llave: tipos de cambio contra el dólar, actualizados a diario. */
    public const FUENTE = 'https://open.er-api.com/v6/latest/USD';

    /** Un tipo automático de más de una semana ya no se usa (el servicio dejó de responder). */
    private const DIAS_VIGENCIA = 7;

    private static ?array $memoria = null;

    public static function archivo(): string
    {
        return storage_path('app/tipos-cambio.json');
    }

    /** Tipo de cambio que rige: el fijado por el administrador o el automático. Null si no hay. */
    public static function actual(): ?float
    {
        if (Pais::moneda() === 'USD') {
            return 1.0;
        }

        return self::manual() ?? self::automatico(Pais::moneda());
    }

    public static function manual(): ?float
    {
        $valor = (float) (Empresa::datos()->tipo_cambio ?? 0);

        return $valor > 0 ? $valor : null;
    }

    public static function automatico(string $moneda): ?float
    {
        $datos = self::leer();
        $valor = (float) ($datos['tasas'][$moneda] ?? 0);

        if ($valor <= 0 || ! isset($datos['fecha']) || now()->diffInDays($datos['fecha'], true) > self::DIAS_VIGENCIA) {
            return null;
        }

        return round($valor, 2);
    }

    /** Fecha (Y-m-d H:i) del último tipo automático, para mostrarla. */
    public static function fechaAutomatico(): ?string
    {
        return self::leer()['fecha'] ?? null;
    }

    /**
     * Baja los tipos de cambio de las monedas de la región y los guarda.
     *
     * @return array<string, float> moneda => colones, córdobas, lempiras o quetzales por dólar
     */
    public static function actualizar(): array
    {
        $monedas = collect(Pais::lista())->pluck('moneda')->reject(fn ($m) => $m === 'USD')->unique()->values();

        $respuesta = Http::timeout(15)->retry(2, 500, throw: false)->acceptJson()->get(self::FUENTE);
        $tasas = $respuesta->json('rates');

        if (! $respuesta->successful() || $respuesta->json('result') !== 'success' || ! is_array($tasas)) {
            throw new \RuntimeException('El servicio de tipos de cambio no respondió (HTTP ' . $respuesta->status() . ').');
        }

        $resultado = [];
        foreach ($monedas as $moneda) {
            $valor = (float) ($tasas[$moneda] ?? 0);
            if ($valor > 0) {
                $resultado[$moneda] = round($valor, 4);
            }
        }

        if ($resultado === []) {
            throw new \RuntimeException('El servicio de tipos de cambio no trajo las monedas de la región.');
        }

        File::ensureDirectoryExists(dirname(self::archivo()));
        File::put(self::archivo(), json_encode(['fecha' => now()->format('Y-m-d H:i'), 'fuente' => self::FUENTE, 'tasas' => $resultado], JSON_PRETTY_PRINT));
        self::$memoria = null;

        return $resultado;
    }

    /**
     * Pagos recibidos en dólares: el cajero escribe los dólares y el monto en moneda local se calcula
     * aquí con el tipo de cambio vigente (no con el que mande el navegador). La referencia guarda el
     * detalle, p. ej. «US$20.00 × 505.00».
     *
     * @param  array<int, array{id_metodo_pago:int, monto:float, referencia:?string, dolares?:float|null}>  $pagos
     */
    public static function convertirPagos(array $pagos): array
    {
        $tipo = Pais::aceptaDolares() ? self::actual() : null;

        return array_map(function (array $pago) use ($tipo) {
            $dolares = (float) ($pago['dolares'] ?? 0);
            unset($pago['dolares']);

            if ($dolares > 0 && $tipo) {
                $pago['monto'] = round($dolares * $tipo, 2);
                $detalle = 'US$' . number_format($dolares, 2, '.', ',') . ' × ' . Pais::numero($tipo);
                $pago['referencia'] = mb_substr(trim($detalle . ' ' . ($pago['referencia'] ?? '')), 0, 100);
            }

            return $pago;
        }, $pagos);
    }

    public static function reiniciar(): void
    {
        self::$memoria = null;
    }

    private static function leer(): array
    {
        if (self::$memoria === null) {
            $contenido = is_file(self::archivo()) ? json_decode((string) file_get_contents(self::archivo()), true) : null;
            self::$memoria = is_array($contenido) ? $contenido : [];
        }

        return self::$memoria;
    }
}
