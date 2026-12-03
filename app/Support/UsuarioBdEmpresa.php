<?php

namespace App\Support;

use App\Models\EmpresaCliente;
use Illuminate\Support\Facades\DB;

/**
 * Un usuario de MySQL por empresa (auditoría AUD-04).
 *
 * Sin esto, la aplicación entra a todas las bases con el mismo usuario (restaurante_app) y sus
 * roles (rol_administrador, rol_mesero...) tienen permisos sobre la base de cada restaurante:
 * el aislamiento entre restaurantes dependería solo de que el código elija bien la base.
 *
 * Con esto, la base RestauranteDB_e7 tiene su usuario app_e7 y sus roles rol_mesero_e7, etc.,
 * con permisos únicamente sobre RestauranteDB_e7 (y su esquema de seguridad). Los roles
 * compartidos y restaurante_app dejan de tener permisos sobre ella. Aunque una consulta
 * se saliera de control, MySQL no la dejaría leer otro restaurante.
 *
 * La contraseña no se guarda: se deriva de APP_KEY (HMAC). Si APP_KEY cambia,
 * php artisan empresas:usuarios-bd las vuelve a sincronizar. La empresa principal
 * (la base de DB_DATABASE) sigue con restaurante_app.
 */
final class UsuarioBdEmpresa
{
    public const ROLES = ['administrador', 'mesero', 'cocinero', 'cajero'];

    /** @var array<string, bool> */
    private static array $conRolesPropios = [];

    /** Sufijo de la base de una empresa (RestauranteDB_e7 → e7), o null si no es una base de empresa. */
    public static function sufijo(string $base): ?string
    {
        $prefijo = (string) config('restaurante.multiempresa.prefijo_base', 'RestauranteDB_e');

        if ($prefijo === '' || strcasecmp($base, Inquilino::basePrincipal()) === 0
            || ! preg_match('/^' . preg_quote($prefijo, '/') . '(\d+)$/i', $base, $m)) {
            return null;
        }

        return 'e' . (int) $m[1];
    }

    public static function usuario(string $base): ?string
    {
        $sufijo = self::sufijo($base);

        return $sufijo === null ? null : 'app_' . $sufijo;
    }

    public static function rol(string $rol, string $base): string
    {
        $sufijo = self::sufijo($base);

        return $sufijo === null ? "rol_{$rol}" : "rol_{$rol}_{$sufijo}";
    }

    /** Contraseña derivada de APP_KEY: no se guarda en ningún lado. */
    public static function contrasena(string $base): string
    {
        $llave = (string) config('app.key');

        if ($llave === '') {
            throw new \RuntimeException('Falta APP_KEY para derivar la contraseña de MySQL de la empresa.');
        }

        $hmac = hash_hmac('sha256', 'usuario-bd|' . strtolower($base), $llave, true);

        // Letras, números y símbolos: cumple validate_password aunque esté en MEDIUM o STRONG
        return rtrim(strtr(base64_encode($hmac), '+/', '-_'), '=') . '#Aa1';
    }

    /** Equipo desde el que se conecta la aplicación (el mismo de restaurante_app). */
    public static function equipo(): string
    {
        $actual = (string) (DB::connection(Inquilino::conexionCentral())->selectOne('SELECT CURRENT_USER() AS u')->u ?? '');

        return str_contains($actual, '@') ? substr($actual, strrpos($actual, '@') + 1) : 'localhost';
    }

    /** ¿La base ya tiene sus propios roles? (las actualizaciones del esquema conceden a ellos y no a los compartidos) */
    public static function tieneRolesPropios(string $base): bool
    {
        $rol = self::rol('administrador', $base);

        if (self::sufijo($base) === null) {
            return false;
        }

        return self::$conRolesPropios[strtolower($base)] ??= (int) trim(RespaldoMysql::ejecutarSql(
            "SELECT COUNT(*) FROM mysql.user WHERE user = '{$rol}';"
        )) > 0;
    }

    /** Cambia rol_administrador, rol_mesero... por los roles propios de la base, si los tiene. */
    public static function rolesPara(string $sql, string $base): string
    {
        if (! self::tieneRolesPropios($base)) {
            return $sql;
        }

        $sufijo = (string) self::sufijo($base);

        return (string) preg_replace('/\brol_(' . implode('|', self::ROLES) . ')\b/', 'rol_$1_' . $sufijo, $sql);
    }

    /**
     * Crea (o sincroniza) el usuario y los roles propios de la empresa y le pasa los permisos
     * que tenían los roles compartidos sobre su base; después se los quita a los compartidos.
     * Se puede repetir: no duplica nada. Devuelve cuántos permisos se movieron.
     */
    public static function asegurar(EmpresaCliente $empresa): int
    {
        $base = $empresa->base_datos;
        $usuario = self::usuario($base);

        if ($usuario === null || ! preg_match('/^[A-Za-z0-9_]+$/', $base)) {
            return 0; // la empresa principal sigue con restaurante_app
        }

        self::asegurarColumna();

        $equipo = str_replace("'", '', self::equipo());
        $cuenta = "'{$usuario}'@'{$equipo}'";
        $roles = array_map(fn ($r) => self::rol($r, $base), self::ROLES);
        $contrasena = self::contrasena($base);

        RespaldoMysql::ejecutarSql(
            'CREATE ROLE IF NOT EXISTS ' . implode(', ', $roles) . ';'
            . " CREATE USER IF NOT EXISTS {$cuenta} IDENTIFIED BY '{$contrasena}';"
            . " ALTER USER {$cuenta} IDENTIFIED BY '{$contrasena}';"
        );
        self::$conRolesPropios[strtolower($base)] = true;

        // Permisos de los roles compartidos sobre esta base → a los roles propios
        $copiar = [];
        $quitar = [];

        foreach (self::ROLES as $rol) {
            foreach (self::permisosSobre("`rol_{$rol}`@`%`", $base) as [$privilegios, $objeto, $opcion]) {
                $copiar[] = "GRANT {$privilegios} ON {$objeto} TO " . self::rol($rol, $base) . "{$opcion};";
                $quitar[] = "REVOKE {$privilegios} ON {$objeto} FROM `rol_{$rol}`@`%`;";
            }
        }

        // Permisos directos de restaurante_app sobre esta base (si los hubiera) → al usuario propio
        $compartido = (string) config('database.connections.' . config('database.default') . '.username');
        if (preg_match('/^[A-Za-z0-9_]+$/', $compartido) && $compartido !== $usuario) {
            foreach (self::permisosSobre("`{$compartido}`@`{$equipo}`", $base) as [$privilegios, $objeto, $opcion]) {
                $copiar[] = "GRANT {$privilegios} ON {$objeto} TO {$cuenta}{$opcion};";
                $quitar[] = "REVOKE {$privilegios} ON {$objeto} FROM `{$compartido}`@`{$equipo}`;";
            }
        }

        $copiar[] = 'GRANT ' . implode(', ', $roles) . " TO {$cuenta};";
        $copiar[] = 'SET DEFAULT ROLE ' . $roles[0] . " TO {$cuenta};";
        RespaldoMysql::ejecutarSql(implode(PHP_EOL, $copiar));

        // Primero la aplicación pasa a usar el usuario nuevo; después se quitan los compartidos
        $empresa->forceFill(['usuario_bd' => $usuario])->save();

        if ($quitar !== []) {
            RespaldoMysql::ejecutarSql(implode(PHP_EOL, $quitar));
        }

        return count($quitar);
    }

    /** Borra el usuario y los roles propios de una base (al borrar la base de la empresa). */
    public static function eliminar(string $base): void
    {
        $usuario = self::usuario($base);

        if ($usuario === null) {
            return;
        }

        $equipo = str_replace("'", '', self::equipo());
        RespaldoMysql::ejecutarSql(
            "DROP USER IF EXISTS '{$usuario}'@'{$equipo}';"
            . ' DROP ROLE IF EXISTS ' . implode(', ', array_map(fn ($r) => self::rol($r, $base), self::ROLES)) . ';'
        );
        unset(self::$conRolesPropios[strtolower($base)]);
    }

    /** Agrega EMPRESA_CLIENTE.usuario_bd a la base central si falta. */
    public static function asegurarColumna(): void
    {
        $central = (string) config('database.connections.central.database');

        if (! preg_match('/^[A-Za-z0-9_]+$/', $central)) {
            return;
        }

        $existe = (int) trim(RespaldoMysql::ejecutarSql(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$central}' AND TABLE_NAME = 'EMPRESA_CLIENTE' AND COLUMN_NAME = 'usuario_bd';"
        ));

        if ($existe === 0) {
            RespaldoMysql::ejecutarSql("ALTER TABLE `{$central}`.EMPRESA_CLIENTE ADD COLUMN usuario_bd VARCHAR(32) NULL;");
        }
    }

    /**
     * Permisos de una cuenta sobre la base (y su esquema de seguridad), como [privilegios, objeto, opción].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private static function permisosSobre(string $cuenta, string $base): array
    {
        try {
            $lineas = preg_split('/\R/', trim(RespaldoMysql::ejecutarSql("SHOW GRANTS FOR {$cuenta};")));
        } catch (\Throwable) {
            return []; // la cuenta no existe en este servidor
        }

        $objetivo = '/^GRANT (.+?) ON ((?:PROCEDURE |FUNCTION )?`(?:' . preg_quote($base, '/') . '|' . preg_quote($base, '/') . '_seguridad)`\.\S+) TO \S+?( WITH GRANT OPTION)?$/i';
        $encontrados = [];

        foreach ($lineas as $linea) {
            if (preg_match($objetivo, trim($linea), $p)) {
                $encontrados[] = [$p[1], $p[2], $p[3] ?? ''];
            }
        }

        return $encontrados;
    }
}
