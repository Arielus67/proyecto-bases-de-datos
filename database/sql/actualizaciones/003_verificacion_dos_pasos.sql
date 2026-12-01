-- =========================================================================
-- Actualización 003
--   Verificación en dos pasos (TOTP, RFC 6238) para las cuentas de empleados.
--   El secreto se guarda cifrado por la aplicación (APP_KEY); los códigos de
--   respaldo se guardan solo como huella HMAC. ultimo_paso evita reutilizar un
--   código ya aceptado (ataque de repetición).
--
--   Solo rol_administrador (rol por defecto de la conexión de la aplicación, que
--   se usa al iniciar sesión) tiene acceso; mesero, cocinero y cajero no.
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

CREATE TABLE EMPLEADO_DOS_PASOS (
    id_empleado INT PRIMARY KEY,
    secreto VARCHAR(512) NOT NULL,
    codigos_respaldo TEXT NOT NULL,
    ultimo_paso BIGINT NULL,
    activado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_uso DATETIME NULL,
    CONSTRAINT FK_DOS_PASOS_EMPLEADO FOREIGN KEY (id_empleado) REFERENCES EMPLEADO (id_empleado) ON DELETE CASCADE
);

GRANT SELECT, INSERT, UPDATE, DELETE ON {{BASE}}.EMPLEADO_DOS_PASOS TO rol_administrador;
