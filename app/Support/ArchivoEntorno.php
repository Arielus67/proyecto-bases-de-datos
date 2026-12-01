<?php

namespace App\Support;

/**
 * Cambia valores del archivo .env sin tocar el resto (comentarios y orden se conservan).
 */
final class ArchivoEntorno
{
    /** @param array<string, string> $valores */
    public static function establecer(array $valores, ?string $ruta = null): void
    {
        $ruta ??= base_path('.env');
        $contenido = is_file($ruta) ? (string) file_get_contents($ruta) : '';

        foreach ($valores as $clave => $valor) {
            if (! preg_match('/^[A-Z0-9_]+$/', $clave)) {
                throw new \InvalidArgumentException('Clave de entorno no válida: ' . $clave);
            }

            $linea = $clave . '=' . self::formatear($valor);
            $patron = '/^' . preg_quote($clave, '/') . '=.*$/m';

            $contenido = preg_match($patron, $contenido)
                ? preg_replace_callback($patron, fn () => $linea, $contenido, 1)
                : rtrim($contenido) . PHP_EOL . $linea . PHP_EOL;
        }

        file_put_contents($ruta, $contenido);
    }

    private static function formatear(string $valor): string
    {
        if ($valor === '' || preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $valor)) {
            return $valor;
        }

        return '"' . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $valor) . '"';
    }
}
