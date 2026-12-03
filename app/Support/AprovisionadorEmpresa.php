<?php

namespace App\Support;

use App\Http\Controllers\RestablecerContrasenaController;
use App\Models\Contratacion;
use App\Models\CuentaEmpresa;
use App\Models\Empleado;
use App\Models\EmpresaCliente;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Crea la empresa de una contratación pagada (su base con el esquema completo, los catálogos
 * iniciales y la cuenta del administrador) o aplica una renovación a una empresa existente.
 *
 * Es idempotente: se puede llamar varias veces con la misma contratación (retorno del pago,
 * webhook y la tarea onvo:conciliar). Si la creación falla a medias, la empresa queda en estado
 * CREANDO y el siguiente intento borra lo creado y empieza de nuevo.
 */
final class AprovisionadorEmpresa
{
    /** Los catálogos del script 3 llegan hasta aquí; lo que sigue son datos de demostración. */
    private const FIN_CATALOGOS = '-- MESAS';

    public static function procesar(Contratacion $contratacion): ?EmpresaCliente
    {
        if (! Inquilino::habilitado() || $contratacion->estado !== Contratacion::PAGADA) {
            return null;
        }

        $central = DB::connection(Inquilino::conexionCentral());
        $candado = 'aprovisionar_' . $contratacion->id_contratacion;

        if ((int) $central->scalar('SELECT GET_LOCK(?, 120)', [$candado]) !== 1) {
            throw new \RuntimeException('Otra petición está creando la empresa de la orden ' . $contratacion->numero_orden . '.');
        }

        try {
            $contratacion->refresh();

            return match ($contratacion->tipo ?? Contratacion::NUEVA) {
                Contratacion::RENOVACION => self::renovar($contratacion),
                Contratacion::NUEVA => self::crear($contratacion),
                default => null,
            };
        } finally {
            $central->scalar('SELECT RELEASE_LOCK(?)', [$candado]);
        }
    }

    /** Enlace para que el administrador de una empresa nueva cree su contraseña. */
    public static function enlaceBienvenida(EmpresaCliente $empresa, string $correo): ?string
    {
        if ($empresa->estado !== EmpresaCliente::ACTIVA) {
            return null;
        }

        return Inquilino::conEmpresa($empresa, function () use ($correo) {
            $admin = Empleado::where('correo', $correo)->where('activo', 1)->first();

            return $admin
                ? RestablecerContrasenaController::enlace($admin, now()->addDays((int) config('restaurante.multiempresa.dias_enlace_bienvenida', 7)))
                : null;
        });
    }

    public static function vencimiento(?CarbonImmutable $desde, string $periodo): CarbonImmutable
    {
        $desde = $desde === null || $desde->isPast() ? CarbonImmutable::today() : $desde;

        return $periodo === 'anual' ? $desde->addYearNoOverflow() : $desde->addMonthNoOverflow();
    }

    private static function crear(Contratacion $contratacion): EmpresaCliente
    {
        $empresa = $contratacion->id_empresa ? EmpresaCliente::find($contratacion->id_empresa) : null;

        if ($empresa && $empresa->estado !== EmpresaCliente::CREANDO) {
            return $empresa;
        }

        $correo = Str::lower(trim($contratacion->correo));
        $duena = CuentaEmpresa::find($correo);

        if ($duena && (int) $duena->id_empresa !== (int) $empresa?->id_empresa) {
            throw new \RuntimeException("El correo {$correo} ya pertenece a otra empresa; la orden {$contratacion->numero_orden} se debe atender a mano.");
        }

        if (! $empresa) {
            $empresa = EmpresaCliente::create([
                'nombre' => Str::limit(trim($contratacion->nombre_restaurante), 100, ''),
                'base_datos' => 'pendiente_' . Str::lower(Str::random(12)),
                'plan' => $contratacion->plan,
                'periodo' => $contratacion->periodo,
                'usuarios_extra' => (int) $contratacion->usuarios_extra,
                'estado' => EmpresaCliente::CREANDO,
                'vence_en' => self::vencimiento(null, $contratacion->periodo),
                'configurada' => false,
                'fecha_creacion' => now(),
            ]);

            $empresa->update(['base_datos' => config('restaurante.multiempresa.prefijo_base', 'RestauranteDB_e') . $empresa->id_empresa]);
            $contratacion->update(['id_empresa' => $empresa->id_empresa]);
        }

        self::instalar($empresa, (string) $contratacion->nombre_contacto, (string) $contratacion->apellido_contacto, $correo);

        Log::info('Empresa creada', ['empresa' => $empresa->id_empresa, 'base' => $empresa->base_datos, 'orden' => $contratacion->numero_orden]);

        return $empresa->refresh();
    }

    /**
     * Alta manual desde la consola de la plataforma (sin pago). Si algo falla, se borra lo creado.
     *
     * @param  array{nombre: string, plan: string, periodo: string, usuarios_extra: int, vence_en: ?string,
     *               nombre_admin: string, apellido_admin: string, correo_admin: string}  $datos
     */
    public static function crearManual(array $datos): EmpresaCliente
    {
        $correo = Str::lower(trim($datos['correo_admin']));

        if (CuentaEmpresa::find($correo)) {
            throw new \RuntimeException("El correo {$correo} ya pertenece a otra empresa.");
        }

        $empresa = EmpresaCliente::create([
            'nombre' => Str::limit(trim($datos['nombre']), 100, ''),
            'base_datos' => 'pendiente_' . Str::lower(Str::random(12)),
            'plan' => $datos['plan'],
            'periodo' => $datos['periodo'],
            'usuarios_extra' => (int) $datos['usuarios_extra'],
            'estado' => EmpresaCliente::CREANDO,
            'vence_en' => $datos['vence_en'] ?: null,
            'configurada' => false,
            'fecha_creacion' => now(),
        ]);
        $empresa->update(['base_datos' => config('restaurante.multiempresa.prefijo_base', 'RestauranteDB_e') . $empresa->id_empresa]);

        try {
            self::instalar($empresa, $datos['nombre_admin'], $datos['apellido_admin'], $correo);
        } catch (\Throwable $e) {
            try {
                RespaldoMysql::ejecutarSql("DROP DATABASE IF EXISTS `{$empresa->base_datos}`; DROP DATABASE IF EXISTS `{$empresa->base_datos}_seguridad`;");
                self::revocarPermisos($empresa->base_datos);
            } finally {
                CuentaEmpresa::where('id_empresa', $empresa->id_empresa)->delete();
                $empresa->delete();
            }

            throw $e;
        }

        Log::info('Empresa creada a mano', ['empresa' => $empresa->id_empresa, 'base' => $empresa->base_datos]);

        return $empresa->refresh();
    }

    /** Crea la base, el administrador y registra su correo; deja la empresa ACTIVA. */
    private static function instalar(EmpresaCliente $empresa, string $nombre, string $apellido, string $correo): void
    {
        self::crearBase($empresa->base_datos);
        UsuarioBdEmpresa::asegurar($empresa);

        $base = $empresa->base_datos;
        RespaldoMysql::ejecutarSql(
            'INSERT INTO EMPLEADO (nombre, apellido, correo, contrasena_hash, id_rol, activo) VALUES ('
            . self::texto(Str::limit(trim($nombre), 50, '')) . ', '
            . self::texto(Str::limit(trim($apellido), 50, '')) . ', '
            . self::texto($correo) . ', '
            . self::texto(Hash::make(Str::random(64))) . ', '
            . "(SELECT id_rol FROM ROL WHERE nombre_rol = 'Administrador'), 1);"
            . ' UPDATE EMPRESA SET nombre_comercial = ' . self::texto($empresa->nombre) . ' WHERE id_empresa = 1;',
            $base
        );

        $idEmpleado = (int) trim(RespaldoMysql::ejecutarSql('SELECT id_empleado FROM EMPLEADO WHERE correo = ' . self::texto($correo) . ';', $base));

        DB::connection(Inquilino::conexionCentral())->transaction(function () use ($empresa, $correo, $idEmpleado) {
            CuentaEmpresa::updateOrCreate(['correo' => $correo], ['id_empresa' => $empresa->id_empresa, 'id_empleado' => $idEmpleado]);
            $empresa->update(['estado' => EmpresaCliente::ACTIVA]);
        });
    }

    /** Renovación o cambio de plan: extiende la vigencia desde el vencimiento actual (o desde hoy si ya venció). */
    private static function renovar(Contratacion $contratacion): ?EmpresaCliente
    {
        $empresa = EmpresaCliente::find($contratacion->id_empresa);

        if (! $empresa) {
            throw new \RuntimeException('La renovación ' . $contratacion->numero_orden . ' no tiene empresa.');
        }

        // Cada pago extiende la vigencia una sola vez
        $aplicada = Contratacion::whereKey($contratacion->getKey())->whereNull('fecha_aplicacion')->update(['fecha_aplicacion' => now()]);

        if ($aplicada === 0) {
            return $empresa;
        }

        $empresa->update([
            'plan' => $contratacion->plan,
            'periodo' => $contratacion->periodo,
            'usuarios_extra' => (int) $contratacion->usuarios_extra,
            'vence_en' => self::vencimiento($empresa->vence_en, $contratacion->periodo),
        ]);

        Log::info('Plan renovado', ['empresa' => $empresa->id_empresa, 'orden' => $contratacion->numero_orden, 'vence' => $empresa->vence_en?->toDateString()]);

        return $empresa;
    }

    /** Crea la base de la empresa (y su esquema de seguridad) con los scripts del proyecto. */
    private static function crearBase(string $base): void
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $base) || strcasecmp($base, Inquilino::basePrincipal()) === 0) {
            throw new \InvalidArgumentException('Nombre de base no válido para una empresa nueva: ' . $base);
        }

        // Restos de un intento anterior que falló (la empresa sigue en CREANDO)
        RespaldoMysql::ejecutarSql("DROP DATABASE IF EXISTS `{$base}`; DROP DATABASE IF EXISTS `{$base}_seguridad`;");
        self::revocarPermisos($base);

        $catalogos = (string) file_get_contents(database_path('sql/3_datos_iniciales.sql'));
        $corte = strpos($catalogos, self::FIN_CATALOGOS);
        $catalogos = $corte === false ? $catalogos : substr($catalogos, 0, (int) strrpos(substr($catalogos, 0, $corte), '-- ====='));

        foreach ([
            (string) file_get_contents(database_path('sql/1_RestauranteDB_estructura.sql')),
            (string) file_get_contents(database_path('sql/2_RestauranteDB_programacion.sql')),
            $catalogos,
        ] as $script) {
            RespaldoMysql::ejecutarSql(self::paraBase($script, $base));
        }

        ActualizadorEsquema::aplicarPendientes($base);
    }

    /**
     * Quita los permisos de MySQL que apuntaban a la base de una empresa (y a su esquema de
     * seguridad). DROP DATABASE no los borra: quedarían huérfanos y una base nueva con el mismo
     * nombre los heredaría. Devuelve cuántos permisos se revocaron.
     */
    public static function revocarPermisos(string $base): int
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $base) || strcasecmp($base, Inquilino::basePrincipal()) === 0) {
            return 0;
        }

        // Cuentas que reciben permisos por base: los roles de los scripts y el usuario de la aplicación
        $cuentas = ['`rol_administrador`@`%`', '`rol_cajero`@`%`', '`rol_mesero`@`%`', '`rol_cocinero`@`%`'];
        if (preg_match('/^([^@]+)@(.+)$/', (string) (DB::connection()->selectOne('SELECT CURRENT_USER() AS u')->u ?? ''), $m)) {
            $cuentas[] = "`{$m[1]}`@`{$m[2]}`";
        }

        // El usuario y los roles propios de la empresa se borran con sus permisos
        UsuarioBdEmpresa::eliminar($base);

        $objetivo = '/ ON (?:PROCEDURE |FUNCTION )?`(' . preg_quote($base, '/') . '|' . preg_quote($base, '/') . '_seguridad)`\./i';
        $revocar = [];

        foreach ($cuentas as $cuenta) {
            try {
                $permisos = RespaldoMysql::ejecutarSql("SHOW GRANTS FOR {$cuenta};");
            } catch (\Throwable) {
                continue; // la cuenta no existe en este servidor
            }

            foreach (preg_split('/\R/', trim($permisos)) as $linea) {
                if (preg_match($objetivo, $linea) && preg_match('/^GRANT (.+) ON (.+) TO (.+?)(?: WITH GRANT OPTION)?$/', trim($linea), $p)) {
                    $revocar[] = "REVOKE {$p[1]} ON {$p[2]} FROM {$p[3]};";
                }
            }
        }

        if ($revocar !== []) {
            RespaldoMysql::ejecutarSql(implode(PHP_EOL, $revocar));
        }

        return count($revocar);
    }

    /** Cambia RestauranteDB (y RestauranteDB_seguridad) por la base de la empresa. */
    public static function paraBase(string $sql, string $base): string
    {
        $sql = str_replace('RestauranteDB_seguridad', "\x00SEGURIDAD\x00", $sql);
        $sql = preg_replace('/\bRestauranteDB\b/', $base, $sql);

        return str_replace("\x00SEGURIDAD\x00", $base . '_seguridad', $sql);
    }

    private static function texto(string $valor): string
    {
        return "'" . str_replace(['\\', "'", "\0", "\n", "\r", "\x1a"], ['\\\\', "\\'", '\\0', '\\n', '\\r', '\\Z'], $valor) . "'";
    }
}
