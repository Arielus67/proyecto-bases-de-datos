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
            $this->actualizarCentral($central);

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
            $this->ampliarPlanes($central);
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

-- Estado de cada cuenta del personal que no vive en la base del restaurante: bloqueo temporal y
-- último inicio de sesión. Aparte de CUENTA_EMPRESA, que se reescribe al sincronizar los correos.
CREATE TABLE IF NOT EXISTS `{$central}`.CUENTA_ESTADO (
    id_empresa INT NOT NULL,
    id_empleado INT NOT NULL,
    bloqueado_hasta DATETIME NULL,
    motivo_bloqueo VARCHAR(255) NULL,
    ultimo_acceso DATETIME NULL,
    ultima_ip VARCHAR(45) NULL,

    PRIMARY KEY (id_empresa, id_empleado),
    CONSTRAINT FK_CUENTA_ESTADO_Empresa FOREIGN KEY (id_empresa) REFERENCES `{$central}`.EMPRESA_CLIENTE (id_empresa)
) ENGINE = InnoDB;

-- Planes cambiados (o creados) desde la consola. Sin fila para un plan, rige config/planes.php.
-- «datos» guarda el plan completo (JSON); sin él, la fila solo cambia los precios en colones.
CREATE TABLE IF NOT EXISTS `{$central}`.PRECIO_PLAN (
    plan VARCHAR(20) NOT NULL PRIMARY KEY,
    mensual DECIMAL(12, 2) NOT NULL,
    anual DECIMAL(12, 2) NOT NULL,
    usuario_extra DECIMAL(12, 2) NOT NULL,
    datos JSON NULL,
    id_operador INT NULL,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT CK_PRECIO_PLAN_Montos CHECK (mensual > 0 AND anual > 0 AND usuario_extra >= 0)
) ENGINE = InnoDB;

GRANT SELECT, INSERT, UPDATE, DELETE ON `{$central}`.* TO '{$usuario}'@'localhost';
SQL;
    }

    /**
     * Columnas y reglas que se agregaron después de la primera versión del esquema central.
     * Idempotente: solo agrega lo que falta. La bitácora queda de solo lectura con disparadores.
     */
    private function actualizarCentral(string $central): void
    {
        $columnas = fn (string $tabla) => array_map('strtolower', array_filter(preg_split('/\R/', trim(RespaldoMysql::ejecutarSql(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$central}' AND TABLE_NAME = '{$tabla}';"
        )))));

        $faltantes = function (string $tabla, array $definiciones) use ($central, $columnas): void {
            $existentes = $columnas($tabla);
            $agregar = array_filter($definiciones, fn ($sql, $columna) => ! in_array(strtolower($columna), $existentes, true), ARRAY_FILTER_USE_BOTH);

            if ($agregar !== []) {
                RespaldoMysql::ejecutarSql("ALTER TABLE `{$central}`.{$tabla} " . implode(', ', array_map(fn ($sql) => "ADD COLUMN {$sql}", $agregar)) . ';');
            }
        };

        // Restaurantes: desactivar, bloquear por un tiempo y eliminar (lógico) sin perder sus datos
        $faltantes('EMPRESA_CLIENTE', [
            'motivo_estado' => 'motivo_estado VARCHAR(255) NULL',
            'bloqueado_hasta' => 'bloqueado_hasta DATETIME NULL',
            'eliminada_en' => 'eliminada_en DATETIME NULL',
            'usuario_bd' => 'usuario_bd VARCHAR(32) NULL', // usuario de MySQL propio de la empresa (AUD-04)
        ]);
        RespaldoMysql::ejecutarSql(
            "ALTER TABLE `{$central}`.EMPRESA_CLIENTE DROP CHECK CK_EMPRESA_CLIENTE_Estado;"
            . " ALTER TABLE `{$central}`.EMPRESA_CLIENTE ADD CONSTRAINT CK_EMPRESA_CLIENTE_Estado CHECK (estado IN ('CREANDO', 'ACTIVA', 'INACTIVA', 'SUSPENDIDA', 'ELIMINADA'));"
        );

        // Segundo paso obligatorio para los operadores de la consola
        $faltantes('OPERADOR_PLATAFORMA', [
            'dos_pasos_secreto' => 'dos_pasos_secreto TEXT NULL',
            'dos_pasos_paso' => 'dos_pasos_paso BIGINT NULL',
            'dos_pasos_desde' => 'dos_pasos_desde DATETIME NULL',
        ]);

        // Auditoría: entidad afectada y datos antes / después del cambio
        $faltantes('BITACORA_PLATAFORMA', [
            'entidad' => 'entidad VARCHAR(20) NULL',
            'id_entidad' => 'id_entidad VARCHAR(100) NULL',
            'antes' => 'antes TEXT NULL',
            'despues' => 'despues TEXT NULL',
        ]);

        $indices = array_map('strtolower', array_filter(preg_split('/\R/', trim(RespaldoMysql::ejecutarSql(
            "SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '{$central}' AND TABLE_NAME = 'BITACORA_PLATAFORMA';"
        )))));

        if (! in_array('ix_bitacora_plataforma_entidad', $indices, true)) {
            RespaldoMysql::ejecutarSql("ALTER TABLE `{$central}`.BITACORA_PLATAFORMA ADD INDEX IX_BITACORA_PLATAFORMA_Entidad (entidad, id_entidad, fecha_hora);");
        }

        // La bitácora no se modifica ni se borra desde la aplicación
        RespaldoMysql::ejecutarSql(<<<SQL
DROP TRIGGER IF EXISTS `{$central}`.TR_BITACORA_PLATAFORMA_SinCambios;
DROP TRIGGER IF EXISTS `{$central}`.TR_BITACORA_PLATAFORMA_SinBorrar;
CREATE TRIGGER `{$central}`.TR_BITACORA_PLATAFORMA_SinCambios BEFORE UPDATE ON `{$central}`.BITACORA_PLATAFORMA
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitácora de la plataforma es de solo lectura.';
CREATE TRIGGER `{$central}`.TR_BITACORA_PLATAFORMA_SinBorrar BEFORE DELETE ON `{$central}`.BITACORA_PLATAFORMA
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitácora de la plataforma es de solo lectura.';
SQL);
    }

    /**
     * PRECIO_PLAN de antes guardaba solo precios: se le agrega «datos» (el plan completo).
     * Premium bajó a ₡29 000 al mes (₡290 000 al año): si la consola le había fijado otro precio
     * con el editor anterior, se corrige; un plan ya editado con el editor nuevo no se toca.
     */
    private function ampliarPlanes(string $central): void
    {
        $tieneDatos = (int) trim(RespaldoMysql::ejecutarSql(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$central}' AND TABLE_NAME = 'PRECIO_PLAN' AND COLUMN_NAME = 'datos';"
        ));

        if ($tieneDatos === 0) {
            RespaldoMysql::ejecutarSql("ALTER TABLE `{$central}`.PRECIO_PLAN ADD COLUMN datos JSON NULL AFTER usuario_extra;");
        }

        RespaldoMysql::ejecutarSql("UPDATE `{$central}`.PRECIO_PLAN SET mensual = 29000, anual = 290000 WHERE plan = 'premium' AND datos IS NULL AND mensual <> 29000;");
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
            in_array('pasarela', $columnas, true) ? null : "ADD COLUMN pasarela VARCHAR(10) NOT NULL DEFAULT 'ONVO'",
            in_array('idioma', $columnas, true) ? null : "ADD COLUMN idioma CHAR(2) NOT NULL DEFAULT 'es'",
            in_array('pais', $columnas, true) ? null : "ADD COLUMN pais CHAR(2) NOT NULL DEFAULT 'CR'",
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
