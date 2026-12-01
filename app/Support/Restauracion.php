<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/** Marca de «restauración en curso» compartida entre procesos (caché en archivos). */
final class Restauracion
{
    private const CLAVE = 'restauracion-en-curso';

    public static function iniciar(int $idEmpleado): void
    {
        Cache::store('file')->put(self::CLAVE, $idEmpleado, now()->addMinutes(20));
    }

    public static function terminar(): void
    {
        Cache::store('file')->forget(self::CLAVE);
    }

    /** Id del empleado que restaura, o null si no hay restauración en curso. */
    public static function enCurso(): ?int
    {
        $valor = Cache::store('file')->get(self::CLAVE);

        return $valor === null ? null : (int) $valor;
    }
}
