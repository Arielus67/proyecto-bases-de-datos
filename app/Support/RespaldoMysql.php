<?php

namespace App\Support;

use Symfony\Component\Process\Process;

/**
 * Respaldo y restauración de RestauranteDB con las herramientas de MySQL (mysqldump y mysql).
 * MySQL no tiene BACKUP DATABASE: el respaldo es un archivo .sql con la estructura, los datos,
 * las vistas, los procedimientos, las funciones y los triggers.
 *
 * Las credenciales viajan en un archivo de opciones temporal (--defaults-extra-file) y no en
 * la línea de comandos, donde cualquier usuario del equipo podría leerlas.
 *
 * La llave de cifrado de las cédulas vive en el esquema RestauranteDB_seguridad y NO entra en
 * el respaldo: un archivo robado no permite descifrar las cédulas.
 */
final class RespaldoMysql
{
    private const MARCA_FINAL = '-- Dump completed';

    /**
     * Genera el respaldo en la carpeta indicada. Sin $base respalda la base de la conexión
     * actual; con $base, esa otra (por ejemplo la base central de la plataforma).
     *
     * @return array{nombre: string, ruta: string, tamano: int, hash: string}
     */
    public static function generar(string $carpeta, ?string $base = null): array
    {
        $carpeta = rtrim($carpeta, '\\/');

        if (! is_dir($carpeta) && ! @mkdir($carpeta, 0750, true) && ! is_dir($carpeta)) {
            throw new \RuntimeException('No se pudo crear la carpeta de respaldos: ' . $carpeta);
        }

        $base ??= self::conexion()['database'];
        $nombre = $base . '_' . now()->format('Ymd_His') . '.sql';
        $ruta = $carpeta . DIRECTORY_SEPARATOR . $nombre;

        self::ejecutar('mysqldump', [
            '--single-transaction',
            '--routines',
            '--triggers',
            '--events',
            '--hex-blob',
            '--no-tablespaces',
            '--set-gtid-purged=OFF',
            '--default-character-set=utf8mb4',
            '--result-file=' . $ruta,
            $base,
        ]);

        $verificacion = self::verificar($ruta);

        if ($verificacion !== null) {
            @unlink($ruta);

            throw new \RuntimeException('El respaldo se generó incompleto: ' . $verificacion);
        }

        return [
            'nombre' => $nombre,
            'ruta' => $ruta,
            'tamano' => (int) filesize($ruta),
            'hash' => hash_file('sha256', $ruta),
        ];
    }

    /**
     * Revisa que el archivo exista, termine con la marca de mysqldump y (si se indica) que su
     * huella SHA-256 sea la registrada. Devuelve null si está íntegro o el motivo del fallo.
     */
    public static function verificar(string $ruta, ?string $hashEsperado = null): ?string
    {
        if (! is_file($ruta)) {
            return 'el archivo no existe en ' . $ruta;
        }

        if (filesize($ruta) === 0) {
            return 'el archivo está vacío';
        }

        if ($hashEsperado !== null && $hashEsperado !== '' && ! hash_equals(strtolower($hashEsperado), hash_file('sha256', $ruta))) {
            return 'el contenido cambió desde que se generó (la huella SHA-256 no coincide)';
        }

        $archivo = fopen($ruta, 'rb');
        fseek($archivo, -min(400, filesize($ruta)), SEEK_END);
        $final = (string) stream_get_contents($archivo);
        fclose($archivo);

        if (! str_contains($final, self::MARCA_FINAL)) {
            return 'el archivo está incompleto (mysqldump no terminó)';
        }

        return null;
    }

    /** Ejecuta el archivo .sql sobre la base de la aplicación (reemplaza sus objetos y datos). */
    public static function restaurar(string $ruta): void
    {
        $entrada = fopen($ruta, 'rb');

        if ($entrada === false) {
            throw new \RuntimeException('No se pudo abrir el respaldo ' . $ruta);
        }

        try {
            self::ejecutar('mysql', [
                '--default-character-set=utf8mb4',
                self::conexion()['database'],
            ], $entrada);
        } finally {
            fclose($entrada);
        }

        // El respaldo vuelve a crear los procedimientos y MySQL borra sus permisos al hacerlo
        self::otorgarPermisosRutinas();
    }

    /**
     * Vuelve a otorgar los EXECUTE por procedimiento a los roles (mesero, cajero, cocinero).
     * MySQL los elimina cada vez que un procedimiento se borra y se vuelve a crear (restaurar un
     * respaldo, reinstalar la programación), y mysqldump no los incluye. Se toman de los scripts
     * del proyecto (2_RestauranteDB_programacion.sql y las actualizaciones), así hay una sola lista.
     *
     * @return int Cantidad de permisos otorgados
     */
    public static function otorgarPermisosRutinas(?string $base = null): int
    {
        $base ??= self::baseDeDatos();
        $scripts = [database_path('sql/2_RestauranteDB_programacion.sql'), ...glob(database_path('sql/actualizaciones/*.sql')) ?: []];
        $permisos = [];

        foreach ($scripts as $script) {
            preg_match_all('/^\s*GRANT\s+EXECUTE\s+ON\s+(PROCEDURE|FUNCTION)\s+(?:RestauranteDB|\{\{BASE\}\})\.(\w+)\s+TO\s+([\w\s,]+);/mi', (string) @file_get_contents($script), $m, PREG_SET_ORDER);

            foreach ($m as [, $tipo, $rutina, $roles]) {
                $permisos[strtoupper($tipo) . ' ' . $rutina . ' ' . trim($roles)] = [strtoupper($tipo), $rutina, trim($roles)];
            }
        }

        if ($permisos === []) {
            return 0;
        }

        // Solo los de rutinas que existen en la base (un GRANT sobre una inexistente falla)
        $existentes = array_flip(array_map('strtolower', array_filter(explode("\n", str_replace("\r", '', self::ejecutarSql(
            "SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = '" . addslashes($base) . "';"
        ))))));

        $sql = '';
        $cantidad = 0;

        foreach ($permisos as [$tipo, $rutina, $roles]) {
            if (isset($existentes[strtolower($rutina)])) {
                $sql .= UsuarioBdEmpresa::rolesPara("GRANT EXECUTE ON {$tipo} `{$base}`.`{$rutina}` TO {$roles};", $base) . "\n";
                $cantidad++;
            }
        }

        if ($sql !== '') {
            self::ejecutarSql($sql);
        }

        return $cantidad;
    }

    /**
     * Ejecuta SQL (puede incluir DELIMITER) con el cliente mysql y la cuenta administradora.
     * Sin $base, el SQL elige su base (USE). Devuelve la salida en texto (-N -B: sin encabezados).
     */
    public static function ejecutarSql(string $sql, ?string $base = null): string
    {
        $argumentos = ['--default-character-set=utf8mb4', '-N', '-B'];

        if ($base !== null) {
            $argumentos[] = $base;
        }

        return self::ejecutar('mysql', $argumentos, $sql);
    }

    public static function baseDeDatos(): string
    {
        return (string) self::conexion()['database'];
    }

    /** @param resource|string|null $entrada */
    private static function ejecutar(string $programa, array $argumentos, $entrada = null): string
    {
        $opciones = self::archivoOpciones();

        try {
            // --defaults-extra-file debe ser el primer argumento
            $proceso = new Process([self::binario($programa), '--defaults-extra-file=' . $opciones, ...$argumentos]);
            $proceso->setTimeout(900);

            if ($entrada !== null) {
                $proceso->setInput($entrada);
            }

            $proceso->run();
        } finally {
            @unlink($opciones);
        }

        if (! $proceso->isSuccessful()) {
            $error = trim($proceso->getErrorOutput()) ?: trim($proceso->getOutput());

            throw new \RuntimeException($programa . ' falló: ' . ($error !== '' ? mb_substr($error, 0, 400) : 'código ' . $proceso->getExitCode()));
        }

        return $proceso->getOutput();
    }

    private static function binario(string $programa): string
    {
        $carpeta = (string) config('restaurante.respaldos.mysql_bin', '');
        $ejecutable = PHP_OS_FAMILY === 'Windows' ? $programa . '.exe' : $programa;

        if ($carpeta === '') {
            return $ejecutable;
        }

        $ruta = rtrim($carpeta, '\\/') . DIRECTORY_SEPARATOR . $ejecutable;

        if (! is_file($ruta)) {
            throw new \RuntimeException('No se encontró ' . $ejecutable . ' en ' . $carpeta . '. Revise MYSQL_BIN_PATH en el archivo .env.');
        }

        return $ruta;
    }

    private static function archivoOpciones(): string
    {
        $conexion = self::conexion();
        $ruta = tempnam(sys_get_temp_dir(), 'resp_');

        $escapar = fn ($valor) => '"' . addcslashes((string) $valor, "\\\"") . '"';

        $lineas = ['[client]', 'user=' . $escapar($conexion['username'] ?? 'root')];

        if (filled($conexion['password'] ?? null)) {
            $lineas[] = 'password=' . $escapar($conexion['password']);
        }

        if (filled($conexion['unix_socket'] ?? null)) {
            $lineas[] = 'socket=' . $escapar($conexion['unix_socket']);
        } else {
            $lineas[] = 'host=' . $escapar($conexion['host'] ?? '127.0.0.1');
            $lineas[] = 'port=' . (int) ($conexion['port'] ?? 3306);
        }

        file_put_contents($ruta, implode(PHP_EOL, $lineas) . PHP_EOL);
        @chmod($ruta, 0600);

        return $ruta;
    }

    /** Conexión de la aplicación, con la cuenta de respaldos (DB_BACKUP_USERNAME) si está configurada. */
    private static function conexion(): array
    {
        $conexion = config('database.connections.' . config('database.default'));

        if (filled(config('restaurante.respaldos.usuario'))) {
            $conexion['username'] = config('restaurante.respaldos.usuario');
            $conexion['password'] = (string) config('restaurante.respaldos.contrasena', '');
        }

        return $conexion;
    }
}
