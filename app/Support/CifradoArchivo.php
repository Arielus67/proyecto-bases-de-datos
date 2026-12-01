<?php

namespace App\Support;

/**
 * Cifra y descifra archivos con AES-256-GCM y una frase (clave derivada con PBKDF2-SHA256,
 * 200 000 iteraciones). Formato: «RCL1» + sal (16) + IV (12) + etiqueta (16) + datos.
 * Se usa para las copias externas de los respaldos y de la llave de cifrado.
 */
final class CifradoArchivo
{
    private const MARCA = 'RCL1';
    private const ITERACIONES = 200000;

    public static function cifrar(string $origen, string $destino, string $frase): void
    {
        $datos = file_get_contents($origen);

        if ($datos === false) {
            throw new \RuntimeException('No se pudo leer ' . $origen);
        }

        $sal = random_bytes(16);
        $iv = random_bytes(12);
        $etiqueta = '';
        $cifrado = openssl_encrypt($datos, 'aes-256-gcm', self::clave($frase, $sal), OPENSSL_RAW_DATA, $iv, $etiqueta);

        if ($cifrado === false || file_put_contents($destino, self::MARCA . $sal . $iv . $etiqueta . $cifrado) === false) {
            throw new \RuntimeException('No se pudo cifrar en ' . $destino);
        }
    }

    public static function descifrar(string $origen, string $destino, string $frase): void
    {
        $contenido = (string) file_get_contents($origen);

        if (! str_starts_with($contenido, self::MARCA) || strlen($contenido) < 48) {
            throw new \RuntimeException('El archivo no es una copia cifrada por el sistema.');
        }

        $sal = substr($contenido, 4, 16);
        $iv = substr($contenido, 20, 12);
        $etiqueta = substr($contenido, 32, 16);
        $datos = openssl_decrypt(substr($contenido, 48), 'aes-256-gcm', self::clave($frase, $sal), OPENSSL_RAW_DATA, $iv, $etiqueta);

        if ($datos === false) {
            throw new \RuntimeException('La frase no es correcta o el archivo está dañado.');
        }

        file_put_contents($destino, $datos);
    }

    private static function clave(string $frase, string $sal): string
    {
        if (strlen($frase) < 12) {
            throw new \RuntimeException('La frase de cifrado (DB_BACKUP_FRASE) debe tener al menos 12 caracteres.');
        }

        return hash_pbkdf2('sha256', $frase, $sal, self::ITERACIONES, 32, true);
    }
}
