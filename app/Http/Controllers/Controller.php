<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

abstract class Controller
{
    /**
     * Ejecuta una escritura (normalmente un procedimiento almacenado) y, si MySQL
     * la rechaza, vuelve al formulario mostrando el mensaje del SIGNAL tal cual.
     */
    protected function intentar(\Closure $operacion, string $mensajeExito, string $ruta, array $parametrosRuta = [])
    {
        try {
            $operacion();
        } catch (\Throwable $e) {
            Log::warning('Operación rechazada por la base de datos', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', $this->mensajeSql($e));
        }

        return redirect()->route($ruta, $parametrosRuta)->with('success', $mensajeExito);
    }

    /** Extrae solo el mensaje de MySQL (sin la consulta ni los datos de conexión). */
    protected function mensajeSql(\Throwable $e): string
    {
        // Errores de negocio: SIGNAL ... MYSQL_ERRNO = 50xxx, MESSAGE_TEXT = '...'
        if ($e instanceof QueryException && (int) ($e->errorInfo[1] ?? 0) >= 50000 && is_string($e->errorInfo[2] ?? null)) {
            return trim($e->errorInfo[2]);
        }

        if (preg_match('/SQLSTATE\[\w+\]: [^:]+: \d+ (.*?)\s*\(Connection:/s', $e->getMessage(), $m)) {
            return trim($m[1]);
        }

        return $e->getMessage();
    }

    protected function esDuplicado(\Throwable $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || ($e instanceof QueryException && preg_match('/Duplicate entry|UNIQUE constraint failed/i', $e->getMessage()) === 1);
    }
}
