<?php

namespace App\Console\Commands;

use App\Support\ActualizadorEsquema;
use App\Support\ArchivoEntorno;
use App\Support\RespaldoMysql;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Instalación de un restaurante nuevo, sin editar archivos a mano:
 *  1. Crea RestauranteDB y RestauranteDB_seguridad con los scripts 1, 2 y 3.
 *  2. Aplica las actualizaciones de database/sql/actualizaciones.
 *  3. Le da a restaurante_app una contraseña aleatoria y la escribe en el .env.
 *  4. Convierte la cuenta «admin» de prueba en el administrador real (correo y contraseña
 *     propios) y desactiva las demás cuentas de prueba, que traen una contraseña conocida.
 *  5. Guarda el nombre de la empresa y genera una APP_KEY nueva si hace falta.
 *
 * Usa la cuenta administradora de MySQL (DB_BACKUP_USERNAME / DB_BACKUP_PASSWORD).
 */
class Instalar extends Command
{
    private const BASE = 'RestauranteDB';

    protected $signature = 'restaurante:instalar
        {--empresa= : Nombre comercial del restaurante}
        {--correo= : Correo del administrador}
        {--nombre= : Nombre del administrador}
        {--apellido= : Apellido del administrador}
        {--conservar-demo : Deja activas las cuentas de prueba (solo para demostraciones)}
        {--reinstalar : BORRA las bases existentes, incluida la llave de cifrado de cédulas}
        {--nueva-llave : Genera una APP_KEY nueva aunque ya exista}
        {--force : Con --reinstalar, no pide confirmación (instalación desatendida)}';

    protected $description = 'Instala la base de datos y deja el sistema listo para un restaurante nuevo';

    public function handle(): int
    {
        if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== self::BASE) {
            $this->error('El instalador requiere DB_CONNECTION=mysql y DB_DATABASE=' . self::BASE . '.');

            return self::FAILURE;
        }

        if (blank(config('restaurante.respaldos.usuario'))) {
            $this->error('Configure DB_BACKUP_USERNAME y DB_BACKUP_PASSWORD con una cuenta administradora de MySQL (por ejemplo root).');

            return self::FAILURE;
        }

        $empresa = $this->option('empresa') ?: $this->ask('Nombre comercial del restaurante', 'Mi Restaurante');
        $correo = $this->option('correo') ?: $this->ask('Correo del administrador');
        $nombre = $this->option('nombre') ?: $this->ask('Nombre del administrador', 'Administrador');
        $apellido = $this->option('apellido') ?: $this->ask('Apellido del administrador', 'General');
        // Instalación desatendida: la contraseña puede venir en la variable INSTALAR_CONTRASENA (nunca como argumento)
        $desatendida = (string) getenv('INSTALAR_CONTRASENA');
        $contrasena = $desatendida !== '' ? $desatendida : (string) $this->secret('Contraseña del administrador (12+ caracteres, mayúsculas, minúsculas y números)');
        $confirmacion = $desatendida !== '' ? $desatendida : (string) $this->secret('Repita la contraseña');

        $validador = Validator::make(
            compact('empresa', 'correo', 'nombre', 'apellido', 'contrasena', 'confirmacion'),
            [
                'empresa' => ['required', 'string', 'max:100'],
                'correo' => ['required', 'email', 'max:100'],
                'nombre' => ['required', 'string', 'max:50'],
                'apellido' => ['required', 'string', 'max:50'],
                'contrasena' => ['required', 'same:confirmacion', Password::defaults()],
            ]
        );

        if ($validador->fails()) {
            $this->error($validador->errors()->first());

            return self::FAILURE;
        }

        try {
            $existe = trim(RespaldoMysql::ejecutarSql("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('RestauranteDB', 'RestauranteDB_seguridad');"));

            if ((int) $existe > 0) {
                if (! $this->option('reinstalar')) {
                    $this->error('La base ya existe. Para actualizarla sin perder datos use: php artisan restaurante:actualizar');
                    $this->line('Para borrarla y empezar de cero (se pierden los datos y la llave de las cédulas) agregue --reinstalar.');

                    return self::FAILURE;
                }

                if (! $this->option('force') && ! $this->confirm('Se BORRARÁN RestauranteDB y RestauranteDB_seguridad con todos sus datos. ¿Continuar?', false)) {
                    $this->warn('Instalación cancelada: no se borró nada.');

                    return self::FAILURE;
                }

                RespaldoMysql::ejecutarSql('DROP DATABASE IF EXISTS RestauranteDB; DROP DATABASE IF EXISTS RestauranteDB_seguridad;');
            }

            foreach (['1_RestauranteDB_estructura.sql', '2_RestauranteDB_programacion.sql', '3_datos_iniciales.sql'] as $script) {
                $this->line('Ejecutando ' . $script . '...');
                RespaldoMysql::ejecutarSql((string) file_get_contents(database_path('sql/' . $script)));
            }

            ActualizadorEsquema::aplicarPendientes(self::BASE, fn ($nombreArchivo) => $this->line('Aplicada ' . $nombreArchivo));

            $claveApp = Str::password(32, symbols: false);
            RespaldoMysql::ejecutarSql("ALTER USER 'restaurante_app'@'localhost' IDENTIFIED BY " . $this->texto($claveApp) . ';');

            $sql = 'UPDATE EMPLEADO SET correo = ' . $this->texto($correo)
                . ', nombre = ' . $this->texto($nombre)
                . ', apellido = ' . $this->texto($apellido)
                . ', contrasena_hash = ' . $this->texto(Hash::make($contrasena))
                . ', activo = 1 WHERE id_empleado = 1;'
                . ' UPDATE EMPRESA SET nombre_comercial = ' . $this->texto($empresa) . ' WHERE id_empresa = 1;';

            if (! $this->option('conservar-demo')) {
                // Las cuentas de prueba del script 3 comparten una contraseña conocida
                $sql .= ' UPDATE EMPLEADO SET activo = 0, contrasena_hash = ' . $this->texto(Hash::make(Str::random(40)))
                    . " WHERE id_empleado <> 1 AND correo LIKE '%@restaurante.cr';";
            }

            RespaldoMysql::ejecutarSql($sql, self::BASE);
        } catch (\Throwable $e) {
            $this->error('La instalación falló: ' . $e->getMessage());

            return self::FAILURE;
        }

        ArchivoEntorno::establecer([
            'DB_USERNAME' => 'restaurante_app',
            'DB_PASSWORD' => $claveApp,
            'APP_NAME' => $empresa,
        ]);

        if ($this->option('nueva-llave') || blank(config('app.key'))) {
            $this->call('key:generate', ['--force' => true]);
        }

        $this->call('config:clear');
        $this->call('cache:clear');

        $this->newLine();
        $this->info('Instalación completa.');
        $this->line('  Administrador: ' . $correo);
        $this->line('  Cuenta de la aplicación en MySQL: restaurante_app (contraseña aleatoria guardada en .env)');
        $this->line($this->option('conservar-demo')
            ? '  Las cuentas de prueba siguen activas: desactívelas antes de usar el sistema con datos reales.'
            : '  Las cuentas de prueba quedaron desactivadas.');
        $this->line('  Complete los datos fiscales en Administración → Empresa y programe "php artisan schedule:run" cada minuto.');

        return self::SUCCESS;
    }

    /** Literal SQL seguro (el cliente mysql no admite parámetros enlazados). */
    private function texto(string $valor): string
    {
        return "'" . str_replace(['\\', "'", "\0", "\n", "\r", "\x1a"], ['\\\\', "\\'", '\\0', '\\n', '\\r', '\\Z'], $valor) . "'";
    }
}
