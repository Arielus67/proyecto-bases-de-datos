<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Planes editados desde la consola de la plataforma (tabla PRECIO_PLAN, base central).
 *
 * config/planes.php trae los planes de lista. Una fila en PRECIO_PLAN los reemplaza en todo el
 * sistema (página comercial, contratar, renovaciones, límites y consola), porque se sobrepone a
 * config('planes.lista') al arrancar:
 *  - con la columna «datos» (JSON), reemplaza el plan completo: precios en colones y en dólares,
 *    nombre, descripción y beneficios (también en inglés), usuarios incluidos, si es el destacado
 *    y si se muestra. Así también se crean planes nuevos, que toman las funciones de un plan de
 *    lista («funciones»).
 *  - sin «datos» (filas anteriores), solo los precios en colones.
 * Sin fila, rige config/planes.php.
 *
 * Promoción: un porcentaje de descuento sobre el precio mensual y el anual (en colones y en
 * dólares) hasta una fecha. Mientras dura, ese es el precio que se muestra y se cobra, y el de
 * lista queda en «precio_lista» para mostrarlo tachado; al día siguiente de «hasta» vuelve solo.
 *
 * Para no consultar la base central en cada visita, todo se guarda también en un archivo
 * (storage/app/planes-precios.json) que se reescribe al cambiarlo desde la consola.
 * No se usa la caché de Laravel porque es distinta para cada restaurante.
 *
 * Lo ya cobrado no cambia: cada contratación guarda su propio monto.
 */
final class PreciosPlanes
{
    public const CAMPOS = ['mensual' => 'Mensual', 'anual' => 'Anual', 'usuario_extra' => 'Usuario extra'];

    /** Claves que se guardan del plan completo. */
    public const DATOS = ['nombre', 'descripcion', 'mensual', 'anual', 'usuario_extra', 'usd', 'usuarios', 'destacado', 'visible',
        'incluye_anterior', 'incluye', 'en', 'funciones', 'orden', 'promocion'];

    /** Planes de config/planes.php antes de sobreponer los de la consola. */
    private static ?array $originales = null;

    /** Restricciones de config/planes.php, para darle a un plan nuevo las de su plan base. */
    private static ?array $restriccionesOriginales = null;

    /** Al arrancar: solo en la plataforma multiempresa, que es donde vive la base central. */
    public static function aplicar(): void
    {
        if (Inquilino::habilitado()) {
            self::cargar();
        }
    }

    /** Sobrepone los planes guardados (del archivo o, si no existe, de la base central). */
    public static function cargar(): void
    {
        self::sobreponer(self::leerArchivo() ?? self::refrescar());
    }

    /** Precios de lista de config/planes.php: [plan => [mensual, anual, usuario_extra]]. */
    public static function originales(): array
    {
        return self::preciosDe(self::planesOriginales());
    }

    /** Planes completos de config/planes.php. */
    public static function planesOriginales(): array
    {
        return self::$originales ??= (array) config('planes.lista', []);
    }

    /** ¿El plan es de config/planes.php (no creado en la consola)? */
    public static function deLista(string $plan): bool
    {
        return array_key_exists($plan, self::planesOriginales());
    }

    /** Guarda los precios en colones de un plan (como antes), los aplica y devuelve los anteriores. */
    public static function guardar(string $plan, array $precios, ?int $idOperador = null): array
    {
        $actual = self::deLaConsola($plan);

        return array_intersect_key(self::guardarPlan($plan, array_replace($actual, array_map('intval', array_intersect_key($precios, self::CAMPOS))), $idOperador), self::CAMPOS);
    }

    /**
     * Guarda el plan completo (crea uno nuevo si la clave no existe), lo aplica de inmediato y
     * devuelve cómo estaba antes (vacío si es nuevo).
     */
    public static function guardarPlan(string $plan, array $datos, ?int $idOperador = null): array
    {
        $antes = self::deLaConsola($plan);
        $datos = array_intersect_key($datos, array_flip(self::DATOS));

        self::tabla()->updateOrInsert(['plan' => $plan], [
            'mensual' => (int) $datos['mensual'],
            'anual' => (int) $datos['anual'],
            'usuario_extra' => (int) $datos['usuario_extra'],
            'datos' => json_encode($datos, JSON_UNESCAPED_UNICODE),
            'id_operador' => $idOperador,
            'fecha_actualizacion' => now(),
        ]);
        self::sobreponer(self::refrescar());

        return $antes;
    }

    /** Vuelve a config/planes.php (un plan de lista) o elimina un plan creado en la consola. */
    public static function restablecer(string $plan): void
    {
        self::tabla()->where('plan', $plan)->delete();
        self::sobreponer(self::refrescar());
    }

    /** Precios que rigen ahora: [plan => [mensual, anual, usuario_extra]]. */
    public static function actuales(): array
    {
        return self::preciosDe((array) config('planes.lista', []));
    }

    /** ¿El plan es distinto del de config/planes.php (o fue creado en la consola)? */
    public static function editado(string $plan): bool
    {
        $original = self::planesOriginales()[$plan] ?? null;

        return $original === null || self::deLaConsola($plan) != array_intersect_key($original, array_flip(self::DATOS));
    }

    /** El plan como se guarda y se edita: con los precios de lista, sin la promoción aplicada. */
    public static function deLaConsola(string $plan): array
    {
        $datos = (array) config("planes.lista.{$plan}", []);

        if (isset($datos['precio_lista'])) {
            $datos['mensual'] = $datos['precio_lista']['CRC']['mensual'];
            $datos['anual'] = $datos['precio_lista']['CRC']['anual'];
            if ($datos['precio_lista']['USD']['mensual'] !== null) {
                $datos['usd']['mensual'] = $datos['precio_lista']['USD']['mensual'];
                $datos['usd']['anual'] = $datos['precio_lista']['USD']['anual'];
            }
        }

        return array_intersect_key($datos, array_flip(self::DATOS));
    }

    /**
     * Columna de la tabla comparativa de config/planes.php que le toca a un plan: la suya si es de
     * lista, o la del plan de lista en que se basa un plan nuevo.
     */
    public static function columnaComparacion(string $plan): int
    {
        $base = (string) (config("planes.lista.{$plan}.funciones") ?: $plan);
        $posicion = array_search($base, array_keys(self::planesOriginales()), true);

        return $posicion === false ? count(self::planesOriginales()) : $posicion + 1;
    }

    /** Lee PRECIO_PLAN y reescribe el archivo. Si la base no responde, no escribe nada. */
    public static function refrescar(): array
    {
        try {
            $planes = self::tabla()->get()->mapWithKeys(function ($f) {
                $datos = isset($f->datos) && $f->datos ? json_decode((string) $f->datos, true) : null;

                return [(string) $f->plan => is_array($datos) ? $datos : [
                    'mensual' => (int) round((float) $f->mensual),
                    'anual' => (int) round((float) $f->anual),
                    'usuario_extra' => (int) round((float) $f->usuario_extra),
                ]];
            })->all();
        } catch (\Throwable $e) {
            // Base central sin la tabla todavía (falta «php artisan empresas:preparar») o sin conexión
            Log::warning('No se pudieron leer los planes editados; rigen los de config/planes.php.', ['error' => $e->getMessage()]);

            return [];
        }

        self::escribirArchivo($planes);

        return $planes;
    }

    private static function sobreponer(array $editados): void
    {
        $originales = self::planesOriginales();
        self::$restriccionesOriginales ??= (array) config('planes.restricciones', []);
        $lista = $originales;
        $restricciones = self::$restriccionesOriginales;

        foreach ($editados as $plan => $datos) {
            if (! is_array($datos)) {
                continue;
            }

            $base = $originales[$plan] ?? $originales[$datos['funciones'] ?? ''] ?? (array) reset($originales);
            $lista[$plan] = array_replace($base, array_intersect_key($datos, array_flip(self::DATOS)));

            if (! isset($originales[$plan])) {
                // Plan creado en la consola: no hereda los beneficios ni el «destacado» de su base
                $lista[$plan] += ['incluye' => [], 'visible' => true];
                $restricciones[$plan] = $restricciones[$datos['funciones'] ?? ''] ?? [];
            }
        }

        foreach ($lista as $plan => $datos) {
            $lista[$plan] = self::conPromocion($datos);
        }

        // Orden de la consola («orden», desde 1); sin él, su lugar en la lista. A igual posición,
        // gana el que la eligió en la consola
        $posicion = array_flip(array_keys($lista));
        $clave = fn (string $p) => [(int) ($lista[$p]['orden'] ?? $posicion[$p] + 1), isset($lista[$p]['orden']) ? 0 : 1, $posicion[$p]];
        uksort($lista, fn ($a, $b) => $clave($a) <=> $clave($b));

        config(['planes.lista' => $lista, 'planes.restricciones' => $restricciones]);
    }

    /** ¿La promoción del plan rige hoy? */
    public static function promocionVigente(array $plan): bool
    {
        $promocion = $plan['promocion'] ?? null;

        return is_array($promocion) && (int) ($promocion['porcentaje'] ?? 0) > 0 && ! empty($promocion['hasta'])
            && now()->startOfDay()->lte(\Illuminate\Support\Carbon::parse($promocion['hasta'])->startOfDay());
    }

    /** Precio con el descuento: colones al ₡100 más cercano, dólares al dólar. */
    public static function conDescuento(float|int $precio, int $porcentaje, string $moneda = 'CRC'): int
    {
        $rebajado = $precio * (100 - $porcentaje) / 100;

        return (int) ($moneda === 'USD' ? max(1, round($rebajado)) : max(100, round($rebajado / 100) * 100));
    }

    /** Aplica la promoción vigente a los precios y guarda los de lista para mostrarlos tachados. */
    private static function conPromocion(array $plan): array
    {
        unset($plan['precio_lista'], $plan['promocion_vigente']);

        if (! self::promocionVigente($plan)) {
            return $plan;
        }

        $porcentaje = (int) $plan['promocion']['porcentaje'];
        $plan['precio_lista'] = [
            'CRC' => ['mensual' => $plan['mensual'], 'anual' => $plan['anual']],
            'USD' => ['mensual' => $plan['usd']['mensual'] ?? null, 'anual' => $plan['usd']['anual'] ?? null],
        ];
        $plan['mensual'] = self::conDescuento($plan['mensual'], $porcentaje);
        $plan['anual'] = self::conDescuento($plan['anual'], $porcentaje);

        if (! empty($plan['usd']['mensual'])) {
            $plan['usd']['mensual'] = self::conDescuento($plan['usd']['mensual'], $porcentaje, 'USD');
            $plan['usd']['anual'] = self::conDescuento($plan['usd']['anual'], $porcentaje, 'USD');
        }

        $plan['promocion_vigente'] = true;

        return $plan;
    }

    private static function preciosDe(array $lista): array
    {
        return array_map(fn (array $plan) => [
            'mensual' => $plan['mensual'] ?? 0,
            'anual' => $plan['anual'] ?? 0,
            'usuario_extra' => $plan['usuario_extra'] ?? 0,
        ], $lista);
    }

    private static function tabla()
    {
        return DB::connection(Inquilino::conexionCentral())->table('PRECIO_PLAN');
    }

    private static function archivo(): string
    {
        return (string) config('planes.archivo_precios', storage_path('app/planes-precios.json'));
    }

    private static function leerArchivo(): ?array
    {
        $archivo = self::archivo();

        if (! is_file($archivo)) {
            return null;
        }

        $datos = json_decode((string) @file_get_contents($archivo), true);

        return is_array($datos) ? $datos : null;
    }

    /** Escribe a un temporal y lo renombra, para que nadie lea el archivo a medias. */
    private static function escribirArchivo(array $planes): void
    {
        $archivo = self::archivo();
        $temporal = $archivo . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($temporal, json_encode($planes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false || ! @rename($temporal, $archivo)) {
            @unlink($temporal);
            Log::warning('No se pudo escribir el archivo de los planes.', ['archivo' => $archivo]);
        }
    }

    /** Solo para las pruebas: olvida los planes originales guardados en memoria. */
    public static function reiniciar(): void
    {
        self::$originales = null;
        self::$restriccionesOriginales = null;
    }
}
