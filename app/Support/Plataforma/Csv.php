<?php

namespace App\Support\Plataforma;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga CSV (UTF-8 con BOM y punto y coma, para que Excel en español lo abra bien). */
final class Csv
{
    public static function descargar(string $nombre, array $encabezados, iterable $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($encabezados, $filas) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $encabezados, ';', '"', '');

            foreach ($filas as $fila) {
                // Evita que Excel interprete celdas que empiezan con = + - @ como fórmulas
                fputcsv($salida, array_map(fn ($valor) => is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) ? "'" . $valor : $valor, $fila), ';', '"', '');
            }

            fclose($salida);
        }, $nombre . '_' . now()->format('Ymd_His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
