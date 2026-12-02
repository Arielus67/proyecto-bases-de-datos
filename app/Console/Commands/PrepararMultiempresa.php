<?php

namespace App\Console\Commands;

use App\Models\EmpresaCliente;
use App\Support\ArchivoEntorno;
use App\Support\Empresa;
use App\Support\Inquilino;
use App\Support\RespaldoMysql;
use Illuminate\Console\Command;

/**
 * Convierte la instalación en una plataforma multiempresa (se puede ejecutar varias veces):
 *
 *  1. Crea la base central (DB_CENTRAL_DATABASE) con EMPRESA_CLIENTE, CUENTA_EMPRESA y CONTRATACION.
 *  2. Registra la base actual (DB_DATABASE) como la empresa 1, con el plan indicado y sin vencimiento.
 *  3. Pasa las contrataciones de la base actual a la central (solo la primera vez).
 *  4. Registra los correos de los empleados de cada empresa y activa MULTIEMPRESA=true en el .env.
 *
 * Usa la cuenta administradora de MySQL (DB_BACKUP_USERNAME / DB_BACKUP_PASSWORD).
 */
class PrepararMultiempresa extends Command
{
    protected $signature = 'empresas:preparar
        {--plan=premium : Plan de la empresa principal (la base actual)}';

    protected $description = 'Crea la base central y registra la base actual como la primera empresa de la plataforma';

    public function handle(): int
    {
        $central = (string) config('database.connections.central.database');
        $principal = (string) config('database.connections.' . config('database.default') . '.database');
        $usuarioApp = (string) config('database.connections.' . config('database.default') . '.username');
        $plan = (string) $this->option('plan');

        if (! preg_match('/^[A-Za-z0-9_]+$/', $central) || ! preg_match('/^[A-Za-z0-9_]+$/', $principal) || strcasecmp($central, $principal) === 0) {
            $this->error('Configure DB_CENTRAL_DATABASE con un nombre distinto de DB_DATABASE.');

            return self::FAILURE;
        }

        if (! array_key_exists($plan, (array) config('planes.lista'))) {
            $this->error('Plan desconocido: ' . $plan);

            return self::FAILURE;
        }

        try {
            $this->line("Creando la base central {$central}...");
            RespaldoMysql::ejecutarSql($this->esquemaCentral($central, $usuarioApp));

            $existe = (int) trim(RespaldoMysql::ejecutarSql("SELECT COUNT(*) FROM `{$central}`.EMPRESA_CLIENTE WHERE base_datos = '{$principal}';"));

            if ($existe === 0) {
                $nombre = str_replace("'", "''", Empresa::nombre());
                RespaldoMysql::ejecutarSql(
                    "INSERT INTO `{$central}`.EMPRESA_CLIENTE (nombre, base_datos, plan, periodo, usuarios_extra, estado, vence_en, configurada)"
                    . " VALUES ('{$nombre}', '{$principal}', '{$plan}', 'anual', 0, 'ACTIVA', NULL, 1);"
                );
                $this->info("{$principal} quedó registrada como empresa principal (plan {$plan}, sin vencimiento).");
            }

            $this->copiarContrataciones($central, $principal);
        } catch (\Throwable $e) {
            $this->error('No se pudo preparar la plataforma: ' . $e->getMessage());

            return self::FAILURE;
        }

        ArchivoEntorno::establecer(['MULTIEMPRESA' => 'true', 'DB_CENTRAL_DATABASE' => $central]);
        config(['restaurante.multiempresa.activa' => true]);

        foreach (EmpresaCliente::where('estado', EmpresaCliente::ACTIVA)->get() as $empresa) {
            Inquilino::conEmpresa($empresa, fn () => Inquilino::sincronizarCuentas());
            $this->line("Correos registrados: {$empresa->nombre}");
        }

        $this->call('config:clear');
        $this->newLine();
        $this->info('Plataforma multiempresa lista. Las contrataciones pagadas crean su empresa automáticamente.');

        return self::SUCCESS;
    }

    private function esquemaCentral(string $central, string $usuarioApp): string
    {
        $usuario = str_replace("'", "''", $usuarioApp);

        return <<<SQL
CREATE DATABASE IF NOT EXISTS `{$central}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci;

CREATE TABLE IF NOT EXISTS `{$central}`.EMPRESA_CLIENTE (
    id_empresa INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    base_datos VARCHAR(64) NOT NULL,
    plan VARCHAR(20) NOT NULL,
    periodo VARCHAR(10) NOT NULL,
    usuarios_extra INT NOT NULL DEFAULT 0,
    estado VARCHAR(12) NOT NULL DEFAULT 'CREANDO',
    vence_en DATE NULL,
    configurada TINYINT(1) NOT NULL DEFAULT 0,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT UQ_EMPRESA_CLIENTE_Base UNIQUE (base_datos),
    CONSTRAINT CK_EMPRESA_CLIENTE_Estado CHECK (estado IN ('CREANDO', 'ACTIVA', 'SUSPENDIDA')),
    CONSTRAINT CK_EMPRESA_CLIENTE_Periodo CHECK (periodo IN ('mensual', 'anual')),
    CONSTRAINT CK_EMPRESA_CLIENTE_Extra CHECK (usuarios_extra >= 0)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS `{$central}`.CUENTA_EMPRESA (
    correo VARCHAR(100) NOT NULL PRIMARY KEY,
    id_empresa INT NOT NULL,
    id_empleado INT NOT NULL,

    INDEX IX_CUENTA_EMPRESA_Empresa (id_empresa),
    CONSTRAINT FK_CUENTA_EMPRESA_Empresa FOREIGN KEY (id_empresa) REFERENCES `{$central}`.EMPRESA_CLIENTE (id_empresa)
) ENGINE = InnoDB;

-- Consola de la plataforma: quienes administran todas las empresas (el desarrollador)
CREATE TABLE IF NOT EXISTS `{$central}`.OPERADOR_PLATAFORMA (
    id_operador INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(100) NOT NULL,
    contrasena_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_acceso DATETIME NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT UQ_OPERADOR_PLATAFORMA_Correo UNIQUE (correo)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS `{$central}`.BITACORA_PLATAFORMA (
    id_evento BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_operador INT NULL,
    id_empresa INT NULL,
    accion VARCHAR(40) NOT NULL,
    detalle VARCHAR(500) NOT NULL,
    direccion_ip VARCHAR(45) NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX IX_BITACORA_PLATAFORMA_Empresa (id_empresa, fecha_hora),
    INDEX IX_BITACORA_PLATAFORMA_Fecha (fecha_hora)
) ENGINE = InnoDB;

GRANT SELECT, INSERT, UPDATE, DELETE ON `{$central}`.* TO '{$usuario}'@'localhost';
SQL;
    }

    /** La primera vez, CONTRATACION pasa de la base principal a la central (con sus números de orden). */
    private function copiarContrataciones(string $central, string $principal): void
    {
        $enCentral = (int) trim(RespaldoMysql::ejecutarSql("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$central}' AND TABLE_NAME = 'CONTRATACION';"));

        if ($enCentral === 0) {
            RespaldoMysql::ejecutarSql("CREATE TABLE `{$central}`.CONTRATACION LIKE `{$principal}`.CONTRATACION;"
                . " INSERT INTO `{$central}`.CONTRATACION SELECT * FROM `{$principal}`.CONTRATACION;");
            $this->info('Contrataciones copiadas a la base central.');
        }

        $copiadasAhora = $enCentral === 0;

        $columnas = array_filter(preg_split('/\R/', trim(RespaldoMysql::ejecutarSql(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$central}' AND TABLE_NAME = 'CONTRATACION';"
        ))));

        $agregar = array_filter([
            in_array('tipo', $columnas, true) ? null : "ADD COLUMN tipo VARCHAR(12) NOT NULL DEFAULT 'NUEVA'",
            in_array('id_empresa', $columnas, true) ? null : 'ADD COLUMN id_empresa INT NULL',
            in_array('fecha_aplicacion', $columnas, true) ? null : 'ADD COLUMN fecha_aplicacion DATETIME NULL',
        ]);

        if ($agregar !== []) {
            RespaldoMysql::ejecutarSql("ALTER TABLE `{$central}`.CONTRATACION " . implode(', ', $agregar) . ';'
                . (in_array('id_empresa', $columnas, true) ? '' : " ALTER TABLE `{$central}`.CONTRATACION ADD INDEX IX_CONTRATACION_Empresa (id_empresa);"));
        }

        // Las contrataciones anteriores a la plataforma no crean empresas al conciliar pagos
        if ($copiadasAhora) {
            RespaldoMysql::ejecutarSql("UPDATE `{$central}`.CONTRATACION SET tipo = 'PREVIA' WHERE id_empresa IS NULL;");
        }
    }
}
