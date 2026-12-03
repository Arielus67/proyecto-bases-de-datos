<?php

namespace App\Support;

use App\Models\CuentaEmpresa;
use App\Models\EmpresaCliente;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Empresa (inquilino) que atiende la petición actual.
 *
 * Cada empresa cliente tiene su propia base con el esquema de RestauranteDB. Activar una empresa
 * cambia la base de la conexión por defecto, la carpeta de la caché en archivos y la de los
 * respaldos, así ningún dato, bloqueo ni respaldo se comparte entre empresas. La base central
 * (conexión «central») guarda las empresas, sus planes y a qué empresa pertenece cada correo.
 *
 * Con MULTIEMPRESA=false (o en las pruebas automáticas) no hace nada: el sistema atiende a un
 * solo restaurante, como antes.
 */
final class Inquilino
{
    /** Clave de la sesión con el id de la empresa de quien inició sesión. */
    public const SESION = 'id_empresa';

    private static ?EmpresaCliente $actual = null;

    /** Valores de configuración originales (los de la empresa principal). */
    private static ?array $original = null;

    public static function habilitado(): bool
    {
        return (bool) config('restaurante.multiempresa.activa') && ! app()->runningUnitTests();
    }

    /** Conexión de la base central (la por defecto si la plataforma atiende a un solo restaurante). */
    public static function conexionCentral(): string
    {
        return self::habilitado() ? 'central' : (string) config('database.default');
    }

    public static function actual(): ?EmpresaCliente
    {
        return self::$actual;
    }

    public static function id(): ?int
    {
        return self::$actual?->id_empresa;
    }

    /** Base de datos de la empresa principal (DB_DATABASE). */
    public static function basePrincipal(): string
    {
        return self::originales()['base'];
    }

    public static function esPrincipal(EmpresaCliente $empresa): bool
    {
        return strcasecmp($empresa->base_datos, self::basePrincipal()) === 0;
    }

    /** Empresa a la que pertenece un correo, o null si no está registrado. */
    public static function empresaDeCorreo(string $correo): ?EmpresaCliente
    {
        $cuenta = CuentaEmpresa::find(Str::lower(trim($correo)));

        return $cuenta ? EmpresaCliente::find($cuenta->id_empresa) : null;
    }

    public static function activar(EmpresaCliente $empresa): void
    {
        if (! self::habilitado() || self::$actual?->id_empresa === $empresa->id_empresa) {
            self::$actual = self::habilitado() ? $empresa : null;

            return;
        }

        if (! preg_match('/^[A-Za-z0-9_]+$/', $empresa->base_datos)) {
            throw new \InvalidArgumentException('Nombre de base de datos no válido: ' . $empresa->base_datos);
        }

        $original = self::originales();
        $principal = self::esPrincipal($empresa);
        $conexion = (string) config('database.default');

        // Cada empresa entra con su propio usuario de MySQL, que solo ve su base (AUD-04)
        $usuarioBd = $principal ? null : $empresa->usuario_bd;

        config([
            "database.connections.{$conexion}.database" => $empresa->base_datos,
            "database.connections.{$conexion}.username" => $usuarioBd ?: $original['usuario'],
            "database.connections.{$conexion}.password" => $usuarioBd ? UsuarioBdEmpresa::contrasena($empresa->base_datos) : $original['contrasena'],
            'cache.stores.file.path' => $principal ? $original['cache'] : $original['cache'] . DIRECTORY_SEPARATOR . 'e' . $empresa->id_empresa,
            'cache.stores.file.lock_path' => $principal ? $original['cache_bloqueos'] : ($original['cache_bloqueos'] ?? $original['cache']) . DIRECTORY_SEPARATOR . 'e' . $empresa->id_empresa,
            'restaurante.respaldos.ruta' => self::subcarpeta($original['respaldos'], $principal ? null : $empresa),
            'restaurante.respaldos.copia_externa' => self::subcarpeta($original['externa'], $principal ? null : $empresa),
        ]);

        DB::purge($conexion);
        Cache::forgetDriver('file');
        Cache::forgetDriver(config('cache.default'));

        self::$actual = $empresa;

        Empresa::reiniciarMemoria();
        config(['app.name' => Empresa::nombre()]);
    }

    /** Vuelve a la empresa principal (la de DB_DATABASE) sin empresa activa. */
    public static function desactivar(): void
    {
        if (self::$original === null) {
            self::$actual = null;

            return;
        }

        $conexion = (string) config('database.default');

        config([
            "database.connections.{$conexion}.database" => self::$original['base'],
            "database.connections.{$conexion}.username" => self::$original['usuario'],
            "database.connections.{$conexion}.password" => self::$original['contrasena'],
            'cache.stores.file.path' => self::$original['cache'],
            'cache.stores.file.lock_path' => self::$original['cache_bloqueos'],
            'restaurante.respaldos.ruta' => self::$original['respaldos'],
            'restaurante.respaldos.copia_externa' => self::$original['externa'],
        ]);

        DB::purge($conexion);
        Cache::forgetDriver('file');
        Cache::forgetDriver(config('cache.default'));

        self::$actual = null;
        Empresa::reiniciarMemoria();
    }

    /**
     * Ejecuta $tarea con la empresa activa y luego deja la que estaba (tareas programadas,
     * creación de empresas, confirmación de pagos).
     *
     * @template T
     * @param  callable(): T  $tarea
     * @return T
     */
    public static function conEmpresa(EmpresaCliente $empresa, callable $tarea): mixed
    {
        $anterior = self::$actual;
        self::activar($empresa);

        try {
            return $tarea();
        } finally {
            $anterior ? self::activar($anterior) : self::desactivar();
        }
    }

    /** Visitante sin empresa: el sistema se presenta con la marca de la plataforma. */
    public static function usarMarca(): void
    {
        if (self::habilitado() && self::$actual === null) {
            Empresa::usarNombre((string) (config('restaurante.marca.nombre') ?: config('app.name')));
            config(['app.name' => Empresa::nombre()]);
        }
    }

    /** Registra (o actualiza) los correos de los empleados de la empresa activa en la base central. */
    public static function sincronizarCuentas(): void
    {
        $empresa = self::$actual;

        if (! $empresa) {
            return;
        }

        $empleados = DB::connection()->table('EMPLEADO')->get(['id_empleado', 'correo']);

        DB::connection(self::conexionCentral())->transaction(function () use ($empresa, $empleados) {
            $central = DB::connection(self::conexionCentral());
            $central->table('CUENTA_EMPRESA')->where('id_empresa', $empresa->id_empresa)->delete();

            foreach ($empleados as $empleado) {
                $central->table('CUENTA_EMPRESA')->updateOrInsert(
                    ['correo' => Str::lower(trim($empleado->correo))],
                    ['id_empresa' => $empresa->id_empresa, 'id_empleado' => $empleado->id_empleado]
                );
            }
        });
    }

    /** ¿El correo ya pertenece a una cuenta de OTRA empresa? */
    public static function correoEnOtraEmpresa(string $correo): bool
    {
        if (! self::habilitado()) {
            return false;
        }

        $cuenta = CuentaEmpresa::find(Str::lower(trim($correo)));

        return $cuenta !== null && (int) $cuenta->id_empresa !== (int) self::id();
    }

    private static function originales(): array
    {
        return self::$original ??= [
            'base' => (string) config('database.connections.' . config('database.default') . '.database'),
            'usuario' => config('database.connections.' . config('database.default') . '.username'),
            'contrasena' => config('database.connections.' . config('database.default') . '.password'),
            'cache' => (string) config('cache.stores.file.path'),
            'cache_bloqueos' => config('cache.stores.file.lock_path') ?? config('cache.stores.file.path'),
            'respaldos' => config('restaurante.respaldos.ruta'),
            'externa' => config('restaurante.respaldos.copia_externa'),
        ];
    }

    /** Carpeta propia de la empresa dentro de una carpeta compartida (la principal usa la carpeta tal cual). */
    private static function subcarpeta(?string $carpeta, ?EmpresaCliente $empresa): ?string
    {
        if ($empresa === null || blank($carpeta)) {
            return $carpeta;
        }

        return rtrim($carpeta, '\\/') . DIRECTORY_SEPARATOR . 'e' . $empresa->id_empresa;
    }
}
