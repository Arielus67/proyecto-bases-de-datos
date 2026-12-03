<?php

namespace App\Support;

/**
 * Versionado del esquema de RestauranteDB.
 *
 * Los scripts 1, 2 y 3 de database/sql instalan la versión base. Cada cambio posterior va en
 * database/sql/actualizaciones/NNN_descripcion.sql y se aplica una sola vez, en orden. La tabla
 * VERSION_ESQUEMA guarda cuáles se aplicaron (con su huella SHA-256), así que actualizar a un
 * cliente ya instalado no borra sus datos.
 *
 * El registro de la versión se agrega al final del mismo script: si algo falla, mysql se detiene
 * y la versión no queda marcada como aplicada.
 */
final class ActualizadorEsquema
{
    public static function carpeta(): string
    {
        return database_path('sql/actualizaciones');
    }

    /** @return array<int, string> versión => ruta, en orden */
    public static function disponibles(): array
    {
        $archivos = [];

        foreach (glob(self::carpeta() . DIRECTORY_SEPARATOR . '*.sql') ?: [] as $ruta) {
            if (preg_match('/^(\d{3})_[a-z0-9_]+\.sql$/', basename($ruta), $m)) {
                $archivos[(int) $m[1]] = $ruta;
            }
        }

        ksort($archivos);

        return $archivos;
    }

    /** @return list<int> */
    public static function aplicadas(?string $base = null): array
    {
        $base ??= RespaldoMysql::baseDeDatos();

        self::prepararTabla($base);

        $salida = RespaldoMysql::ejecutarSql('SELECT version FROM VERSION_ESQUEMA ORDER BY version;', $base);

        return array_values(array_map('intval', array_filter(preg_split('/\R/', trim($salida)), 'strlen')));
    }

    /** @return array<int, string> */
    public static function pendientes(?string $base = null): array
    {
        $aplicadas = self::aplicadas($base);

        return array_filter(self::disponibles(), fn ($ruta, $version) => ! in_array($version, $aplicadas, true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Aplica las actualizaciones pendientes. Devuelve los nombres de archivo aplicados.
     *
     * @return list<string>
     */
    public static function aplicarPendientes(?string $base = null, ?\Closure $alAplicar = null): array
    {
        $base ??= RespaldoMysql::baseDeDatos();
        $aplicados = [];

        foreach (self::pendientes($base) as $version => $ruta) {
            $nombre = basename($ruta);
            $contenido = (string) file_get_contents($ruta);
            $hash = hash('sha256', $contenido);

            $sql = str_replace('{{BASE}}', self::identificador($base), $contenido)
                . PHP_EOL . PHP_EOL
                . sprintf("INSERT INTO VERSION_ESQUEMA (version, nombre, hash) VALUES (%d, '%s', '%s');", $version, addslashes($nombre), $hash)
                . PHP_EOL;

            RespaldoMysql::ejecutarSql(UsuarioBdEmpresa::rolesPara($sql, $base), $base);

            $aplicados[] = $nombre;

            if ($alAplicar) {
                $alAplicar($nombre);
            }
        }

        return $aplicados;
    }

    public static function versionActual(?string $base = null): int
    {
        $aplicadas = self::aplicadas($base);

        return $aplicadas === [] ? 0 : max($aplicadas);
    }

    private static function prepararTabla(string $base): void
    {
        RespaldoMysql::ejecutarSql(UsuarioBdEmpresa::rolesPara(
            'CREATE TABLE IF NOT EXISTS VERSION_ESQUEMA ('
            . ' version INT PRIMARY KEY,'
            . ' nombre VARCHAR(150) NOT NULL,'
            . ' hash CHAR(64) NOT NULL,'
            . ' fecha_aplicacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
            . ') ENGINE = InnoDB;'
            . ' GRANT SELECT ON ' . self::identificador($base) . '.VERSION_ESQUEMA TO rol_administrador;',
            $base
        ), $base);
    }

    private static function identificador(string $base): string
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $base)) {
            throw new \InvalidArgumentException('Nombre de base de datos no válido: ' . $base);
        }

        return $base;
    }
}
