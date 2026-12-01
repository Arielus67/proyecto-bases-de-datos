<?php

namespace App\Support;

/**
 * Países y división territorial (provincia → cantón → distrito) desde archivos locales en
 * resources/data/ubicaciones. No depende de servicios externos: funciona sin internet.
 *
 * Para agregar la división de otro país basta con un archivo {CODIGO}.json con la misma
 * estructura que CR.json (niveles y provincias → cantones → distritos).
 */
class Ubicaciones
{
    private static array $cache = [];

    /** @return array<string, string> código ISO => nombre en español, en orden alfabético */
    public static function paises(): array
    {
        return self::leer('paises')['paises'] ?? ['CR' => 'Costa Rica'];
    }

    public static function existePais(?string $pais): bool
    {
        return $pais !== null && array_key_exists($pais, self::paises());
    }

    public static function nombrePais(?string $pais): ?string
    {
        return self::paises()[$pais] ?? null;
    }

    /** ¿Hay división territorial cargada para el país (listas desplegables)? */
    public static function tieneDivision(?string $pais): bool
    {
        return $pais !== null && preg_match('/^[A-Z]{2}$/', $pais) && self::division($pais) !== null;
    }

    /** Nombre de cada nivel (Provincia, Cantón, Distrito) o genéricos si no hay división cargada. */
    public static function niveles(?string $pais): array
    {
        return self::division((string) $pais)['niveles'] ?? ['Estado / provincia', 'Ciudad / municipio', 'Distrito / barrio'];
    }

    /** @return list<array{codigo: string, nombre: string}> */
    public static function provincias(string $pais): array
    {
        return array_map(fn ($p) => ['codigo' => $p['codigo'], 'nombre' => $p['nombre']], self::division($pais)['provincias'] ?? []);
    }

    /** @return list<array{codigo: string, nombre: string}> */
    public static function cantones(string $pais, string $provincia): array
    {
        $p = self::buscar(self::division($pais)['provincias'] ?? [], $provincia);

        return array_map(fn ($c) => ['codigo' => $c['codigo'], 'nombre' => $c['nombre']], $p['cantones'] ?? []);
    }

    /** @return list<array{codigo: string, nombre: string}> */
    public static function distritos(string $pais, string $provincia, string $canton): array
    {
        $p = self::buscar(self::division($pais)['provincias'] ?? [], $provincia);
        $c = self::buscar($p['cantones'] ?? [], $canton);

        return $c['distritos'] ?? [];
    }

    /**
     * Comprueba que provincia, cantón y distrito (por nombre o código) existan y sean
     * coherentes entre sí. Devuelve el primer campo con error o null si todo es válido.
     */
    public static function validar(string $pais, ?string $provincia, ?string $canton, ?string $distrito): ?string
    {
        if (! self::tieneDivision($pais)) {
            return null;
        }

        if (blank($provincia)) {
            return blank($canton) && blank($distrito) ? null : 'provincia';
        }

        if (! self::buscar(self::provincias($pais), $provincia)) {
            return 'provincia';
        }

        if (blank($canton)) {
            return blank($distrito) ? null : 'canton';
        }

        if (! self::buscar(self::cantones($pais, $provincia), $canton)) {
            return 'canton';
        }

        if (! blank($distrito) && ! self::buscar(self::distritos($pais, $provincia, $canton), $distrito)) {
            return 'distrito';
        }

        return null;
    }

    /** Busca por código o por nombre (sin distinguir mayúsculas). */
    private static function buscar(array $lista, string $clave): ?array
    {
        foreach ($lista as $item) {
            if ($item['codigo'] === $clave || mb_strtolower($item['nombre']) === mb_strtolower(trim($clave))) {
                return $item;
            }
        }

        return null;
    }

    private static function division(string $pais): ?array
    {
        return preg_match('/^[A-Z]{2}$/', $pais) ? self::leer($pais) : null;
    }

    private static function leer(string $archivo): ?array
    {
        if (! array_key_exists($archivo, self::$cache)) {
            $ruta = resource_path('data/ubicaciones/' . $archivo . '.json');
            self::$cache[$archivo] = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;
        }

        return self::$cache[$archivo];
    }
}
