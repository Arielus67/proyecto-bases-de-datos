<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Precios de los planes editados desde la consola de la plataforma (tabla PRECIO_PLAN, base central).
 *
 * config/planes.php trae los precios de lista; una fila en PRECIO_PLAN los reemplaza para ese plan
 * en todo el sistema (página comercial, contratar, renovaciones y consola), porque se sobreponen a
 * config('planes.lista') al arrancar. Sin fila, rige config/planes.php.
 *
 * Para no consultar la base central en cada visita, los precios se guardan también en un archivo
 * (storage/app/planes-precios.json) que se reescribe al cambiarlos desde la consola.
 * No se usa la caché de Laravel porque es distinta para cada restaurante.
 *
 * Lo ya cobrado no cambia: cada contratación guarda su propio monto.
 */
final class PreciosPlanes
{
    public const CAMPOS = ['mensual' => 'Mensual', 'anual' => 'Anual', 'usuario_extra' => 'Usuario extra'];

    /** Precios de config/planes.php antes de sobreponer los de la consola, por plan. */
    private static ?array $originales = null;

    /** Al arrancar: solo en la plataforma multiempresa, que es donde vive la base central. */
    public static function aplicar(): void
    {
        if (Inquilino::habilitado()) {
            self::cargar();
        }
    }

    /** Sobrepone los precios guardados (del archivo o, si no existe, de la base central). */
    public static function cargar(): void
    {
        self::sobreponer(self::leerArchivo() ?? self::refrescar());
    }

    /** Precios de lista de config/planes.php: [plan => [mensual, anual, usuario_extra]]. */
    public static function originales(): array
    {
        return self::$originales ??= self::preciosDe((array) config('planes.lista', []));
    }

    /** Guarda los precios de un plan, los aplica de inmediato y devuelve los anteriores. */
    public static function guardar(string $plan, array $precios, ?int $idOperador = null): array
    {
        $antes = self::actuales()[$plan] ?? [];
        $fila = [];
        foreach (array_keys(self::CAMPOS) as $campo) {
            $fila[$campo] = (int) $precios[$campo];
        }

        self::tabla()->updateOrInsert(['plan' => $plan], $fila + ['id_operador' => $idOperador, 'fecha_actualizacion' => now()]);
        self::sobreponer(self::refrescar());

        return $antes;
    }

    /** Vuelve a los precios de config/planes.php para un plan. */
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

    /** ¿El plan tiene precios distintos de los de config/planes.php? */
    public static function editado(string $plan): bool
    {
        return (self::actuales()[$plan] ?? null) != (self::originales()[$plan] ?? null);
    }

    /** Lee PRECIO_PLAN y reescribe el archivo. Si la base no responde, no escribe nada. */
    public static function refrescar(): array
    {
        try {
            $precios = self::tabla()->get()
                ->mapWithKeys(fn ($f) => [(string) $f->plan => [
                    'mensual' => (int) round((float) $f->mensual),
                    'anual' => (int) round((float) $f->anual),
                    'usuario_extra' => (int) round((float) $f->usuario_extra),
                ]])->all();
        } catch (\Throwable $e) {
            // Base central sin la tabla todavía (falta «php artisan empresas:preparar») o sin conexión
            Log::warning('No se pudieron leer los precios de los planes; rigen los de config/planes.php.', ['error' => $e->getMessage()]);

            return [];
        }

        self::escribirArchivo($precios);

        return $precios;
    }

    private static function sobreponer(array $precios): void
    {
        $lista = (array) config('planes.lista', []);
        self::originales();

        foreach (self::$originales as $plan => $original) {
            if (isset($lista[$plan])) {
                $lista[$plan] = array_replace($lista[$plan], array_intersect_key($precios[$plan] ?? [], self::CAMPOS) + $original);
            }
        }

        config(['planes.lista' => $lista]);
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
    private static function escribirArchivo(array $precios): void
    {
        $archivo = self::archivo();
        $temporal = $archivo . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($temporal, json_encode($precios, JSON_PRETTY_PRINT)) === false || ! @rename($temporal, $archivo)) {
            @unlink($temporal);
            Log::warning('No se pudo escribir el archivo de precios de los planes.', ['archivo' => $archivo]);
        }
    }

    /** Solo para las pruebas: olvida los precios originales guardados en memoria. */
    public static function reiniciar(): void
    {
        self::$originales = null;
    }
}
