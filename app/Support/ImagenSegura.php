<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Guarda una imagen subida volviéndola a codificar con GD: el archivo final solo contiene
 * píxeles (se descartan los metadatos EXIF, como la ubicación GPS, y cualquier contenido
 * extra escondido en el archivo original). Si GD no está disponible, se copia tal cual.
 */
final class ImagenSegura
{
    /** @return string ruta relativa a public/ */
    public static function guardar(UploadedFile $archivo, string $carpeta, int $anchoMaximo = 1600): string
    {
        $carpeta = trim($carpeta, '/');
        $destino = public_path($carpeta);

        if (! is_dir($destino)) {
            mkdir($destino, 0755, true);
        }

        $extension = strtolower($archivo->extension() ?: 'jpg');
        $imagen = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents($archivo->getRealPath())) : false;

        if ($imagen === false) {
            $nombre = Str::random(24) . '.' . $extension;
            $archivo->move($destino, $nombre);

            return $carpeta . '/' . $nombre;
        }

        $imagen = self::orientar($imagen, $archivo);
        $imagen = self::reducir($imagen, $anchoMaximo);

        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);

        $png = $extension === 'png';
        $nombre = Str::random(24) . ($png ? '.png' : '.webp');
        $ruta = $destino . DIRECTORY_SEPARATOR . $nombre;

        $png ? imagepng($imagen, $ruta, 6) : imagewebp($imagen, $ruta, 85);
        imagedestroy($imagen);

        return $carpeta . '/' . $nombre;
    }

    private static function reducir(\GdImage $imagen, int $anchoMaximo): \GdImage
    {
        $ancho = imagesx($imagen);

        if ($ancho <= $anchoMaximo) {
            return $imagen;
        }

        $reducida = imagescale($imagen, $anchoMaximo);
        imagedestroy($imagen);

        return $reducida;
    }

    /** Las fotos de celular guardan la rotación en EXIF; al quitarlo hay que aplicarla. */
    private static function orientar(\GdImage $imagen, UploadedFile $archivo): \GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array(strtolower($archivo->extension()), ['jpg', 'jpeg'], true)) {
            return $imagen;
        }

        $orientacion = (int) (@exif_read_data($archivo->getRealPath())['Orientation'] ?? 1);
        $grados = [3 => 180, 6 => -90, 8 => 90][$orientacion] ?? 0;

        return $grados ? imagerotate($imagen, $grados, 0) : $imagen;
    }
}
