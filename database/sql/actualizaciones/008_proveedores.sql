-- =========================================================================
-- Actualización 008
--   Proveedores: a quién se le compra cada insumo.
--
--   PROVEEDOR           Nombre, cédula, persona de contacto, teléfono, correo, dirección,
--                       notas (días de entrega, condiciones) y si sigue activo.
--   INSUMO.id_proveedor Proveedor habitual del insumo (opcional). Un proveedor que abastece
--                       insumos no se puede eliminar: se desactiva.
--   sp_proveedor_*      Insertar, actualizar, eliminar y consultar.
--   Permisos            proveedores.ver / crear / editar / eliminar (el Administrador los recibe).
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;


-- =========================================
-- TABLA PROVEEDOR
-- =========================================

CREATE TABLE PROVEEDOR (
    id_proveedor INT AUTO_INCREMENT PRIMARY KEY,
    nombre_proveedor VARCHAR(100) NOT NULL,
    identificacion VARCHAR(20) NULL,
    nombre_contacto VARCHAR(100) NULL,
    telefono VARCHAR(30) NULL,
    correo VARCHAR(100) NULL,
    direccion VARCHAR(255) NULL,
    notas VARCHAR(255) NULL,
    activo TINYINT NOT NULL DEFAULT 1,
    fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT UQ_PROVEEDOR_Nombre UNIQUE (nombre_proveedor),
    CONSTRAINT UQ_PROVEEDOR_Identificacion UNIQUE (identificacion),
    CONSTRAINT CK_PROVEEDOR_Activo CHECK (activo IN (0, 1)),
    CONSTRAINT CK_PROVEEDOR_Identificacion CHECK (identificacion IS NULL OR identificacion REGEXP '^[0-9A-Z]{9,12}$')
) ENGINE = InnoDB;

ALTER TABLE INSUMO
    ADD COLUMN id_proveedor INT NULL,
    ADD CONSTRAINT FK_INSUMO_PROVEEDOR
        FOREIGN KEY (id_proveedor)
        REFERENCES PROVEEDOR(id_proveedor);


-- =========================================
-- PERMISOS NUEVOS (el rol Administrador los recibe)
-- =========================================

INSERT INTO PERMISO (clave, modulo, descripcion)
VALUES
('proveedores.ver', 'Proveedores', 'Ver proveedores'),
('proveedores.crear', 'Proveedores', 'Crear proveedores'),
('proveedores.editar', 'Proveedores', 'Editar proveedores'),
('proveedores.eliminar', 'Proveedores', 'Eliminar proveedores');

INSERT INTO ROL_PERMISO (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso
FROM ROL r
JOIN PERMISO p ON p.clave IN ('proveedores.ver', 'proveedores.crear', 'proveedores.editar', 'proveedores.eliminar')
WHERE r.nombre_rol = 'Administrador';


DELIMITER $$

-- =========================================
-- PROCEDIMIENTO sp_proveedor_insertar
-- =========================================

CREATE PROCEDURE sp_proveedor_insertar(
    IN p_nombre_proveedor VARCHAR(100),
    IN p_identificacion VARCHAR(20),
    IN p_nombre_contacto VARCHAR(100),
    IN p_telefono VARCHAR(30),
    IN p_correo VARCHAR(100),
    IN p_direccion VARCHAR(255),
    IN p_notas VARCHAR(255),
    IN p_activo TINYINT,
    OUT p_id_proveedor INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un proveedor con ese nombre o esa cédula.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del proveedor no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_proveedor), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del proveedor es obligatorio.';
    END IF;

    START TRANSACTION;

    INSERT INTO PROVEEDOR (nombre_proveedor, identificacion, nombre_contacto, telefono, correo, direccion, notas, activo)
    VALUES (
        TRIM(p_nombre_proveedor),
        NULLIF(UPPER(REPLACE(REPLACE(TRIM(p_identificacion), '-', ''), ' ', '')), ''),
        NULLIF(TRIM(p_nombre_contacto), ''),
        NULLIF(TRIM(p_telefono), ''),
        NULLIF(LOWER(TRIM(p_correo)), ''),
        NULLIF(TRIM(p_direccion), ''),
        NULLIF(TRIM(p_notas), ''),
        COALESCE(p_activo, 1)
    );

    SET p_id_proveedor = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_proveedor_actualizar
-- =========================================

CREATE PROCEDURE sp_proveedor_actualizar(
    IN p_id_proveedor INT,
    IN p_nombre_proveedor VARCHAR(100),
    IN p_identificacion VARCHAR(20),
    IN p_nombre_contacto VARCHAR(100),
    IN p_telefono VARCHAR(30),
    IN p_correo VARCHAR(100),
    IN p_direccion VARCHAR(255),
    IN p_notas VARCHAR(255),
    IN p_activo TINYINT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un proveedor con ese nombre o esa cédula.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del proveedor no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM PROVEEDOR WHERE id_proveedor = p_id_proveedor) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El proveedor no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre_proveedor), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del proveedor es obligatorio.';
    END IF;

    START TRANSACTION;

    UPDATE PROVEEDOR
    SET nombre_proveedor = TRIM(p_nombre_proveedor),
        identificacion = NULLIF(UPPER(REPLACE(REPLACE(TRIM(p_identificacion), '-', ''), ' ', '')), ''),
        nombre_contacto = NULLIF(TRIM(p_nombre_contacto), ''),
        telefono = NULLIF(TRIM(p_telefono), ''),
        correo = NULLIF(LOWER(TRIM(p_correo)), ''),
        direccion = NULLIF(TRIM(p_direccion), ''),
        notas = NULLIF(TRIM(p_notas), ''),
        activo = COALESCE(p_activo, activo)
    WHERE id_proveedor = p_id_proveedor;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_proveedor_eliminar
-- =========================================

CREATE PROCEDURE sp_proveedor_eliminar(IN p_id_proveedor INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el proveedor: abastece insumos. Desactívelo o cambie el proveedor de esos insumos.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM PROVEEDOR WHERE id_proveedor = p_id_proveedor) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El proveedor no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM PROVEEDOR WHERE id_proveedor = p_id_proveedor;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_proveedor_consultar
-- =========================================

CREATE PROCEDURE sp_proveedor_consultar(IN p_id_proveedor INT)
READS SQL DATA
BEGIN
    IF p_id_proveedor IS NOT NULL AND NOT EXISTS (SELECT 1 FROM PROVEEDOR WHERE id_proveedor = p_id_proveedor) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El proveedor no existe.';
    END IF;

    SELECT
        pr.id_proveedor, pr.nombre_proveedor, pr.identificacion, pr.nombre_contacto, pr.telefono,
        pr.correo, pr.direccion, pr.notas, pr.activo, pr.fecha_registro,
        (SELECT COUNT(*) FROM INSUMO i WHERE i.id_proveedor = pr.id_proveedor) AS insumos
    FROM PROVEEDOR pr
    WHERE p_id_proveedor IS NULL OR pr.id_proveedor = p_id_proveedor
    ORDER BY pr.nombre_proveedor;
END$$

DELIMITER ;


-- =========================================
-- PRIVILEGIOS
-- Solo el administrador (rol por defecto de la conexión de la aplicación). EXECUTE sobre
-- los procedimientos ya lo tiene por el GRANT EXECUTE ON {{BASE}}.* del script 2.
-- =========================================

GRANT SELECT, INSERT, UPDATE, DELETE ON {{BASE}}.PROVEEDOR TO rol_administrador;
