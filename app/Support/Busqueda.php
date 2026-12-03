<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;

/**
 * Búsqueda de los listados del panel (parámetro «q»).
 *
 * Cada palabra escrita debe aparecer en alguna de las columnas indicadas, así «ana solano»
 * encuentra a Ana (nombre) Solano (apellido). Se busca en el servidor, sobre todos los
 * registros, no solo en la página que se ve. Las columnas con punto («empleado.nombre»)
 * buscan en la relación de Eloquent.
 */
final class Busqueda
{
    public const PARAMETRO = 'q';

    private const MAX_PALABRAS = 6;

    /** Lo que la persona escribió, limpio; null si no buscó nada. */
    public static function termino(Request $request): ?string
    {
        $texto = $request->query(self::PARAMETRO);
        if (! is_string($texto)) {
            return null;
        }

        $texto = trim(preg_replace('/\s+/u', ' ', mb_substr($texto, 0, 100)));

        return $texto === '' ? null : $texto;
    }

    /**
     * @param  EloquentBuilder|QueryBuilder  $consulta
     * @param  list<string>  $columnas
     */
    public static function aplicar($consulta, ?string $termino, array $columnas)
    {
        if ($termino === null || $columnas === []) {
            return $consulta;
        }

        $palabras = array_slice(array_unique(explode(' ', $termino)), 0, self::MAX_PALABRAS);

        foreach ($palabras as $palabra) {
            $patron = '%' . addcslashes($palabra, '%_\\') . '%';

            $consulta->where(function ($grupo) use ($columnas, $patron) {
                foreach ($columnas as $columna) {
                    if ($grupo instanceof EloquentBuilder && str_contains($columna, '.') && ! str_contains($columna, ' ')) {
                        [$relacion, $campo] = explode('.', $columna, 2);
                        if (method_exists($grupo->getModel(), $relacion)) {
                            $grupo->orWhereHas($relacion, fn ($r) => $r->where($campo, 'like', $patron));
                            continue;
                        }
                    }

                    $grupo->orWhere($columna, 'like', $patron);
                }
            });
        }

        return $consulta;
    }

    /** Atajo: lee «q» de la petición y la aplica. */
    public static function en(Request $request, $consulta, array $columnas)
    {
        return self::aplicar($consulta, self::termino($request), $columnas);
    }
}
