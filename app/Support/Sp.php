<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * Llamadas a los procedimientos almacenados de MySQL, con parámetros por nombre.
 *
 *   Sp::ejecutar('sp_categoria_actualizar', ['id_categoria' => 3, 'nombre_categoria' => 'Bebidas']);
 *   $id    = Sp::insertar('sp_categoria_insertar', ['nombre_categoria' => 'Bebidas'], 'id_categoria');
 *   $filas = Sp::consultar('sp_categoria_consultar', ['id_categoria' => 3]);
 *
 * MySQL solo admite parámetros posicionales en CALL: el orden se lee una vez de
 * information_schema.PARAMETERS. Los parámetros del procedimiento llevan el prefijo p_
 * (p_id_categoria); aquí se escriben sin él. Los que no se envían llegan como NULL, que
 * cada procedimiento interpreta como su valor por defecto.
 *
 * Los errores de negocio (SIGNAL ... MYSQL_ERRNO = 50xxx) llegan como QueryException con
 * el mensaje escrito en SQL; el controlador lo muestra tal cual al usuario.
 *
 * Importante: cada procedimiento abre y confirma su propia transacción. No los llame
 * dentro de DB::transaction(): START TRANSACTION confirmaría la transacción exterior.
 */
final class Sp
{
    /** @var array<string, list<array{nombre: string, modo: string}>> */
    private static array $firmas = [];

    /** Procedimiento sin resultado: actualizar, eliminar. */
    public static function ejecutar(string $procedimiento, array $parametros = []): void
    {
        self::correr($procedimiento, $parametros);
    }

    /** Procedimiento que devuelve filas: consultar. */
    public static function consultar(string $procedimiento, array $parametros = []): array
    {
        return self::correr($procedimiento, $parametros);
    }

    /** Procedimiento con un parámetro OUT; devuelve el valor que dejó en él. */
    public static function salida(string $procedimiento, array $parametros, string $parametroSalida): mixed
    {
        $bd = self::conexion();
        $bd->statement('SET @salida = NULL');

        self::correr($procedimiento, $parametros, $parametroSalida);

        return $bd->selectOne('SELECT @salida AS salida')->salida ?? null;
    }

    /** Atajo para los insertar: devuelve el id generado. */
    public static function insertar(string $procedimiento, array $parametros, string $parametroId): int
    {
        return (int) self::salida($procedimiento, $parametros, $parametroId);
    }

    /** ¿La conexión es MySQL? (las pruebas automáticas corren sobre SQLite, que no tiene procedimientos). */
    public static function disponibles(): bool
    {
        return self::conexion()->getDriverName() === 'mysql';
    }

    private static function conexion(): Connection
    {
        return DB::connection();
    }

    /**
     * Ejecuta CALL proc(?, ?, @salida) y devuelve las filas del primer resultado.
     * Recorre todos los resultados que deja el CALL para liberar la conexión.
     */
    private static function correr(string $procedimiento, array $parametros, ?string $parametroSalida = null): array
    {
        $bd = self::conexion();
        [$sql, $valores] = self::sentencia($bd, $procedimiento, $parametros, $parametroSalida);
        $filas = null;

        $inicio = microtime(true);

        try {
            $sentencia = $bd->getPdo()->prepare($sql);
            $sentencia->execute($valores);

            do {
                if ($filas === null && $sentencia->columnCount() > 0) {
                    $filas = $sentencia->fetchAll(PDO::FETCH_OBJ);
                }
            } while ($sentencia->nextRowset());

            $sentencia->closeCursor();
        } catch (PDOException $e) {
            throw new QueryException($bd->getName(), $sql, $valores, $e);
        }

        $bd->logQuery($sql, $valores, round((microtime(true) - $inicio) * 1000, 2));

        return $filas ?? [];
    }

    /** @return array{0: string, 1: list<mixed>} */
    private static function sentencia(Connection $bd, string $procedimiento, array $parametros, ?string $parametroSalida): array
    {
        $firma = self::firma($bd, $procedimiento);
        $conocidos = array_column($firma, 'nombre');

        foreach (array_keys($parametros) as $nombre) {
            if (! in_array($nombre, $conocidos, true)) {
                throw new InvalidArgumentException("El procedimiento {$procedimiento} no tiene el parámetro p_{$nombre}.");
            }
        }

        $marcas = [];
        $valores = [];

        foreach ($firma as $indice => $parametro) {
            if ($parametro['modo'] === 'IN') {
                $marcas[] = '?';
                $valor = $parametros[$parametro['nombre']] ?? null;
                $valores[] = is_bool($valor) ? (int) $valor : $valor;
            } else {
                $marcas[] = $parametro['nombre'] === $parametroSalida ? '@salida' : "@sp_descartado_{$indice}";
            }
        }

        return ["CALL {$procedimiento}(" . implode(', ', $marcas) . ')', $valores];
    }

    /**
     * Lee de una vez las firmas de todos los procedimientos de la base. Se llama antes de
     * SET ROLE rol_x: MySQL oculta los procedimientos en information_schema cuando el permiso
     * EXECUTE viene de un rol (aunque sí deja ejecutarlos), así que después del cambio de rol
     * ya no se podrían leer. Queda en caché 10 minutos (php artisan cache:clear la renueva).
     */
    public static function precargarFirmas(): void
    {
        $bd = self::conexion();

        if ($bd->getDriverName() !== 'mysql') {
            return;
        }

        $firmas = Cache::remember('sp.firmas.' . $bd->getDatabaseName(), 600, function () use ($bd) {
            $todas = array_fill_keys(array_map(
                fn ($fila) => $fila->nombre,
                $bd->select("SELECT ROUTINE_NAME AS nombre FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE'")
            ), []);

            foreach ($bd->select(
                "SELECT SPECIFIC_NAME AS procedimiento, PARAMETER_NAME AS nombre, PARAMETER_MODE AS modo
                 FROM information_schema.PARAMETERS
                 WHERE SPECIFIC_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' AND ORDINAL_POSITION > 0
                 ORDER BY SPECIFIC_NAME, ORDINAL_POSITION"
            ) as $fila) {
                $todas[$fila->procedimiento][] = ['nombre' => preg_replace('/^p_/', '', $fila->nombre), 'modo' => strtoupper($fila->modo)];
            }

            return $todas;
        });

        if ($firmas !== []) {
            self::$firmas = $firmas + self::$firmas;
        }
    }

    /** @return list<array{nombre: string, modo: string}> */
    private static function firma(Connection $bd, string $procedimiento): array
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $procedimiento)) {
            throw new InvalidArgumentException("Nombre de procedimiento no válido: {$procedimiento}");
        }

        if (isset(self::$firmas[$procedimiento])) {
            return self::$firmas[$procedimiento];
        }

        $filas = $bd->select(
            'SELECT PARAMETER_NAME AS nombre, PARAMETER_MODE AS modo
             FROM information_schema.PARAMETERS
             WHERE SPECIFIC_SCHEMA = DATABASE() AND SPECIFIC_NAME = ? AND ROUTINE_TYPE = \'PROCEDURE\' AND ORDINAL_POSITION > 0
             ORDER BY ORDINAL_POSITION',
            [$procedimiento]
        );

        if ($filas === [] && $bd->selectOne(
            'SELECT 1 AS existe FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = ? AND ROUTINE_TYPE = \'PROCEDURE\'',
            [$procedimiento]
        ) === null) {
            throw new InvalidArgumentException("El procedimiento {$procedimiento} no existe en la base de datos.");
        }

        return self::$firmas[$procedimiento] = array_map(fn ($fila) => [
            'nombre' => preg_replace('/^p_/', '', $fila->nombre),
            'modo' => strtoupper($fila->modo),
        ], $filas);
    }
}
