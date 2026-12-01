-- =========================================================================
-- La Cuchara de Luisón - RestauranteDB
-- Script 2 de 3: PROGRAMACIÓN (vistas, funciones, triggers, procedimientos y roles)
--
--   mysql -u root -p < 2_RestauranteDB_programacion.sql
--
-- Convenciones:
--   * Los parámetros de los procedimientos llevan el prefijo p_ (p_id_mesa, p_nombre...).
--     La aplicación los llama por nombre (App\Support\Sp) y los que omite llegan como NULL:
--     NULL equivale al valor por defecto que tenía el parámetro en SQL Server.
--   * Los errores de negocio se lanzan con SIGNAL SQLSTATE '45000' y un MYSQL_ERRNO
--     de 50000 en adelante; la aplicación muestra MESSAGE_TEXT tal cual al usuario.
--   * Cada procedimiento que escribe abre y confirma su propia transacción. Por eso la
--     aplicación nunca los llama dentro de otra transacción (START TRANSACTION confirmaría
--     la exterior).
-- =========================================================================

USE RestauranteDB;

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

DELIMITER $$


-- =========================================
-- FUNCION fn_tiene_permiso
-- =========================================

CREATE FUNCTION fn_tiene_permiso(p_id_empleado INT, p_clave VARCHAR(60))
RETURNS TINYINT
READS SQL DATA
BEGIN
    RETURN EXISTS (
        SELECT 1
        FROM EMPLEADO e
        INNER JOIN ROL_PERMISO rp ON rp.id_rol = e.id_rol
        INNER JOIN PERMISO p ON p.id_permiso = rp.id_permiso
        WHERE e.id_empleado = p_id_empleado AND e.activo = 1 AND p.clave = p_clave
    );
END$$


-- =========================================
-- FUNCIONES DE CIFRADO DE LA CÉDULA (AES-256-CBC)
-- El resultado guarda el vector de inicialización (16 bytes al azar) seguido del texto
-- cifrado. El modo de cifrado de la sesión se cambia solo durante la llamada.
-- =========================================

CREATE FUNCTION fn_cifrar_cedula(p_cedula VARCHAR(20))
RETURNS VARBINARY(256)
NOT DETERMINISTIC
READS SQL DATA
SQL SECURITY DEFINER
BEGIN
    DECLARE v_modo VARCHAR(30) DEFAULT @@SESSION.block_encryption_mode;
    DECLARE v_iv BINARY(16) DEFAULT RANDOM_BYTES(16);
    DECLARE v_cifrado VARBINARY(256);

    SET SESSION block_encryption_mode = 'aes-256-cbc';
    SET v_cifrado = CONCAT(v_iv, AES_ENCRYPT(p_cedula, (SELECT llave FROM RestauranteDB_seguridad.LLAVE_CIFRADO WHERE id_llave = 1), v_iv));
    SET SESSION block_encryption_mode = v_modo;

    RETURN v_cifrado;
END$$


CREATE FUNCTION fn_descifrar_cedula(p_cifrado VARBINARY(256))
RETURNS VARCHAR(20)
NOT DETERMINISTIC
READS SQL DATA
SQL SECURITY DEFINER
BEGIN
    DECLARE v_modo VARCHAR(30) DEFAULT @@SESSION.block_encryption_mode;
    DECLARE v_texto VARCHAR(20);

    SET SESSION block_encryption_mode = 'aes-256-cbc';
    SET v_texto = CAST(AES_DECRYPT(SUBSTRING(p_cifrado, 17), (SELECT llave FROM RestauranteDB_seguridad.LLAVE_CIFRADO WHERE id_llave = 1), LEFT(p_cifrado, 16)) AS CHAR(20));
    SET SESSION block_encryption_mode = v_modo;

    RETURN v_texto;
END$$


-- =========================================
-- VISTA vw_menu_activo
-- =========================================

CREATE VIEW vw_menu_activo AS
SELECT
    p.id_producto,
    p.nombre_producto,
    p.descripcion,
    p.precio,
    p.foto,
    c.nombre_categoria,
    e.nombre_estacion
FROM PRODUCTO p
INNER JOIN CATEGORIA c ON p.id_categoria = c.id_categoria
INNER JOIN ESTACION e ON p.id_estacion = e.id_estacion
WHERE p.activo = 1$$


-- =========================================
-- VISTA vw_mesas_estado
-- =========================================

CREATE VIEW vw_mesas_estado AS
SELECT
    m.id_mesa,
    m.numero_mesa,
    m.capacidad,
    m.zona,
    m.estado AS estado_mesa,
    p.id_pedido,
    p.fecha_hora AS fecha_pedido,
    p.subtotal
FROM MESA m
LEFT JOIN PEDIDO p ON m.id_mesa = p.id_mesa AND p.estado IN ('ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO')$$


-- =========================================
-- VISTA vw_cola_cocina
-- Líneas que cocina todavía debe preparar, con su ronda y la hora en que se enviaron.
-- La pantalla de cocina se arma con esta vista (antes, con las comandas de MongoDB).
-- =========================================

CREATE VIEW vw_cola_cocina AS
SELECT
    dp.id_pedido,
    ped.estado AS estado_pedido,
    ped.fecha_hora AS fecha_pedido,
    ped.id_mesa,
    m.numero_mesa,
    dp.num_linea,
    dp.id_producto,
    p.nombre_producto,
    dp.cantidad,
    dp.estado_cocina,
    dp.notas,
    dp.ronda,
    e.nombre_estacion,
    dp.fecha_envio,
    dp.fecha_actualizacion
FROM DETALLE_PEDIDO dp
INNER JOIN PRODUCTO p ON dp.id_producto = p.id_producto
INNER JOIN ESTACION e ON p.id_estacion = e.id_estacion
INNER JOIN PEDIDO ped ON dp.id_pedido = ped.id_pedido
INNER JOIN MESA m ON ped.id_mesa = m.id_mesa
WHERE dp.estado_cocina IN ('PENDIENTE', 'PREPARANDO')
  AND ped.estado IN ('ABIERTO', 'EN_PREPARACION')$$


-- =========================================
-- VISTA vw_factura_ticket
-- =========================================

CREATE VIEW vw_factura_ticket AS
SELECT
    f.numero_factura,
    f.fecha_hora,
    m.numero_mesa,
    CONCAT(emp.nombre, ' ', emp.apellido) AS cajero,
    f.subtotal,
    f.descuento,
    f.impuesto_ventas,
    f.servicio,
    f.total,
    f.vuelto,
    f.estado
FROM FACTURA f
INNER JOIN PEDIDO p ON f.id_pedido = p.id_pedido
INNER JOIN MESA m ON p.id_mesa = m.id_mesa
INNER JOIN EMPLEADO emp ON f.id_empleado = emp.id_empleado$$


-- =========================================
-- VISTA vw_cliente
-- Devuelve la cédula descifrada. Solo el rol administrador tiene permiso sobre esta vista.
-- =========================================

CREATE VIEW vw_cliente AS
SELECT
    c.id_cliente,
    fn_descifrar_cedula(c.cedula) AS cedula,
    c.nombre,
    c.apellido,
    c.telefono,
    c.correo
FROM CLIENTE c$$


-- =========================================
-- VISTA vw_permisos_empleado
-- =========================================

CREATE VIEW vw_permisos_empleado AS
SELECT e.id_empleado, p.clave
FROM EMPLEADO e
INNER JOIN ROL_PERMISO rp ON rp.id_rol = e.id_rol
INNER JOIN PERMISO p ON p.id_permiso = rp.id_permiso
WHERE e.activo = 1$$


-- =========================================
-- TRIGGER trg_producto_no_eliminar_vendido
-- Un producto que ya aparece en pedidos no se borra (se perdería el historial).
-- sp_producto_eliminar lo desactiva en su lugar.
-- =========================================

CREATE TRIGGER trg_producto_no_eliminar_vendido
BEFORE DELETE ON PRODUCTO
FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM DETALLE_PEDIDO dp WHERE dp.id_producto = OLD.id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50016,
            MESSAGE_TEXT = 'El producto ya aparece en pedidos: desactívelo en lugar de eliminarlo.';
    END IF;
END$$


-- =========================================
-- TRIGGER trg_factura_no_eliminar
-- =========================================

CREATE TRIGGER trg_factura_no_eliminar
BEFORE DELETE ON FACTURA
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50010,
        MESSAGE_TEXT = 'Las facturas no se eliminan. Anule la factura en su lugar.';
END$$


-- =========================================
-- TRIGGERS trg_pedido_auditoria_*
-- El empleado real llega en las variables de sesión @app_id_empleado y @app_usuario
-- (App\Http\Middleware\IdentificarUsuarioSql); si no están, se usa el de la conexión.
-- =========================================

CREATE TRIGGER trg_pedido_auditoria_insert
AFTER INSERT ON PEDIDO
FOR EACH ROW
BEGIN
    INSERT INTO AUDITORIA_PEDIDO (id_pedido, accion, usuario_bd, id_empleado, estado_nuevo, subtotal_nuevo)
    VALUES (NEW.id_pedido, 'INSERT', LEFT(COALESCE(@app_usuario, USER()), 100), COALESCE(@app_id_empleado, NEW.id_empleado), NEW.estado, NEW.subtotal);
END$$


CREATE TRIGGER trg_pedido_auditoria_update
AFTER UPDATE ON PEDIDO
FOR EACH ROW
BEGIN
    INSERT INTO AUDITORIA_PEDIDO (id_pedido, accion, usuario_bd, id_empleado, estado_anterior, estado_nuevo, subtotal_anterior, subtotal_nuevo)
    VALUES (NEW.id_pedido, 'UPDATE', LEFT(COALESCE(@app_usuario, USER()), 100), COALESCE(@app_id_empleado, NEW.id_empleado), OLD.estado, NEW.estado, OLD.subtotal, NEW.subtotal);
END$$


CREATE TRIGGER trg_pedido_auditoria_delete
AFTER DELETE ON PEDIDO
FOR EACH ROW
BEGIN
    INSERT INTO AUDITORIA_PEDIDO (id_pedido, accion, usuario_bd, id_empleado, estado_anterior, subtotal_anterior)
    VALUES (OLD.id_pedido, 'DELETE', LEFT(COALESCE(@app_usuario, USER()), 100), COALESCE(@app_id_empleado, OLD.id_empleado), OLD.estado, OLD.subtotal);
END$$


-- =========================================
-- TRIGGER trg_pedido_estado_final
-- =========================================

CREATE TRIGGER trg_pedido_estado_final
BEFORE UPDATE ON PEDIDO
FOR EACH ROW
BEGIN
    IF NOT (OLD.estado <=> NEW.estado) THEN
        IF OLD.estado = 'ANULADO' THEN
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50013,
                MESSAGE_TEXT = 'Un pedido anulado no puede cambiar de estado.';
        END IF;

        IF OLD.estado = 'FACTURADO'
           AND (NEW.estado <> 'LISTO'
                OR EXISTS (SELECT 1 FROM FACTURA f WHERE f.id_pedido = NEW.id_pedido AND f.estado = 'COBRADA')) THEN
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50013,
                MESSAGE_TEXT = 'Un pedido facturado solo puede reabrirse si su factura fue anulada.';
        END IF;

        IF NEW.estado = 'FACTURADO'
           AND NOT EXISTS (SELECT 1 FROM FACTURA f WHERE f.id_pedido = NEW.id_pedido AND f.estado = 'COBRADA') THEN
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50014,
                MESSAGE_TEXT = 'No se puede marcar un pedido como facturado sin una factura cobrada.';
        END IF;
    END IF;
END$$


-- =========================================
-- TRIGGERS trg_insumo_stock_*
-- Abren una alerta cuando el stock llega al mínimo y la cierran cuando se repone.
-- =========================================

CREATE TRIGGER trg_insumo_stock_insert
AFTER INSERT ON INSUMO
FOR EACH ROW
BEGIN
    IF NEW.stock_actual <= NEW.stock_minimo THEN
        INSERT INTO ALERTA_STOCK (id_insumo, stock_actual, stock_minimo)
        VALUES (NEW.id_insumo, NEW.stock_actual, NEW.stock_minimo);
    END IF;
END$$


CREATE TRIGGER trg_insumo_stock_update
AFTER UPDATE ON INSUMO
FOR EACH ROW
BEGIN
    IF NOT (OLD.stock_actual <=> NEW.stock_actual) OR NOT (OLD.stock_minimo <=> NEW.stock_minimo) THEN
        IF NEW.stock_actual <= NEW.stock_minimo THEN
            IF NOT EXISTS (SELECT 1 FROM ALERTA_STOCK a WHERE a.id_insumo = NEW.id_insumo AND a.atendida = 0) THEN
                INSERT INTO ALERTA_STOCK (id_insumo, stock_actual, stock_minimo)
                VALUES (NEW.id_insumo, NEW.stock_actual, NEW.stock_minimo);
            END IF;
        ELSE
            UPDATE ALERTA_STOCK
            SET atendida = 1
            WHERE id_insumo = NEW.id_insumo AND atendida = 0;
        END IF;
    END IF;
END$$


-- =========================================
-- TRIGGER trg_factura_inmutable
-- =========================================

CREATE TRIGGER trg_factura_inmutable
BEFORE UPDATE ON FACTURA
FOR EACH ROW
BEGIN
    IF NOT (NEW.numero_factura <=> OLD.numero_factura)
       OR NOT (NEW.id_pedido <=> OLD.id_pedido)
       OR NOT (NEW.id_cliente <=> OLD.id_cliente)
       OR NOT (NEW.id_empleado <=> OLD.id_empleado)
       OR NOT (NEW.id_turno <=> OLD.id_turno)
       OR NOT (NEW.subtotal <=> OLD.subtotal)
       OR NOT (NEW.descuento <=> OLD.descuento)
       OR NOT (NEW.impuesto_ventas <=> OLD.impuesto_ventas)
       OR NOT (NEW.servicio <=> OLD.servicio)
       OR NOT (NEW.total <=> OLD.total)
       OR NOT (NEW.vuelto <=> OLD.vuelto)
       OR (OLD.estado = 'ANULADA' AND NEW.estado <> 'ANULADA') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50011,
            MESSAGE_TEXT = 'Los datos de una factura emitida no se pueden modificar. Solo se permite anularla.';
    END IF;
END$$


-- =========================================
-- TRIGGERS trg_pago_inmutable_*
-- =========================================

CREATE TRIGGER trg_pago_inmutable_update
BEFORE UPDATE ON PAGO
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50012,
        MESSAGE_TEXT = 'Los pagos registrados no se pueden modificar ni eliminar.';
END$$


CREATE TRIGGER trg_pago_inmutable_delete
BEFORE DELETE ON PAGO
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50012,
        MESSAGE_TEXT = 'Los pagos registrados no se pueden modificar ni eliminar.';
END$$


-- =========================================
-- TRIGGERS trg_turno_caja_cerrado_*
-- =========================================

CREATE TRIGGER trg_turno_caja_cerrado_update
BEFORE UPDATE ON TURNO_CAJA
FOR EACH ROW
BEGIN
    IF OLD.fecha_cierre IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50015,
            MESSAGE_TEXT = 'El turno ya está cerrado y no puede modificarse ni eliminarse.';
    END IF;
END$$


CREATE TRIGGER trg_turno_caja_cerrado_delete
BEFORE DELETE ON TURNO_CAJA
FOR EACH ROW
BEGIN
    IF OLD.fecha_cierre IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50015,
            MESSAGE_TEXT = 'El turno ya está cerrado y no puede modificarse ni eliminarse.';
    END IF;
END$$


-- =========================================
-- PROCEDIMIENTO sp_rol_reemplazar_permisos
-- Uso interno de sp_rol_insertar / sp_rol_actualizar: corre dentro de la transacción
-- que ellos abren, por eso no abre la suya.
-- =========================================

CREATE PROCEDURE sp_rol_reemplazar_permisos(
    IN p_id_rol INT,
    IN p_permisos LONGTEXT
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_desconocido VARCHAR(60);

    IF COALESCE(JSON_VALID(p_permisos), 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50104, MESSAGE_TEXT = 'La lista de permisos no tiene un formato válido.';
    END IF;

    IF JSON_TYPE(p_permisos) <> 'ARRAY' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50104, MESSAGE_TEXT = 'La lista de permisos no tiene un formato válido.';
    END IF;

    SET v_desconocido = (
        SELECT TRIM(jt.clave)
        FROM JSON_TABLE(p_permisos, '$[*]' COLUMNS (clave VARCHAR(60) COLLATE utf8mb4_0900_as_ci PATH '$' NULL ON ERROR)) jt
        WHERE NOT EXISTS (SELECT 1 FROM PERMISO p WHERE p.clave = TRIM(jt.clave))
        LIMIT 1
    );

    IF v_desconocido IS NOT NULL THEN
        SET @mensaje_error = CONCAT('El permiso ', v_desconocido, ' no existe.');
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50104, MESSAGE_TEXT = @mensaje_error;
    END IF;

    DELETE FROM ROL_PERMISO WHERE id_rol = p_id_rol;

    INSERT INTO ROL_PERMISO (id_rol, id_permiso)
    SELECT DISTINCT p_id_rol, p.id_permiso
    FROM PERMISO p
    INNER JOIN JSON_TABLE(p_permisos, '$[*]' COLUMNS (clave VARCHAR(60) COLLATE utf8mb4_0900_as_ci PATH '$' NULL ON ERROR)) jt
        ON p.clave = TRIM(jt.clave);

    IF NOT EXISTS (SELECT 1 FROM EMPLEADO e WHERE fn_tiene_permiso(e.id_empleado, 'roles.editar') = 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50105, MESSAGE_TEXT = 'Debe quedar al menos un empleado activo con permiso para editar roles.';
    END IF;
END$$


-- =========================================
-- PROCEDIMIENTO sp_rol_insertar
-- =========================================

CREATE PROCEDURE sp_rol_insertar(
    IN p_nombre_rol VARCHAR(50),
    IN p_permisos LONGTEXT,
    OUT p_id_rol INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un rol con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_rol), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del rol es obligatorio.';
    END IF;

    START TRANSACTION;

    INSERT INTO ROL (nombre_rol) VALUES (TRIM(p_nombre_rol));

    SET p_id_rol = LAST_INSERT_ID();

    CALL sp_rol_reemplazar_permisos(p_id_rol, COALESCE(p_permisos, '[]'));

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_rol_actualizar
-- p_permisos NULL deja los permisos como estaban.
-- =========================================

CREATE PROCEDURE sp_rol_actualizar(
    IN p_id_rol INT,
    IN p_nombre_rol VARCHAR(50),
    IN p_permisos LONGTEXT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un rol con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM ROL WHERE id_rol = p_id_rol) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El rol no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre_rol), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del rol es obligatorio.';
    END IF;

    START TRANSACTION;

    UPDATE ROL SET nombre_rol = TRIM(p_nombre_rol) WHERE id_rol = p_id_rol;

    IF p_permisos IS NOT NULL THEN
        CALL sp_rol_reemplazar_permisos(p_id_rol, p_permisos);
    END IF;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_rol_eliminar
-- =========================================

CREATE PROCEDURE sp_rol_eliminar(IN p_id_rol INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el rol: tiene empleados asociados.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM ROL WHERE id_rol = p_id_rol) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El rol no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM ROL WHERE id_rol = p_id_rol;

    IF NOT EXISTS (SELECT 1 FROM EMPLEADO e WHERE fn_tiene_permiso(e.id_empleado, 'roles.editar') = 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50105, MESSAGE_TEXT = 'Debe quedar al menos un empleado activo con permiso para editar roles.';
    END IF;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_rol_consultar
-- =========================================

CREATE PROCEDURE sp_rol_consultar(IN p_id_rol INT)
READS SQL DATA
BEGIN
    IF p_id_rol IS NOT NULL AND NOT EXISTS (SELECT 1 FROM ROL WHERE id_rol = p_id_rol) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El rol no existe.';
    END IF;

    SELECT r.id_rol, r.nombre_rol, p.clave AS permiso
    FROM ROL r
    LEFT JOIN ROL_PERMISO rp ON rp.id_rol = r.id_rol
    LEFT JOIN PERMISO p ON p.id_permiso = rp.id_permiso
    WHERE p_id_rol IS NULL OR r.id_rol = p_id_rol
    ORDER BY r.nombre_rol, p.clave;
END$$


-- =========================================
-- PROCEDIMIENTO sp_estacion_insertar
-- =========================================

CREATE PROCEDURE sp_estacion_insertar(
    IN p_nombre_estacion VARCHAR(50),
    OUT p_id_estacion INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe una estación con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la estación no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_estacion), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre de la estación es obligatorio.';
    END IF;

    START TRANSACTION;

    INSERT INTO ESTACION (nombre_estacion) VALUES (TRIM(p_nombre_estacion));

    SET p_id_estacion = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_estacion_actualizar
-- =========================================

CREATE PROCEDURE sp_estacion_actualizar(
    IN p_id_estacion INT,
    IN p_nombre_estacion VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe una estación con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la estación no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La estación no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre_estacion), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre de la estación es obligatorio.';
    END IF;

    START TRANSACTION;

    UPDATE ESTACION SET nombre_estacion = TRIM(p_nombre_estacion) WHERE id_estacion = p_id_estacion;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_estacion_eliminar
-- =========================================

CREATE PROCEDURE sp_estacion_eliminar(IN p_id_estacion INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar la estación: tiene productos o cocineros asociados.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La estación no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM ESTACION WHERE id_estacion = p_id_estacion;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_estacion_consultar
-- =========================================

CREATE PROCEDURE sp_estacion_consultar(IN p_id_estacion INT)
READS SQL DATA
BEGIN
    IF p_id_estacion IS NOT NULL AND NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La estación no existe.';
    END IF;

    SELECT id_estacion, nombre_estacion
    FROM ESTACION
    WHERE p_id_estacion IS NULL OR id_estacion = p_id_estacion
    ORDER BY nombre_estacion;
END$$


-- =========================================
-- PROCEDIMIENTO sp_categoria_insertar
-- =========================================

CREATE PROCEDURE sp_categoria_insertar(
    IN p_nombre_categoria VARCHAR(50),
    IN p_descripcion VARCHAR(200),
    OUT p_id_categoria INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe una categoría con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la categoría no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_categoria), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre de la categoría es obligatorio.';
    END IF;

    START TRANSACTION;

    INSERT INTO CATEGORIA (nombre_categoria, descripcion)
    VALUES (TRIM(p_nombre_categoria), NULLIF(TRIM(p_descripcion), ''));

    SET p_id_categoria = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_categoria_actualizar
-- =========================================

CREATE PROCEDURE sp_categoria_actualizar(
    IN p_id_categoria INT,
    IN p_nombre_categoria VARCHAR(50),
    IN p_descripcion VARCHAR(200)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe una categoría con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la categoría no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM CATEGORIA WHERE id_categoria = p_id_categoria) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La categoría no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre_categoria), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre de la categoría es obligatorio.';
    END IF;

    START TRANSACTION;

    UPDATE CATEGORIA
    SET nombre_categoria = TRIM(p_nombre_categoria),
        descripcion = NULLIF(TRIM(p_descripcion), '')
    WHERE id_categoria = p_id_categoria;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_categoria_eliminar
-- =========================================

CREATE PROCEDURE sp_categoria_eliminar(IN p_id_categoria INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar la categoría: tiene productos asociados.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM CATEGORIA WHERE id_categoria = p_id_categoria) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La categoría no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM CATEGORIA WHERE id_categoria = p_id_categoria;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_categoria_consultar
-- =========================================

CREATE PROCEDURE sp_categoria_consultar(IN p_id_categoria INT)
READS SQL DATA
BEGIN
    IF p_id_categoria IS NOT NULL AND NOT EXISTS (SELECT 1 FROM CATEGORIA WHERE id_categoria = p_id_categoria) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La categoría no existe.';
    END IF;

    SELECT id_categoria, nombre_categoria, descripcion
    FROM CATEGORIA
    WHERE p_id_categoria IS NULL OR id_categoria = p_id_categoria
    ORDER BY nombre_categoria;
END$$


-- =========================================
-- PROCEDIMIENTO sp_metodo_pago_insertar
-- =========================================

CREATE PROCEDURE sp_metodo_pago_insertar(
    IN p_nombre_metodo VARCHAR(50),
    OUT p_id_metodo_pago INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un método de pago con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del método de pago no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_metodo), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del método de pago es obligatorio.';
    END IF;

    START TRANSACTION;

    INSERT INTO METODO_PAGO (nombre_metodo) VALUES (TRIM(p_nombre_metodo));

    SET p_id_metodo_pago = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_metodo_pago_actualizar
-- =========================================

CREATE PROCEDURE sp_metodo_pago_actualizar(
    IN p_id_metodo_pago INT,
    IN p_nombre_metodo VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un método de pago con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del método de pago no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM METODO_PAGO WHERE id_metodo_pago = p_id_metodo_pago) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El método de pago no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre_metodo), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del método de pago es obligatorio.';
    END IF;

    START TRANSACTION;

    UPDATE METODO_PAGO SET nombre_metodo = TRIM(p_nombre_metodo) WHERE id_metodo_pago = p_id_metodo_pago;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_metodo_pago_eliminar
-- =========================================

CREATE PROCEDURE sp_metodo_pago_eliminar(IN p_id_metodo_pago INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el método de pago: tiene pagos asociados.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM METODO_PAGO WHERE id_metodo_pago = p_id_metodo_pago) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El método de pago no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM METODO_PAGO WHERE id_metodo_pago = p_id_metodo_pago;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_metodo_pago_consultar
-- =========================================

CREATE PROCEDURE sp_metodo_pago_consultar(IN p_id_metodo_pago INT)
READS SQL DATA
BEGIN
    IF p_id_metodo_pago IS NOT NULL AND NOT EXISTS (SELECT 1 FROM METODO_PAGO WHERE id_metodo_pago = p_id_metodo_pago) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El método de pago no existe.';
    END IF;

    SELECT id_metodo_pago, nombre_metodo
    FROM METODO_PAGO
    WHERE p_id_metodo_pago IS NULL OR id_metodo_pago = p_id_metodo_pago
    ORDER BY nombre_metodo;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesa_insertar
-- =========================================

CREATE PROCEDURE sp_mesa_insertar(
    IN p_numero_mesa INT,
    IN p_capacidad INT,
    IN p_zona VARCHAR(50),
    IN p_estado VARCHAR(20),
    OUT p_id_mesa INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_estado VARCHAR(20) DEFAULT COALESCE(NULLIF(TRIM(p_estado), ''), 'DISPONIBLE');

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe una mesa con ese número.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la mesa no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_numero_mesa IS NULL OR p_numero_mesa < 1 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El número de mesa debe ser mayor que cero.';
    END IF;
    IF p_capacidad IS NULL OR p_capacidad < 1 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La capacidad debe ser mayor que cero.';
    END IF;
    IF NULLIF(TRIM(p_zona), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La zona de la mesa es obligatoria.';
    END IF;
    IF v_estado NOT IN ('DISPONIBLE', 'OCUPADA', 'RESERVADA', 'MANTENIMIENTO') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Estado de mesa no válido.';
    END IF;

    START TRANSACTION;

    INSERT INTO MESA (numero_mesa, capacidad, zona, estado)
    VALUES (p_numero_mesa, p_capacidad, TRIM(p_zona), v_estado);

    SET p_id_mesa = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesa_actualizar
-- =========================================

CREATE PROCEDURE sp_mesa_actualizar(
    IN p_id_mesa INT,
    IN p_numero_mesa INT,
    IN p_capacidad INT,
    IN p_zona VARCHAR(50),
    IN p_estado VARCHAR(20)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_estado VARCHAR(20) DEFAULT COALESCE(NULLIF(TRIM(p_estado), ''), 'DISPONIBLE');

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe una mesa con ese número.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la mesa no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM MESA WHERE id_mesa = p_id_mesa) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La mesa no existe.';
    END IF;
    IF p_numero_mesa IS NULL OR p_numero_mesa < 1 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El número de mesa debe ser mayor que cero.';
    END IF;
    IF p_capacidad IS NULL OR p_capacidad < 1 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La capacidad debe ser mayor que cero.';
    END IF;
    IF NULLIF(TRIM(p_zona), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La zona de la mesa es obligatoria.';
    END IF;
    IF v_estado NOT IN ('DISPONIBLE', 'OCUPADA', 'RESERVADA', 'MANTENIMIENTO') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Estado de mesa no válido.';
    END IF;

    START TRANSACTION;

    UPDATE MESA
    SET numero_mesa = p_numero_mesa,
        capacidad = p_capacidad,
        zona = TRIM(p_zona),
        estado = v_estado
    WHERE id_mesa = p_id_mesa;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesa_eliminar
-- =========================================

CREATE PROCEDURE sp_mesa_eliminar(IN p_id_mesa INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar la mesa: tiene pedidos asociados. Puede ponerla en mantenimiento.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM MESA WHERE id_mesa = p_id_mesa) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La mesa no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM MESA WHERE id_mesa = p_id_mesa;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesa_consultar
-- =========================================

CREATE PROCEDURE sp_mesa_consultar(IN p_id_mesa INT)
READS SQL DATA
BEGIN
    IF p_id_mesa IS NOT NULL AND NOT EXISTS (SELECT 1 FROM MESA WHERE id_mesa = p_id_mesa) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La mesa no existe.';
    END IF;

    SELECT id_mesa, numero_mesa, capacidad, zona, estado
    FROM MESA
    WHERE p_id_mesa IS NULL OR id_mesa = p_id_mesa
    ORDER BY numero_mesa;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cliente_insertar
-- La cédula se normaliza (sin guiones ni espacios) antes de cifrarla y de calcular su huella.
-- =========================================

CREATE PROCEDURE sp_cliente_insertar(
    IN p_cedula VARCHAR(20),
    IN p_nombre VARCHAR(50),
    IN p_apellido VARCHAR(50),
    IN p_telefono VARCHAR(20),
    IN p_correo VARCHAR(100),
    OUT p_id_cliente INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_cedula VARCHAR(20) DEFAULT REPLACE(REPLACE(TRIM(p_cedula), '-', ''), ' ', '');

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un cliente con esa cédula.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del cliente no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(v_cedula, '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La cédula del cliente es obligatoria.';
    END IF;
    IF v_cedula REGEXP '[^0-9A-Za-z]' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La cédula solo puede tener números y letras.';
    END IF;
    IF NULLIF(TRIM(p_nombre), '') IS NULL OR NULLIF(TRIM(p_apellido), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Nombre y apellido del cliente son obligatorios.';
    END IF;

    START TRANSACTION;

    INSERT INTO CLIENTE (cedula, cedula_hash, nombre, apellido, telefono, correo)
    VALUES (
        fn_cifrar_cedula(v_cedula),
        UNHEX(SHA2(UPPER(v_cedula), 256)),
        TRIM(p_nombre),
        TRIM(p_apellido),
        NULLIF(TRIM(p_telefono), ''),
        NULLIF(TRIM(p_correo), '')
    );

    SET p_id_cliente = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cliente_actualizar
-- =========================================

CREATE PROCEDURE sp_cliente_actualizar(
    IN p_id_cliente INT,
    IN p_cedula VARCHAR(20),
    IN p_nombre VARCHAR(50),
    IN p_apellido VARCHAR(50),
    IN p_telefono VARCHAR(20),
    IN p_correo VARCHAR(100)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_cedula VARCHAR(20) DEFAULT REPLACE(REPLACE(TRIM(p_cedula), '-', ''), ' ', '');

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un cliente con esa cédula.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del cliente no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cliente no existe.';
    END IF;
    IF NULLIF(v_cedula, '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La cédula del cliente es obligatoria.';
    END IF;
    IF v_cedula REGEXP '[^0-9A-Za-z]' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La cédula solo puede tener números y letras.';
    END IF;
    IF NULLIF(TRIM(p_nombre), '') IS NULL OR NULLIF(TRIM(p_apellido), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Nombre y apellido del cliente son obligatorios.';
    END IF;

    START TRANSACTION;

    UPDATE CLIENTE
    SET cedula = fn_cifrar_cedula(v_cedula),
        cedula_hash = UNHEX(SHA2(UPPER(v_cedula), 256)),
        nombre = TRIM(p_nombre),
        apellido = TRIM(p_apellido),
        telefono = NULLIF(TRIM(p_telefono), ''),
        correo = NULLIF(TRIM(p_correo), '')
    WHERE id_cliente = p_id_cliente;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cliente_eliminar
-- =========================================

CREATE PROCEDURE sp_cliente_eliminar(IN p_id_cliente INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el cliente: tiene facturas asociadas.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cliente no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM CLIENTE WHERE id_cliente = p_id_cliente;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cliente_consultar
-- La cédula se devuelve descifrada (vw_cliente).
-- =========================================

CREATE PROCEDURE sp_cliente_consultar(IN p_id_cliente INT)
READS SQL DATA
BEGIN
    IF p_id_cliente IS NOT NULL AND NOT EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cliente no existe.';
    END IF;

    SELECT id_cliente, cedula, nombre, apellido, telefono, correo
    FROM vw_cliente
    WHERE p_id_cliente IS NULL OR id_cliente = p_id_cliente
    ORDER BY apellido, nombre;
END$$


-- =========================================
-- PROCEDIMIENTO sp_producto_insertar
-- =========================================

CREATE PROCEDURE sp_producto_insertar(
    IN p_nombre_producto VARCHAR(100),
    IN p_descripcion VARCHAR(255),
    IN p_precio DECIMAL(10,2),
    IN p_id_categoria INT,
    IN p_id_estacion INT,
    IN p_activo TINYINT,
    IN p_foto VARCHAR(255),
    OUT p_id_producto INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un producto con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del producto no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_producto), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del producto es obligatorio.';
    END IF;
    IF p_precio IS NULL OR p_precio < 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El precio no puede ser negativo.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM CATEGORIA WHERE id_categoria = p_id_categoria) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La categoría indicada no existe.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La estación indicada no existe.';
    END IF;

    START TRANSACTION;

    INSERT INTO PRODUCTO (nombre_producto, descripcion, precio, id_categoria, id_estacion, activo, foto)
    VALUES (TRIM(p_nombre_producto), NULLIF(TRIM(p_descripcion), ''), p_precio, p_id_categoria, p_id_estacion,
            COALESCE(p_activo, 1), NULLIF(TRIM(p_foto), ''));

    SET p_id_producto = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_producto_actualizar
-- =========================================

CREATE PROCEDURE sp_producto_actualizar(
    IN p_id_producto INT,
    IN p_nombre_producto VARCHAR(100),
    IN p_descripcion VARCHAR(255),
    IN p_precio DECIMAL(10,2),
    IN p_id_categoria INT,
    IN p_id_estacion INT,
    IN p_activo TINYINT,
    IN p_foto VARCHAR(255)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un producto con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del producto no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM PRODUCTO WHERE id_producto = p_id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El producto no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre_producto), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El nombre del producto es obligatorio.';
    END IF;
    IF p_precio IS NULL OR p_precio < 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El precio no puede ser negativo.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM CATEGORIA WHERE id_categoria = p_id_categoria) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La categoría indicada no existe.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La estación indicada no existe.';
    END IF;

    START TRANSACTION;

    UPDATE PRODUCTO
    SET nombre_producto = TRIM(p_nombre_producto),
        descripcion = NULLIF(TRIM(p_descripcion), ''),
        precio = p_precio,
        id_categoria = p_id_categoria,
        id_estacion = p_id_estacion,
        activo = COALESCE(p_activo, 1),
        foto = NULLIF(TRIM(p_foto), '')
    WHERE id_producto = p_id_producto;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_producto_eliminar
-- Baja lógica: si el producto ya aparece en pedidos se desactiva (p_desactivado = 1);
-- si nunca se vendió se borra de verdad (p_desactivado = 0).
-- =========================================

CREATE PROCEDURE sp_producto_eliminar(
    IN p_id_producto INT,
    OUT p_desactivado TINYINT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el producto: tiene registros relacionados.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM PRODUCTO WHERE id_producto = p_id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El producto no existe.';
    END IF;

    START TRANSACTION;

    IF EXISTS (SELECT 1 FROM DETALLE_PEDIDO WHERE id_producto = p_id_producto AND estado_cocina IN ('PENDIENTE', 'PREPARANDO') FOR UPDATE) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50016, MESSAGE_TEXT = 'No se puede dar de baja un producto que cocina todavía está preparando.';
    END IF;

    IF EXISTS (SELECT 1 FROM DETALLE_PEDIDO WHERE id_producto = p_id_producto) THEN
        UPDATE PRODUCTO SET activo = 0 WHERE id_producto = p_id_producto;
        SET p_desactivado = 1;
    ELSE
        DELETE FROM PRODUCTO WHERE id_producto = p_id_producto;
        SET p_desactivado = 0;
    END IF;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_producto_consultar
-- =========================================

CREATE PROCEDURE sp_producto_consultar(IN p_id_producto INT)
READS SQL DATA
BEGIN
    IF p_id_producto IS NOT NULL AND NOT EXISTS (SELECT 1 FROM PRODUCTO WHERE id_producto = p_id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El producto no existe.';
    END IF;

    SELECT id_producto, nombre_producto, descripcion, precio, id_categoria, id_estacion, activo, foto
    FROM PRODUCTO
    WHERE p_id_producto IS NULL OR id_producto = p_id_producto
    ORDER BY nombre_producto;
END$$


-- =========================================
-- PROCEDIMIENTO sp_insumo_insertar
-- =========================================

CREATE PROCEDURE sp_insumo_insertar(
    IN p_nombre_insumo VARCHAR(100),
    IN p_unidad_medida VARCHAR(20),
    IN p_stock_actual DECIMAL(10,2),
    IN p_stock_minimo DECIMAL(10,2),
    IN p_costo_unitario DECIMAL(10,2),
    OUT p_id_insumo INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un insumo con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del insumo no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_insumo), '') IS NULL OR NULLIF(TRIM(p_unidad_medida), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Nombre y unidad de medida del insumo son obligatorios.';
    END IF;
    IF p_stock_actual IS NULL OR p_stock_actual < 0 OR p_stock_minimo IS NULL OR p_stock_minimo < 0
       OR p_costo_unitario IS NULL OR p_costo_unitario < 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Stock y costo no pueden ser negativos.';
    END IF;

    START TRANSACTION;

    INSERT INTO INSUMO (nombre_insumo, unidad_medida, stock_actual, stock_minimo, costo_unitario)
    VALUES (TRIM(p_nombre_insumo), TRIM(p_unidad_medida), p_stock_actual, p_stock_minimo, p_costo_unitario);

    SET p_id_insumo = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_insumo_actualizar
-- =========================================

CREATE PROCEDURE sp_insumo_actualizar(
    IN p_id_insumo INT,
    IN p_nombre_insumo VARCHAR(100),
    IN p_unidad_medida VARCHAR(20),
    IN p_stock_actual DECIMAL(10,2),
    IN p_stock_minimo DECIMAL(10,2),
    IN p_costo_unitario DECIMAL(10,2)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un insumo con ese nombre.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del insumo no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM INSUMO WHERE id_insumo = p_id_insumo) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El insumo no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre_insumo), '') IS NULL OR NULLIF(TRIM(p_unidad_medida), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Nombre y unidad de medida del insumo son obligatorios.';
    END IF;
    IF p_stock_actual IS NULL OR p_stock_actual < 0 OR p_stock_minimo IS NULL OR p_stock_minimo < 0
       OR p_costo_unitario IS NULL OR p_costo_unitario < 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Stock y costo no pueden ser negativos.';
    END IF;

    START TRANSACTION;

    UPDATE INSUMO
    SET nombre_insumo = TRIM(p_nombre_insumo),
        unidad_medida = TRIM(p_unidad_medida),
        stock_actual = p_stock_actual,
        stock_minimo = p_stock_minimo,
        costo_unitario = p_costo_unitario
    WHERE id_insumo = p_id_insumo;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_insumo_eliminar
-- =========================================

CREATE PROCEDURE sp_insumo_eliminar(IN p_id_insumo INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el insumo: se usa en recetas o tiene alertas de stock.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM INSUMO WHERE id_insumo = p_id_insumo) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El insumo no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM INSUMO WHERE id_insumo = p_id_insumo;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_insumo_consultar
-- =========================================

CREATE PROCEDURE sp_insumo_consultar(IN p_id_insumo INT)
READS SQL DATA
BEGIN
    IF p_id_insumo IS NOT NULL AND NOT EXISTS (SELECT 1 FROM INSUMO WHERE id_insumo = p_id_insumo) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El insumo no existe.';
    END IF;

    SELECT id_insumo, nombre_insumo, unidad_medida, stock_actual, stock_minimo, costo_unitario
    FROM INSUMO
    WHERE p_id_insumo IS NULL OR id_insumo = p_id_insumo
    ORDER BY nombre_insumo;
END$$


-- =========================================
-- PROCEDIMIENTO sp_receta_insertar
-- =========================================

CREATE PROCEDURE sp_receta_insertar(
    IN p_id_producto INT,
    IN p_id_insumo INT,
    IN p_cantidad DECIMAL(10,2)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ese insumo ya está en la receta del producto.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la receta no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_cantidad IS NULL OR p_cantidad <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La cantidad de la receta debe ser mayor que cero.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM PRODUCTO WHERE id_producto = p_id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El producto indicado no existe.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INSUMO WHERE id_insumo = p_id_insumo) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El insumo indicado no existe.';
    END IF;

    START TRANSACTION;

    INSERT INTO RECETA (id_producto, id_insumo, cantidad) VALUES (p_id_producto, p_id_insumo, p_cantidad);

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_receta_actualizar
-- =========================================

CREATE PROCEDURE sp_receta_actualizar(
    IN p_id_producto INT,
    IN p_id_insumo INT,
    IN p_cantidad DECIMAL(10,2)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la receta no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM RECETA WHERE id_producto = p_id_producto AND id_insumo = p_id_insumo) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La línea de receta no existe.';
    END IF;
    IF p_cantidad IS NULL OR p_cantidad <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La cantidad de la receta debe ser mayor que cero.';
    END IF;

    START TRANSACTION;

    UPDATE RECETA SET cantidad = p_cantidad WHERE id_producto = p_id_producto AND id_insumo = p_id_insumo;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_receta_eliminar
-- p_id_insumo NULL borra la receta completa del producto.
-- =========================================

CREATE PROCEDURE sp_receta_eliminar(
    IN p_id_producto INT,
    IN p_id_insumo INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_id_insumo IS NOT NULL AND NOT EXISTS (SELECT 1 FROM RECETA WHERE id_producto = p_id_producto AND id_insumo = p_id_insumo) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'La línea de receta indicada no existe.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM PRODUCTO WHERE id_producto = p_id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El producto indicado no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM RECETA
    WHERE id_producto = p_id_producto AND (p_id_insumo IS NULL OR id_insumo = p_id_insumo);

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_receta_reemplazar
-- Reemplaza la receta completa de un producto en una sola transacción.
-- p_json_lineas: [{"id_insumo": 1, "cantidad": 0.25}, ...]
-- =========================================

CREATE PROCEDURE sp_receta_reemplazar(
    IN p_id_producto INT,
    IN p_json_lineas LONGTEXT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Hay insumos repetidos en la receta.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos de la receta no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM PRODUCTO WHERE id_producto = p_id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El producto indicado no existe.';
    END IF;
    IF COALESCE(JSON_VALID(p_json_lineas), 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50041, MESSAGE_TEXT = 'Las líneas de la receta no tienen un formato válido.';
    END IF;
    IF JSON_TYPE(p_json_lineas) <> 'ARRAY' OR JSON_LENGTH(p_json_lineas) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50042, MESSAGE_TEXT = 'La receta debe tener al menos un insumo.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM JSON_TABLE(p_json_lineas, '$[*]' COLUMNS (
            id_insumo INT PATH '$.id_insumo' NULL ON ERROR,
            cantidad DECIMAL(10,2) PATH '$.cantidad' NULL ON ERROR)) jt
        WHERE jt.cantidad IS NULL OR jt.cantidad <= 0
    ) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La cantidad de la receta debe ser mayor que cero.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM JSON_TABLE(p_json_lineas, '$[*]' COLUMNS (id_insumo INT PATH '$.id_insumo' NULL ON ERROR)) jt
        WHERE NOT EXISTS (SELECT 1 FROM INSUMO i WHERE i.id_insumo = jt.id_insumo)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El insumo indicado no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM RECETA WHERE id_producto = p_id_producto;

    INSERT INTO RECETA (id_producto, id_insumo, cantidad)
    SELECT p_id_producto, jt.id_insumo, jt.cantidad
    FROM JSON_TABLE(p_json_lineas, '$[*]' COLUMNS (
        id_insumo INT PATH '$.id_insumo' NULL ON ERROR,
        cantidad DECIMAL(10,2) PATH '$.cantidad' NULL ON ERROR)) jt;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_receta_consultar
-- =========================================

CREATE PROCEDURE sp_receta_consultar(IN p_id_producto INT)
READS SQL DATA
BEGIN
    IF p_id_producto IS NOT NULL AND NOT EXISTS (SELECT 1 FROM PRODUCTO WHERE id_producto = p_id_producto) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El producto indicado no existe.';
    END IF;

    SELECT r.id_producto, p.nombre_producto, r.id_insumo, i.nombre_insumo, i.unidad_medida, r.cantidad
    FROM RECETA r
    INNER JOIN PRODUCTO p ON p.id_producto = r.id_producto
    INNER JOIN INSUMO i ON i.id_insumo = r.id_insumo
    WHERE p_id_producto IS NULL OR r.id_producto = p_id_producto
    ORDER BY p.nombre_producto, i.nombre_insumo;
END$$


-- =========================================
-- PROCEDIMIENTO sp_empleado_guardar_puesto
-- Uso interno de sp_empleado_insertar / sp_empleado_actualizar (corre dentro de su
-- transacción). Deja al empleado en la subclase que indica p_puesto (MESERO, COCINERO,
-- CAJERO o NULL = ninguna). La especialización es disjunta: se quita la anterior.
-- =========================================

CREATE PROCEDURE sp_empleado_guardar_puesto(
    IN p_id_empleado INT,
    IN p_puesto VARCHAR(20),
    IN p_zona_asignada VARCHAR(50),
    IN p_id_estacion INT,
    IN p_especialidad VARCHAR(50),
    IN p_codigo_caja VARCHAR(20)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_puesto VARCHAR(20) DEFAULT UPPER(NULLIF(TRIM(p_puesto), ''));

    IF v_puesto IS NOT NULL AND v_puesto NOT IN ('MESERO', 'COCINERO', 'CAJERO') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El puesto debe ser MESERO, COCINERO o CAJERO.';
    END IF;

    IF v_puesto = 'MESERO' AND NULLIF(TRIM(p_zona_asignada), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La zona asignada del mesero es obligatoria.';
    END IF;
    IF v_puesto = 'COCINERO' AND NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La estación indicada no existe.';
    END IF;
    IF v_puesto = 'COCINERO' AND NULLIF(TRIM(p_especialidad), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La especialidad del cocinero es obligatoria.';
    END IF;
    IF v_puesto = 'CAJERO' AND NULLIF(TRIM(p_codigo_caja), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El código de caja es obligatorio.';
    END IF;

    -- Un cajero con turno abierto no puede dejar de serlo: la caja quedaría sin responsable
    IF NOT (v_puesto <=> 'CAJERO')
       AND EXISTS (SELECT 1 FROM TURNO_CAJA WHERE id_empleado = p_id_empleado AND fecha_cierre IS NULL FOR UPDATE) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50107, MESSAGE_TEXT = 'El cajero tiene un turno de caja abierto. Ciérrelo antes de quitarle el puesto.';
    END IF;

    IF NOT (v_puesto <=> 'MESERO') THEN
        DELETE FROM MESERO WHERE id_empleado = p_id_empleado;
    END IF;
    IF NOT (v_puesto <=> 'COCINERO') THEN
        DELETE FROM COCINERO WHERE id_empleado = p_id_empleado;
    END IF;
    IF NOT (v_puesto <=> 'CAJERO') THEN
        DELETE FROM CAJERO WHERE id_empleado = p_id_empleado;
    END IF;

    IF v_puesto = 'MESERO' THEN
        INSERT INTO MESERO (id_empleado, zona_asignada)
        VALUES (p_id_empleado, TRIM(p_zona_asignada))
        ON DUPLICATE KEY UPDATE zona_asignada = VALUES(zona_asignada);
    ELSEIF v_puesto = 'COCINERO' THEN
        INSERT INTO COCINERO (id_empleado, id_estacion, especialidad)
        VALUES (p_id_empleado, p_id_estacion, TRIM(p_especialidad))
        ON DUPLICATE KEY UPDATE id_estacion = VALUES(id_estacion), especialidad = VALUES(especialidad);
    ELSEIF v_puesto = 'CAJERO' THEN
        -- Sin ON DUPLICATE KEY: también saltaría con UQ_CAJERO_Codigo y tocaría la fila de otro cajero
        IF EXISTS (SELECT 1 FROM CAJERO WHERE id_empleado = p_id_empleado) THEN
            UPDATE CAJERO SET codigo_caja = TRIM(p_codigo_caja) WHERE id_empleado = p_id_empleado;
        ELSE
            INSERT INTO CAJERO (id_empleado, codigo_caja) VALUES (p_id_empleado, TRIM(p_codigo_caja));
        END IF;
    END IF;
END$$


-- =========================================
-- PROCEDIMIENTO sp_empleado_insertar
-- Crea el empleado y su subclase (p_puesto) en una sola transacción.
-- =========================================

CREATE PROCEDURE sp_empleado_insertar(
    IN p_nombre VARCHAR(50),
    IN p_apellido VARCHAR(50),
    IN p_correo VARCHAR(100),
    IN p_contrasena_hash VARCHAR(255),
    IN p_id_rol INT,
    IN p_activo TINYINT,
    IN p_puesto VARCHAR(20),
    IN p_zona_asignada VARCHAR(50),
    IN p_id_estacion INT,
    IN p_especialidad VARCHAR(50),
    IN p_codigo_caja VARCHAR(20),
    OUT p_id_empleado INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_detalle TEXT;

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        GET DIAGNOSTICS CONDITION 1 v_detalle = MESSAGE_TEXT;
        ROLLBACK;
        IF v_detalle LIKE '%UQ_CAJERO_Codigo%' THEN
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ese código de caja ya está asignado a otro cajero.';
        ELSE
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un empleado con ese correo.';
        END IF;
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del empleado no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_contrasena_hash), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La contraseña (hash) es obligatoria.';
    END IF;
    IF NULLIF(TRIM(p_nombre), '') IS NULL OR NULLIF(TRIM(p_apellido), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Nombre y apellido del empleado son obligatorios.';
    END IF;
    IF NULLIF(TRIM(p_correo), '') IS NULL OR p_correo NOT LIKE '%_@_%._%' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El correo del empleado no es válido.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM ROL WHERE id_rol = p_id_rol) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El rol indicado no existe.';
    END IF;

    START TRANSACTION;

    INSERT INTO EMPLEADO (nombre, apellido, correo, contrasena_hash, id_rol, activo)
    VALUES (TRIM(p_nombre), TRIM(p_apellido), TRIM(p_correo), TRIM(p_contrasena_hash), p_id_rol, COALESCE(p_activo, 1));

    SET p_id_empleado = LAST_INSERT_ID();

    CALL sp_empleado_guardar_puesto(p_id_empleado, p_puesto, p_zona_asignada, p_id_estacion, p_especialidad, p_codigo_caja);

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_empleado_actualizar
-- p_contrasena_hash NULL conserva la contraseña actual.
-- =========================================

CREATE PROCEDURE sp_empleado_actualizar(
    IN p_id_empleado INT,
    IN p_nombre VARCHAR(50),
    IN p_apellido VARCHAR(50),
    IN p_correo VARCHAR(100),
    IN p_contrasena_hash VARCHAR(255),
    IN p_id_rol INT,
    IN p_activo TINYINT,
    IN p_puesto VARCHAR(20),
    IN p_zona_asignada VARCHAR(50),
    IN p_id_estacion INT,
    IN p_especialidad VARCHAR(50),
    IN p_codigo_caja VARCHAR(20)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_activo TINYINT DEFAULT COALESCE(p_activo, 1);
    DECLARE v_detalle TEXT;

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        GET DIAGNOSTICS CONDITION 1 v_detalle = MESSAGE_TEXT;
        ROLLBACK;
        IF v_detalle LIKE '%UQ_CAJERO_Codigo%' THEN
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ese código de caja ya está asignado a otro cajero.';
        ELSE
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un empleado con ese correo.';
        END IF;
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del empleado no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM EMPLEADO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El empleado no existe.';
    END IF;
    IF NULLIF(TRIM(p_nombre), '') IS NULL OR NULLIF(TRIM(p_apellido), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Nombre y apellido del empleado son obligatorios.';
    END IF;
    IF NULLIF(TRIM(p_correo), '') IS NULL OR p_correo NOT LIKE '%_@_%._%' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El correo del empleado no es válido.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM ROL WHERE id_rol = p_id_rol) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El rol indicado no existe.';
    END IF;
    IF fn_tiene_permiso(p_id_empleado, 'roles.editar') = 1
       AND (v_activo = 0 OR NOT EXISTS (
            SELECT 1 FROM ROL_PERMISO rp INNER JOIN PERMISO p ON p.id_permiso = rp.id_permiso
            WHERE rp.id_rol = p_id_rol AND p.clave = 'roles.editar'))
       AND NOT EXISTS (SELECT 1 FROM EMPLEADO e WHERE e.id_empleado <> p_id_empleado AND fn_tiene_permiso(e.id_empleado, 'roles.editar') = 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50105, MESSAGE_TEXT = 'Debe quedar al menos un empleado activo con permiso para editar roles.';
    END IF;

    START TRANSACTION;

    UPDATE EMPLEADO
    SET nombre = TRIM(p_nombre),
        apellido = TRIM(p_apellido),
        correo = TRIM(p_correo),
        contrasena_hash = COALESCE(NULLIF(TRIM(p_contrasena_hash), ''), contrasena_hash),
        id_rol = p_id_rol,
        activo = v_activo
    WHERE id_empleado = p_id_empleado;

    CALL sp_empleado_guardar_puesto(p_id_empleado, p_puesto, p_zona_asignada, p_id_estacion, p_especialidad, p_codigo_caja);

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_empleado_eliminar
-- =========================================

CREATE PROCEDURE sp_empleado_eliminar(IN p_id_empleado INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el empleado: tiene pedidos, turnos o facturas asociados. Puede desactivarlo.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM EMPLEADO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El empleado no existe.';
    END IF;
    IF fn_tiene_permiso(p_id_empleado, 'roles.editar') = 1
       AND NOT EXISTS (SELECT 1 FROM EMPLEADO e WHERE e.id_empleado <> p_id_empleado AND fn_tiene_permiso(e.id_empleado, 'roles.editar') = 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50105, MESSAGE_TEXT = 'Debe quedar al menos un empleado activo con permiso para editar roles.';
    END IF;

    START TRANSACTION;

    DELETE FROM EMPLEADO WHERE id_empleado = p_id_empleado;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_empleado_consultar
-- =========================================

CREATE PROCEDURE sp_empleado_consultar(IN p_id_empleado INT)
READS SQL DATA
BEGIN
    IF p_id_empleado IS NOT NULL AND NOT EXISTS (SELECT 1 FROM EMPLEADO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El empleado no existe.';
    END IF;

    SELECT id_empleado, nombre, apellido, correo, id_rol, fecha_ingreso, activo
    FROM EMPLEADO
    WHERE p_id_empleado IS NULL OR id_empleado = p_id_empleado
    ORDER BY apellido, nombre;
END$$


-- =========================================
-- PROCEDIMIENTO sp_turno_caja_insertar
-- =========================================

CREATE PROCEDURE sp_turno_caja_insertar(
    IN p_id_empleado INT,
    IN p_monto_inicial DECIMAL(10,2),
    OUT p_id_turno INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ese cajero ya tiene un turno abierto.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del turno no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_monto_inicial IS NULL OR p_monto_inicial < 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El monto inicial no es válido.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM CAJERO c INNER JOIN EMPLEADO e ON e.id_empleado = c.id_empleado
                   WHERE c.id_empleado = p_id_empleado AND e.activo = 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El empleado no es un cajero activo.';
    END IF;

    START TRANSACTION;

    INSERT INTO TURNO_CAJA (id_empleado, monto_inicial) VALUES (p_id_empleado, p_monto_inicial);

    SET p_id_turno = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_turno_caja_actualizar
-- =========================================

CREATE PROCEDURE sp_turno_caja_actualizar(
    IN p_id_turno INT,
    IN p_id_empleado INT,
    IN p_monto_inicial DECIMAL(10,2),
    IN p_fecha_cierre DATETIME,
    IN p_monto_final DECIMAL(10,2)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ese cajero ya tiene un turno abierto.';
    END;
    DECLARE EXIT HANDLER FOR 1452, 3819
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'Los datos del turno no cumplen las reglas de la tabla.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM TURNO_CAJA WHERE id_turno = p_id_turno) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El turno de caja no existe.';
    END IF;
    IF p_fecha_cierre IS NOT NULL AND p_monto_final IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'Para cerrar el turno debe indicar el monto final.';
    END IF;
    IF p_monto_inicial IS NULL OR p_monto_inicial < 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El monto inicial no es válido.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM CAJERO c INNER JOIN EMPLEADO e ON e.id_empleado = c.id_empleado
                   WHERE c.id_empleado = p_id_empleado AND e.activo = 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El empleado no es un cajero activo.';
    END IF;

    START TRANSACTION;

    UPDATE TURNO_CAJA
    SET id_empleado = p_id_empleado,
        monto_inicial = p_monto_inicial,
        fecha_cierre = p_fecha_cierre,
        monto_final = p_monto_final
    WHERE id_turno = p_id_turno;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_turno_caja_eliminar
-- =========================================

CREATE PROCEDURE sp_turno_caja_eliminar(IN p_id_turno INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1451
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50102, MESSAGE_TEXT = 'No se puede eliminar el turno: tiene facturas asociadas.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM TURNO_CAJA WHERE id_turno = p_id_turno) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El turno de caja no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM TURNO_CAJA WHERE id_turno = p_id_turno;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_turno_caja_consultar
-- =========================================

CREATE PROCEDURE sp_turno_caja_consultar(IN p_id_turno INT)
READS SQL DATA
BEGIN
    IF p_id_turno IS NOT NULL AND NOT EXISTS (SELECT 1 FROM TURNO_CAJA WHERE id_turno = p_id_turno) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El turno de caja no existe.';
    END IF;

    SELECT id_turno, id_empleado, fecha_apertura, monto_inicial, fecha_cierre, monto_final
    FROM TURNO_CAJA
    WHERE p_id_turno IS NULL OR id_turno = p_id_turno
    ORDER BY fecha_apertura DESC;
END$$


-- =========================================
-- PROCEDIMIENTO sp_permiso_insertar
-- =========================================

CREATE PROCEDURE sp_permiso_insertar(
    IN p_clave VARCHAR(60),
    IN p_modulo VARCHAR(50),
    IN p_descripcion VARCHAR(150),
    OUT p_id_permiso INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_clave VARCHAR(60) DEFAULT LOWER(TRIM(p_clave));

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un permiso con esa clave.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(v_clave, '') IS NULL OR v_clave NOT LIKE '%_._%' OR v_clave LIKE '% %' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La clave del permiso debe tener el formato modulo.accion (sin espacios).';
    END IF;
    IF NULLIF(TRIM(p_modulo), '') IS NULL OR NULLIF(TRIM(p_descripcion), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El módulo y la descripción del permiso son obligatorios.';
    END IF;

    START TRANSACTION;

    INSERT INTO PERMISO (clave, modulo, descripcion) VALUES (v_clave, TRIM(p_modulo), TRIM(p_descripcion));

    SET p_id_permiso = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_permiso_actualizar
-- La aplicación consulta los permisos por su clave: renombrar roles.editar dejaría a
-- todos sin acceso a roles, por eso esa clave no se puede cambiar.
-- =========================================

CREATE PROCEDURE sp_permiso_actualizar(
    IN p_id_permiso INT,
    IN p_clave VARCHAR(60),
    IN p_modulo VARCHAR(50),
    IN p_descripcion VARCHAR(150)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_clave VARCHAR(60) DEFAULT LOWER(TRIM(p_clave));
    DECLARE v_clave_actual VARCHAR(60);

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ya existe un permiso con esa clave.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET v_clave_actual = (SELECT clave FROM PERMISO WHERE id_permiso = p_id_permiso);

    IF v_clave_actual IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El permiso no existe.';
    END IF;
    IF NULLIF(v_clave, '') IS NULL OR v_clave NOT LIKE '%_._%' OR v_clave LIKE '% %' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La clave del permiso debe tener el formato modulo.accion (sin espacios).';
    END IF;
    IF NULLIF(TRIM(p_modulo), '') IS NULL OR NULLIF(TRIM(p_descripcion), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El módulo y la descripción del permiso son obligatorios.';
    END IF;
    IF v_clave_actual = 'roles.editar' AND v_clave <> v_clave_actual THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50105, MESSAGE_TEXT = 'La clave roles.editar no se puede cambiar.';
    END IF;

    START TRANSACTION;

    UPDATE PERMISO
    SET clave = v_clave,
        modulo = TRIM(p_modulo),
        descripcion = TRIM(p_descripcion)
    WHERE id_permiso = p_id_permiso;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_permiso_eliminar
-- ROL_PERMISO se borra en cascada.
-- =========================================

CREATE PROCEDURE sp_permiso_eliminar(IN p_id_permiso INT)
MODIFIES SQL DATA
BEGIN
    DECLARE v_clave VARCHAR(60);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET v_clave = (SELECT clave FROM PERMISO WHERE id_permiso = p_id_permiso);

    IF v_clave IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El permiso no existe.';
    END IF;
    IF v_clave = 'roles.editar' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50105, MESSAGE_TEXT = 'El permiso roles.editar no se puede eliminar: sin él nadie podría administrar los roles.';
    END IF;

    START TRANSACTION;

    DELETE FROM PERMISO WHERE id_permiso = p_id_permiso;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_permiso_consultar
-- =========================================

CREATE PROCEDURE sp_permiso_consultar(IN p_id_permiso INT)
READS SQL DATA
BEGIN
    IF p_id_permiso IS NOT NULL AND NOT EXISTS (SELECT 1 FROM PERMISO WHERE id_permiso = p_id_permiso) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El permiso no existe.';
    END IF;

    SELECT p.id_permiso, p.clave, p.modulo, p.descripcion,
           (SELECT COUNT(*) FROM ROL_PERMISO rp WHERE rp.id_permiso = p.id_permiso) AS roles_que_lo_tienen
    FROM PERMISO p
    WHERE p_id_permiso IS NULL OR p.id_permiso = p_id_permiso
    ORDER BY p.modulo, p.clave;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesero_insertar
-- Especialización disjunta: un empleado pertenece a lo sumo a una subclase.
-- =========================================

CREATE PROCEDURE sp_mesero_insertar(
    IN p_id_empleado INT,
    IN p_zona_asignada VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'El empleado ya está registrado como mesero.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM EMPLEADO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El empleado no existe.';
    END IF;
    IF NULLIF(TRIM(p_zona_asignada), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La zona asignada del mesero es obligatoria.';
    END IF;
    IF EXISTS (SELECT 1 FROM COCINERO WHERE id_empleado = p_id_empleado)
       OR EXISTS (SELECT 1 FROM CAJERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50106, MESSAGE_TEXT = 'El empleado ya está registrado como cocinero o cajero.';
    END IF;

    START TRANSACTION;

    INSERT INTO MESERO (id_empleado, zona_asignada) VALUES (p_id_empleado, TRIM(p_zona_asignada));

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesero_actualizar
-- =========================================

CREATE PROCEDURE sp_mesero_actualizar(
    IN p_id_empleado INT,
    IN p_zona_asignada VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM MESERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El mesero no existe.';
    END IF;
    IF NULLIF(TRIM(p_zona_asignada), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La zona asignada del mesero es obligatoria.';
    END IF;

    START TRANSACTION;

    UPDATE MESERO SET zona_asignada = TRIM(p_zona_asignada) WHERE id_empleado = p_id_empleado;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesero_eliminar
-- =========================================

CREATE PROCEDURE sp_mesero_eliminar(IN p_id_empleado INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM MESERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El mesero no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM MESERO WHERE id_empleado = p_id_empleado;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_mesero_consultar
-- =========================================

CREATE PROCEDURE sp_mesero_consultar(IN p_id_empleado INT)
READS SQL DATA
BEGIN
    IF p_id_empleado IS NOT NULL AND NOT EXISTS (SELECT 1 FROM MESERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El mesero no existe.';
    END IF;

    SELECT m.id_empleado, e.nombre, e.apellido, e.activo, m.zona_asignada
    FROM MESERO m
    INNER JOIN EMPLEADO e ON e.id_empleado = m.id_empleado
    WHERE p_id_empleado IS NULL OR m.id_empleado = p_id_empleado
    ORDER BY e.apellido, e.nombre;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cocinero_insertar
-- =========================================

CREATE PROCEDURE sp_cocinero_insertar(
    IN p_id_empleado INT,
    IN p_id_estacion INT,
    IN p_especialidad VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'El empleado ya está registrado como cocinero.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM EMPLEADO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El empleado no existe.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La estación indicada no existe.';
    END IF;
    IF NULLIF(TRIM(p_especialidad), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La especialidad del cocinero es obligatoria.';
    END IF;
    IF EXISTS (SELECT 1 FROM MESERO WHERE id_empleado = p_id_empleado)
       OR EXISTS (SELECT 1 FROM CAJERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50106, MESSAGE_TEXT = 'El empleado ya está registrado como mesero o cajero.';
    END IF;

    START TRANSACTION;

    INSERT INTO COCINERO (id_empleado, id_estacion, especialidad)
    VALUES (p_id_empleado, p_id_estacion, TRIM(p_especialidad));

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cocinero_actualizar
-- =========================================

CREATE PROCEDURE sp_cocinero_actualizar(
    IN p_id_empleado INT,
    IN p_id_estacion INT,
    IN p_especialidad VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM COCINERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cocinero no existe.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM ESTACION WHERE id_estacion = p_id_estacion) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La estación indicada no existe.';
    END IF;
    IF NULLIF(TRIM(p_especialidad), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'La especialidad del cocinero es obligatoria.';
    END IF;

    START TRANSACTION;

    UPDATE COCINERO
    SET id_estacion = p_id_estacion,
        especialidad = TRIM(p_especialidad)
    WHERE id_empleado = p_id_empleado;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cocinero_eliminar
-- =========================================

CREATE PROCEDURE sp_cocinero_eliminar(IN p_id_empleado INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM COCINERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cocinero no existe.';
    END IF;

    START TRANSACTION;

    DELETE FROM COCINERO WHERE id_empleado = p_id_empleado;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cocinero_consultar
-- =========================================

CREATE PROCEDURE sp_cocinero_consultar(IN p_id_empleado INT)
READS SQL DATA
BEGIN
    IF p_id_empleado IS NOT NULL AND NOT EXISTS (SELECT 1 FROM COCINERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cocinero no existe.';
    END IF;

    SELECT c.id_empleado, e.nombre, e.apellido, e.activo, c.id_estacion, es.nombre_estacion, c.especialidad
    FROM COCINERO c
    INNER JOIN EMPLEADO e ON e.id_empleado = c.id_empleado
    INNER JOIN ESTACION es ON es.id_estacion = c.id_estacion
    WHERE p_id_empleado IS NULL OR c.id_empleado = p_id_empleado
    ORDER BY es.nombre_estacion, e.apellido, e.nombre;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cajero_insertar
-- =========================================

CREATE PROCEDURE sp_cajero_insertar(
    IN p_id_empleado INT,
    IN p_codigo_caja VARCHAR(20)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'El empleado ya es cajero o ese código de caja ya está asignado.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM EMPLEADO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El empleado no existe.';
    END IF;
    IF NULLIF(TRIM(p_codigo_caja), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El código de caja es obligatorio.';
    END IF;
    IF EXISTS (SELECT 1 FROM MESERO WHERE id_empleado = p_id_empleado)
       OR EXISTS (SELECT 1 FROM COCINERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50106, MESSAGE_TEXT = 'El empleado ya está registrado como mesero o cocinero.';
    END IF;

    START TRANSACTION;

    INSERT INTO CAJERO (id_empleado, codigo_caja) VALUES (p_id_empleado, TRIM(p_codigo_caja));

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cajero_actualizar
-- =========================================

CREATE PROCEDURE sp_cajero_actualizar(
    IN p_id_empleado INT,
    IN p_codigo_caja VARCHAR(20)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'Ese código de caja ya está asignado a otro cajero.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM CAJERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cajero no existe.';
    END IF;
    IF NULLIF(TRIM(p_codigo_caja), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50100, MESSAGE_TEXT = 'El código de caja es obligatorio.';
    END IF;

    START TRANSACTION;

    UPDATE CAJERO SET codigo_caja = TRIM(p_codigo_caja) WHERE id_empleado = p_id_empleado;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cajero_eliminar
-- Con un turno abierto, la caja quedaría sin responsable.
-- =========================================

CREATE PROCEDURE sp_cajero_eliminar(IN p_id_empleado INT)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM CAJERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cajero no existe.';
    END IF;

    START TRANSACTION;

    IF EXISTS (SELECT 1 FROM TURNO_CAJA WHERE id_empleado = p_id_empleado AND fecha_cierre IS NULL FOR UPDATE) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50107, MESSAGE_TEXT = 'El cajero tiene un turno de caja abierto. Ciérrelo antes de quitarle el puesto.';
    END IF;

    DELETE FROM CAJERO WHERE id_empleado = p_id_empleado;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cajero_consultar
-- =========================================

CREATE PROCEDURE sp_cajero_consultar(IN p_id_empleado INT)
READS SQL DATA
BEGIN
    IF p_id_empleado IS NOT NULL AND NOT EXISTS (SELECT 1 FROM CAJERO WHERE id_empleado = p_id_empleado) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cajero no existe.';
    END IF;

    SELECT c.id_empleado, e.nombre, e.apellido, e.activo, c.codigo_caja,
           EXISTS (SELECT 1 FROM TURNO_CAJA t WHERE t.id_empleado = c.id_empleado AND t.fecha_cierre IS NULL) AS turno_abierto
    FROM CAJERO c
    INNER JOIN EMPLEADO e ON e.id_empleado = c.id_empleado
    WHERE p_id_empleado IS NULL OR c.id_empleado = p_id_empleado
    ORDER BY c.codigo_caja;
END$$


-- =========================================
-- PROCEDIMIENTO sp_registrar_pedido
-- Idempotente: si ya existe un pedido con el mismo token devuelve su id sin repetirlo.
-- p_json_lineas: [{"num_linea": 1, "id_producto": 3, "cantidad": 2, "notas": "sin cebolla"}, ...]
-- =========================================

CREATE PROCEDURE sp_registrar_pedido(
    IN p_token_idempotencia VARCHAR(100),
    IN p_id_mesa INT,
    IN p_id_empleado INT,
    IN p_observaciones VARCHAR(255),
    IN p_json_lineas LONGTEXT,
    OUT p_nuevo_id_pedido INT
)
MODIFIES SQL DATA
proc: BEGIN
    DECLARE v_estado_mesa VARCHAR(20);
    DECLARE v_faltante VARCHAR(100);
    DECLARE v_bloqueados INT;

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SET p_nuevo_id_pedido = (SELECT id_pedido FROM PEDIDO WHERE token_idempotencia = p_token_idempotencia);

        IF p_nuevo_id_pedido IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50007, MESSAGE_TEXT = 'Esa mesa ya tiene un pedido abierto. Agregue los productos al pedido existente.';
        END IF;
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_nuevo_id_pedido = (SELECT id_pedido FROM PEDIDO WHERE token_idempotencia = p_token_idempotencia);

    IF p_nuevo_id_pedido IS NOT NULL THEN
        LEAVE proc;
    END IF;

    IF NULLIF(TRIM(p_token_idempotencia), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50040, MESSAGE_TEXT = 'Falta el identificador de la solicitud (token).';
    END IF;
    IF COALESCE(JSON_VALID(p_json_lineas), 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50041, MESSAGE_TEXT = 'Las líneas del pedido no tienen un formato válido.';
    END IF;
    IF JSON_TYPE(p_json_lineas) <> 'ARRAY' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50041, MESSAGE_TEXT = 'Las líneas del pedido no tienen un formato válido.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_pedido_lineas;
    CREATE TEMPORARY TABLE tmp_pedido_lineas (
        num_linea INT NULL,
        id_producto INT NULL,
        cantidad INT NULL,
        notas VARCHAR(200) NULL,
        precio DECIMAL(10,2) NULL
    );

    INSERT INTO tmp_pedido_lineas (num_linea, id_producto, cantidad, notas)
    SELECT jt.num_linea, jt.id_producto, jt.cantidad, NULLIF(TRIM(LEFT(jt.notas, 200)), '')
    FROM JSON_TABLE(p_json_lineas, '$[*]' COLUMNS (
        num_linea INT PATH '$.num_linea' NULL ON ERROR,
        id_producto INT PATH '$.id_producto' NULL ON ERROR,
        cantidad INT PATH '$.cantidad' NULL ON ERROR,
        notas VARCHAR(1000) PATH '$.notas' NULL ON ERROR)) jt;

    IF NOT EXISTS (SELECT 1 FROM tmp_pedido_lineas) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50042, MESSAGE_TEXT = 'El pedido debe tener al menos un producto.';
    END IF;
    IF EXISTS (SELECT 1 FROM tmp_pedido_lineas WHERE num_linea IS NULL OR num_linea < 1 OR cantidad IS NULL OR cantidad < 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50043, MESSAGE_TEXT = 'Cada línea debe tener un número de línea y una cantidad mayor que cero.';
    END IF;
    IF EXISTS (SELECT num_linea FROM tmp_pedido_lineas GROUP BY num_linea HAVING COUNT(*) > 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50044, MESSAGE_TEXT = 'Hay números de línea repetidos en el pedido.';
    END IF;

    UPDATE tmp_pedido_lineas l
    INNER JOIN PRODUCTO p ON p.id_producto = l.id_producto AND p.activo = 1
    SET l.precio = p.precio;

    IF EXISTS (SELECT 1 FROM tmp_pedido_lineas WHERE precio IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50045, MESSAGE_TEXT = 'Uno de los productos no existe o ya no está disponible.';
    END IF;
    IF fn_tiene_permiso(p_id_empleado, 'mesero.usar') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50046, MESSAGE_TEXT = 'El empleado que registra el pedido no existe, está inactivo o no tiene permiso para tomar pedidos.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_pedido_requerido;
    CREATE TEMPORARY TABLE tmp_pedido_requerido (
        id_insumo INT PRIMARY KEY,
        cantidad DECIMAL(14,2) NOT NULL
    );

    INSERT INTO tmp_pedido_requerido (id_insumo, cantidad)
    SELECT r.id_insumo, SUM(l.cantidad * r.cantidad)
    FROM tmp_pedido_lineas l
    INNER JOIN RECETA r ON r.id_producto = l.id_producto
    GROUP BY r.id_insumo;

    START TRANSACTION;

    -- Bloquea la mesa: dos meseros no pueden abrir pedido en la misma mesa a la vez
    SELECT estado INTO v_estado_mesa FROM MESA WHERE id_mesa = p_id_mesa FOR UPDATE;

    IF v_estado_mesa IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50001, MESSAGE_TEXT = 'La mesa especificada no existe.';
    END IF;
    IF v_estado_mesa = 'MANTENIMIENTO' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50047, MESSAGE_TEXT = 'La mesa está en mantenimiento.';
    END IF;

    -- Bloquea los insumos de la receta antes de revisar el stock (lectura actual, no instantánea)
    SELECT COUNT(*) INTO v_bloqueados
    FROM INSUMO
    WHERE id_insumo IN (SELECT id_insumo FROM tmp_pedido_requerido)
    FOR UPDATE;

    SELECT i.nombre_insumo INTO v_faltante
    FROM INSUMO i
    INNER JOIN tmp_pedido_requerido q ON q.id_insumo = i.id_insumo
    WHERE i.stock_actual < q.cantidad
    ORDER BY i.nombre_insumo
    LIMIT 1
    FOR UPDATE;

    IF v_faltante IS NOT NULL THEN
        SET @mensaje_error = CONCAT('Stock insuficiente de ', v_faltante, ' para completar el pedido.');
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50002, MESSAGE_TEXT = @mensaje_error;
    END IF;

    UPDATE INSUMO i
    INNER JOIN tmp_pedido_requerido q ON q.id_insumo = i.id_insumo
    SET i.stock_actual = i.stock_actual - q.cantidad;

    INSERT INTO PEDIDO (token_idempotencia, id_mesa, id_empleado, observaciones, subtotal)
    SELECT TRIM(p_token_idempotencia), p_id_mesa, p_id_empleado, NULLIF(TRIM(p_observaciones), ''), SUM(cantidad * precio)
    FROM tmp_pedido_lineas;

    SET p_nuevo_id_pedido = LAST_INSERT_ID();

    INSERT INTO DETALLE_PEDIDO (id_pedido, num_linea, id_producto, cantidad, precio_unitario, notas, ronda)
    SELECT p_nuevo_id_pedido, num_linea, id_producto, cantidad, precio, notas, 1
    FROM tmp_pedido_lineas;

    UPDATE MESA SET estado = 'OCUPADA' WHERE id_mesa = p_id_mesa;

    COMMIT;

    DROP TEMPORARY TABLE IF EXISTS tmp_pedido_lineas;
    DROP TEMPORARY TABLE IF EXISTS tmp_pedido_requerido;
END$$


-- =========================================
-- PROCEDIMIENTO sp_agregar_items_pedido
-- Agrega una ronda nueva a un pedido abierto; el pedido vuelve a ABIERTO para que
-- cocina vea las líneas nuevas.
-- p_json_lineas: [{"id_producto": 3, "cantidad": 1, "notas": ""}, ...]
-- =========================================

CREATE PROCEDURE sp_agregar_items_pedido(
    IN p_id_pedido INT,
    IN p_json_lineas LONGTEXT
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_estado VARCHAR(20);
    DECLARE v_ultima_linea INT;
    DECLARE v_ronda INT;
    DECLARE v_faltante VARCHAR(100);
    DECLARE v_bloqueados INT;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF COALESCE(JSON_VALID(p_json_lineas), 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50041, MESSAGE_TEXT = 'Las líneas del pedido no tienen un formato válido.';
    END IF;
    IF JSON_TYPE(p_json_lineas) <> 'ARRAY' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50041, MESSAGE_TEXT = 'Las líneas del pedido no tienen un formato válido.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_agregar_lineas;
    CREATE TEMPORARY TABLE tmp_agregar_lineas (
        orden INT NOT NULL,
        id_producto INT NULL,
        cantidad INT NULL,
        notas VARCHAR(200) NULL,
        precio DECIMAL(10,2) NULL
    );

    INSERT INTO tmp_agregar_lineas (orden, id_producto, cantidad, notas)
    SELECT jt.orden, jt.id_producto, jt.cantidad, NULLIF(TRIM(LEFT(jt.notas, 200)), '')
    FROM JSON_TABLE(p_json_lineas, '$[*]' COLUMNS (
        orden FOR ORDINALITY,
        id_producto INT PATH '$.id_producto' NULL ON ERROR,
        cantidad INT PATH '$.cantidad' NULL ON ERROR,
        notas VARCHAR(1000) PATH '$.notas' NULL ON ERROR)) jt;

    IF NOT EXISTS (SELECT 1 FROM tmp_agregar_lineas) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50042, MESSAGE_TEXT = 'El pedido debe tener al menos un producto.';
    END IF;
    IF EXISTS (SELECT 1 FROM tmp_agregar_lineas WHERE cantidad IS NULL OR cantidad < 1) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50043, MESSAGE_TEXT = 'Cada línea debe tener una cantidad mayor que cero.';
    END IF;

    UPDATE tmp_agregar_lineas l
    INNER JOIN PRODUCTO p ON p.id_producto = l.id_producto AND p.activo = 1
    SET l.precio = p.precio;

    IF EXISTS (SELECT 1 FROM tmp_agregar_lineas WHERE precio IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50045, MESSAGE_TEXT = 'Uno de los productos no existe o ya no está disponible.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_agregar_requerido;
    CREATE TEMPORARY TABLE tmp_agregar_requerido (
        id_insumo INT PRIMARY KEY,
        cantidad DECIMAL(14,2) NOT NULL
    );

    INSERT INTO tmp_agregar_requerido (id_insumo, cantidad)
    SELECT r.id_insumo, SUM(l.cantidad * r.cantidad)
    FROM tmp_agregar_lineas l
    INNER JOIN RECETA r ON r.id_producto = l.id_producto
    GROUP BY r.id_insumo;

    START TRANSACTION;

    SELECT estado INTO v_estado FROM PEDIDO WHERE id_pedido = p_id_pedido FOR UPDATE;

    IF v_estado IS NULL OR v_estado NOT IN ('ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50048, MESSAGE_TEXT = 'El pedido no existe o ya fue facturado o anulado.';
    END IF;

    SELECT COALESCE(MAX(num_linea), 0), COALESCE(MAX(ronda), 0) + 1
    INTO v_ultima_linea, v_ronda
    FROM DETALLE_PEDIDO
    WHERE id_pedido = p_id_pedido;

    SELECT COUNT(*) INTO v_bloqueados
    FROM INSUMO
    WHERE id_insumo IN (SELECT id_insumo FROM tmp_agregar_requerido)
    FOR UPDATE;

    SELECT i.nombre_insumo INTO v_faltante
    FROM INSUMO i
    INNER JOIN tmp_agregar_requerido q ON q.id_insumo = i.id_insumo
    WHERE i.stock_actual < q.cantidad
    ORDER BY i.nombre_insumo
    LIMIT 1
    FOR UPDATE;

    IF v_faltante IS NOT NULL THEN
        SET @mensaje_error = CONCAT('Stock insuficiente de ', v_faltante, ' para agregar los productos.');
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50002, MESSAGE_TEXT = @mensaje_error;
    END IF;

    UPDATE INSUMO i
    INNER JOIN tmp_agregar_requerido q ON q.id_insumo = i.id_insumo
    SET i.stock_actual = i.stock_actual - q.cantidad;

    INSERT INTO DETALLE_PEDIDO (id_pedido, num_linea, id_producto, cantidad, precio_unitario, notas, ronda)
    SELECT p_id_pedido, v_ultima_linea + ROW_NUMBER() OVER (ORDER BY orden), id_producto, cantidad, precio, notas, v_ronda
    FROM tmp_agregar_lineas;

    UPDATE PEDIDO
    SET subtotal = (SELECT SUM(cantidad * precio_unitario) FROM DETALLE_PEDIDO WHERE id_pedido = p_id_pedido),
        estado = 'ABIERTO'
    WHERE id_pedido = p_id_pedido;

    COMMIT;

    DROP TEMPORARY TABLE IF EXISTS tmp_agregar_lineas;
    DROP TEMPORARY TABLE IF EXISTS tmp_agregar_requerido;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cobrar_cuenta
-- Factura con IVA 13 % y servicio 10 % sobre el subtotal con descuento (p_descuento en %).
-- p_json_pagos: [{"id_metodo_pago": 1, "monto": 5000, "referencia": null}, ...]
-- =========================================

CREATE PROCEDURE sp_cobrar_cuenta(
    IN p_id_pedido INT,
    IN p_id_cliente INT,
    IN p_id_cajero INT,
    IN p_descuento DECIMAL(10,2),
    IN p_json_pagos LONGTEXT,
    OUT p_numero_factura_out VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_descuento DECIMAL(10,2) DEFAULT COALESCE(p_descuento, 0);
    DECLARE v_subtotal DECIMAL(10,2);
    DECLARE v_id_mesa INT;
    DECLARE v_id_turno INT;
    DECLARE v_monto_descuento DECIMAL(10,2);
    DECLARE v_base_imponible DECIMAL(10,2);
    DECLARE v_iva DECIMAL(10,2);
    DECLARE v_servicio DECIMAL(10,2);
    DECLARE v_total DECIMAL(10,2);
    DECLARE v_total_pagado DECIMAL(12,2);
    DECLARE v_id_factura INT;

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50003, MESSAGE_TEXT = 'El pedido no existe o ya fue facturado/anulado.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF v_descuento < 0 OR v_descuento > 100 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50049, MESSAGE_TEXT = 'El descuento debe estar entre 0 y 100 %.';
    END IF;
    IF COALESCE(JSON_VALID(p_json_pagos), 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50050, MESSAGE_TEXT = 'Los pagos no tienen un formato válido.';
    END IF;
    IF JSON_TYPE(p_json_pagos) <> 'ARRAY' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50050, MESSAGE_TEXT = 'Los pagos no tienen un formato válido.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_cobro_pagos;
    CREATE TEMPORARY TABLE tmp_cobro_pagos (
        id_metodo_pago INT NULL,
        monto DECIMAL(10,2) NULL,
        referencia VARCHAR(100) NULL
    );

    INSERT INTO tmp_cobro_pagos (id_metodo_pago, monto, referencia)
    SELECT jt.id_metodo_pago, jt.monto, NULLIF(TRIM(LEFT(jt.referencia, 100)), '')
    FROM JSON_TABLE(p_json_pagos, '$[*]' COLUMNS (
        id_metodo_pago INT PATH '$.id_metodo_pago' NULL ON ERROR,
        monto DECIMAL(10,2) PATH '$.monto' NULL ON ERROR,
        referencia VARCHAR(1000) PATH '$.referencia' NULL ON ERROR)) jt;

    IF NOT EXISTS (SELECT 1 FROM tmp_cobro_pagos) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50051, MESSAGE_TEXT = 'Debe registrar al menos un pago.';
    END IF;
    IF EXISTS (SELECT 1 FROM tmp_cobro_pagos WHERE monto IS NULL OR monto <= 0) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50052, MESSAGE_TEXT = 'Cada pago debe tener un monto mayor que cero.';
    END IF;
    IF EXISTS (SELECT 1 FROM tmp_cobro_pagos pg
               WHERE NOT EXISTS (SELECT 1 FROM METODO_PAGO mp WHERE mp.id_metodo_pago = pg.id_metodo_pago)) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50053, MESSAGE_TEXT = 'Uno de los métodos de pago no existe.';
    END IF;
    IF p_id_cliente IS NOT NULL AND NOT EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50054, MESSAGE_TEXT = 'El cliente indicado no existe.';
    END IF;
    IF fn_tiene_permiso(p_id_cajero, 'caja.usar') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50059, MESSAGE_TEXT = 'El empleado no está activo o no tiene permiso para cobrar.';
    END IF;

    SET v_id_mesa = (SELECT id_mesa FROM PEDIDO WHERE id_pedido = p_id_pedido);

    START TRANSACTION;

    -- Mismo orden de bloqueo que sp_registrar_pedido y sp_anular_pedido (mesa y luego pedido)
    SELECT id_mesa INTO v_id_mesa FROM MESA WHERE id_mesa = v_id_mesa FOR UPDATE;

    SELECT subtotal INTO v_subtotal
    FROM PEDIDO
    WHERE id_pedido = p_id_pedido AND estado IN ('ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO')
    FOR UPDATE;

    IF v_subtotal IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50003, MESSAGE_TEXT = 'El pedido no existe o ya fue facturado/anulado.';
    END IF;

    SELECT id_turno INTO v_id_turno
    FROM TURNO_CAJA
    WHERE id_empleado = p_id_cajero AND fecha_cierre IS NULL
    FOR UPDATE;

    IF v_id_turno IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50004, MESSAGE_TEXT = 'El cajero no tiene un turno de caja abierto.';
    END IF;

    SET v_monto_descuento = v_subtotal * (v_descuento / 100.00);
    SET v_base_imponible = v_subtotal - v_monto_descuento;
    SET v_iva = v_base_imponible * 0.13;
    SET v_servicio = v_base_imponible * 0.10;
    SET v_total = v_base_imponible + v_iva + v_servicio;

    SET v_total_pagado = (SELECT SUM(monto) FROM tmp_cobro_pagos);

    IF v_total_pagado < v_total THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50005, MESSAGE_TEXT = 'El monto acumulado de pagos es inferior al total de la factura.';
    END IF;

    SET p_numero_factura_out = CONCAT('FAC-', LPAD(p_id_pedido, 8, '0'));

    INSERT INTO FACTURA (numero_factura, id_pedido, id_cliente, id_empleado, id_turno, subtotal, descuento, impuesto_ventas, servicio, total, vuelto)
    VALUES (p_numero_factura_out, p_id_pedido, p_id_cliente, p_id_cajero, v_id_turno, v_subtotal, v_monto_descuento, v_iva, v_servicio, v_total, v_total_pagado - v_total);

    SET v_id_factura = LAST_INSERT_ID();

    INSERT INTO PAGO (id_factura, id_metodo_pago, monto, referencia)
    SELECT v_id_factura, id_metodo_pago, monto, referencia
    FROM tmp_cobro_pagos;

    UPDATE PEDIDO SET estado = 'FACTURADO' WHERE id_pedido = p_id_pedido;
    UPDATE MESA SET estado = 'DISPONIBLE' WHERE id_mesa = v_id_mesa;

    COMMIT;

    DROP TEMPORARY TABLE IF EXISTS tmp_cobro_pagos;
END$$


-- =========================================
-- PROCEDIMIENTO sp_anular_pedido
-- Devuelve al inventario los insumos de las líneas que cocina no empezó, cancela esas
-- líneas, marca el pedido ANULADO y libera la mesa.
-- =========================================

CREATE PROCEDURE sp_anular_pedido(
    IN p_id_pedido INT,
    IN p_id_empleado INT,
    IN p_motivo VARCHAR(255)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_id_mesa INT;
    DECLARE v_estado_pedido VARCHAR(20);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_motivo), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50055, MESSAGE_TEXT = 'Debe indicar el motivo de la anulación.';
    END IF;
    IF fn_tiene_permiso(p_id_empleado, 'pedidos.anular') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50046, MESSAGE_TEXT = 'El empleado que anula no existe, está inactivo o no tiene permiso para anular pedidos.';
    END IF;

    SET v_id_mesa = (SELECT id_mesa FROM PEDIDO WHERE id_pedido = p_id_pedido);

    START TRANSACTION;

    SELECT id_mesa INTO v_id_mesa FROM MESA WHERE id_mesa = v_id_mesa FOR UPDATE;

    SELECT estado INTO v_estado_pedido FROM PEDIDO WHERE id_pedido = p_id_pedido FOR UPDATE;

    IF v_estado_pedido IS NULL OR v_estado_pedido IN ('FACTURADO', 'ANULADO') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50006, MESSAGE_TEXT = 'No se puede anular un pedido inexistente, facturado o ya anulado.';
    END IF;

    UPDATE INSUMO i
    INNER JOIN (
        SELECT r.id_insumo, SUM(dp.cantidad * r.cantidad) AS cantidad
        FROM DETALLE_PEDIDO dp
        INNER JOIN RECETA r ON r.id_producto = dp.id_producto
        WHERE dp.id_pedido = p_id_pedido AND dp.estado_cocina = 'PENDIENTE'
        GROUP BY r.id_insumo
    ) q ON q.id_insumo = i.id_insumo
    SET i.stock_actual = i.stock_actual + q.cantidad;

    UPDATE PEDIDO
    SET estado = 'ANULADO',
        anulado_por = p_id_empleado,
        motivo_anulacion = TRIM(p_motivo)
    WHERE id_pedido = p_id_pedido;

    UPDATE DETALLE_PEDIDO
    SET estado_cocina = 'CANCELADO',
        fecha_actualizacion = NOW()
    WHERE id_pedido = p_id_pedido AND estado_cocina = 'PENDIENTE';

    UPDATE MESA SET estado = 'DISPONIBLE' WHERE id_mesa = v_id_mesa;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_anular_factura
-- Anula una factura cobrada (nunca se borra): registra quién, por qué y cuándo.
-- Bloquea la factura (FOR UPDATE) para que dos personas no la anulen a la vez.
-- Los pagos no se tocan: trg_pago_inmutable_* los protege y quedan como historial.
-- =========================================

CREATE PROCEDURE sp_anular_factura(
    IN p_id_factura INT,
    IN p_id_empleado INT,
    IN p_motivo VARCHAR(255),
    OUT p_numero_factura VARCHAR(50)
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_estado VARCHAR(20);
    DECLARE v_motivo VARCHAR(255) DEFAULT NULLIF(TRIM(p_motivo), '');

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF v_motivo IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50060, MESSAGE_TEXT = 'Debe indicar el motivo de la anulación.';
    END IF;
    IF fn_tiene_permiso(p_id_empleado, 'facturas.anular') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50061, MESSAGE_TEXT = 'El empleado que anula no existe, está inactivo o no tiene permiso para anular facturas.';
    END IF;

    START TRANSACTION;

    SELECT estado, numero_factura INTO v_estado, p_numero_factura
    FROM FACTURA
    WHERE id_factura = p_id_factura
    FOR UPDATE;

    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50062, MESSAGE_TEXT = 'La factura no existe.';
    END IF;
    IF v_estado = 'ANULADA' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50063, MESSAGE_TEXT = 'Esta factura ya está anulada.';
    END IF;

    UPDATE FACTURA
    SET estado = 'ANULADA',
        anulada_por = p_id_empleado,
        motivo_anulacion = v_motivo,
        fecha_anulacion = NOW()
    WHERE id_factura = p_id_factura;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_reporte_ventas
-- p_agrupar_por: FACTURA, DIA, PRODUCTO, MESERO o PAGO. Solo cuenta facturas COBRADAS.
-- =========================================

CREATE PROCEDURE sp_reporte_ventas(
    IN p_fecha_inicio DATETIME,
    IN p_fecha_fin DATETIME,
    IN p_agrupar_por VARCHAR(20)
)
READS SQL DATA
BEGIN
    IF p_fecha_inicio IS NULL OR p_fecha_fin IS NULL OR p_fecha_fin < p_fecha_inicio THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50056, MESSAGE_TEXT = 'El rango de fechas del reporte no es válido.';
    END IF;
    IF p_agrupar_por IS NULL OR p_agrupar_por NOT IN ('FACTURA', 'DIA', 'PRODUCTO', 'MESERO', 'PAGO') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50057, MESSAGE_TEXT = 'Agrupación no válida. Use FACTURA, DIA, PRODUCTO, MESERO o PAGO.';
    END IF;

    IF p_agrupar_por = 'FACTURA' THEN
        SELECT
            f.numero_factura AS Factura,
            f.fecha_hora AS Fecha_Hora,
            m.numero_mesa AS Mesa,
            CONCAT(cj.nombre, ' ', cj.apellido) AS Cajero,
            f.subtotal AS Subtotal,
            f.descuento AS Descuento,
            f.impuesto_ventas AS IVA,
            f.servicio AS Servicio,
            f.total AS Total
        FROM FACTURA f
        INNER JOIN PEDIDO p ON f.id_pedido = p.id_pedido
        INNER JOIN MESA m ON p.id_mesa = m.id_mesa
        INNER JOIN EMPLEADO cj ON f.id_empleado = cj.id_empleado
        WHERE f.fecha_hora BETWEEN p_fecha_inicio AND p_fecha_fin AND f.estado = 'COBRADA'
        ORDER BY f.fecha_hora ASC;
    ELSEIF p_agrupar_por = 'DIA' THEN
        SELECT
            CAST(f.fecha_hora AS DATE) AS Fecha,
            COUNT(f.id_factura) AS Total_Facturas,
            SUM(f.subtotal) AS Subtotal_Acumulado,
            SUM(f.impuesto_ventas) AS IVA_Acumulado,
            SUM(f.servicio) AS Servicio_Acumulado,
            SUM(f.total) AS Venta_Total
        FROM FACTURA f
        WHERE f.fecha_hora BETWEEN p_fecha_inicio AND p_fecha_fin AND f.estado = 'COBRADA'
        GROUP BY CAST(f.fecha_hora AS DATE)
        ORDER BY Fecha ASC;
    ELSEIF p_agrupar_por = 'PRODUCTO' THEN
        SELECT
            p.nombre_producto,
            SUM(dp.cantidad) AS Unidades_Vendidas,
            SUM(dp.cantidad * dp.precio_unitario) AS Total_Recaudado,
            RANK() OVER (ORDER BY SUM(dp.cantidad * dp.precio_unitario) DESC) AS Ranking
        FROM DETALLE_PEDIDO dp
        INNER JOIN PRODUCTO p ON dp.id_producto = p.id_producto
        INNER JOIN PEDIDO ped ON dp.id_pedido = ped.id_pedido
        INNER JOIN FACTURA f ON ped.id_pedido = f.id_pedido
        WHERE f.fecha_hora BETWEEN p_fecha_inicio AND p_fecha_fin AND f.estado = 'COBRADA'
        GROUP BY p.nombre_producto
        ORDER BY Ranking ASC, p.nombre_producto ASC;
    ELSEIF p_agrupar_por = 'MESERO' THEN
        SELECT
            CONCAT(e.nombre, ' ', e.apellido) AS Mesero,
            COUNT(DISTINCT p.id_pedido) AS Pedidos_Atendidos,
            SUM(f.total) AS Total_Vendido
        FROM FACTURA f
        INNER JOIN PEDIDO p ON f.id_pedido = p.id_pedido
        INNER JOIN EMPLEADO e ON p.id_empleado = e.id_empleado
        WHERE f.fecha_hora BETWEEN p_fecha_inicio AND p_fecha_fin AND f.estado = 'COBRADA'
        GROUP BY e.id_empleado, e.nombre, e.apellido
        ORDER BY Total_Vendido DESC;
    ELSE
        SELECT
            mp.nombre_metodo,
            COUNT(pg.id_pago) AS Transacciones,
            SUM(pg.monto) AS Total_Recaudado
        FROM PAGO pg
        INNER JOIN METODO_PAGO mp ON pg.id_metodo_pago = mp.id_metodo_pago
        INNER JOIN FACTURA f ON pg.id_factura = f.id_factura
        WHERE f.fecha_hora BETWEEN p_fecha_inicio AND p_fecha_fin AND f.estado = 'COBRADA'
        GROUP BY mp.nombre_metodo
        ORDER BY Total_Recaudado DESC;
    END IF;
END$$


-- =========================================
-- PROCEDIMIENTO sp_respaldo_registrar
-- El archivo lo genera la aplicación con mysqldump (MySQL no tiene BACKUP DATABASE);
-- este procedimiento deja constancia en el historial.
-- =========================================

CREATE PROCEDURE sp_respaldo_registrar(
    IN p_nombre_archivo VARCHAR(200),
    IN p_ruta_completa VARCHAR(460),
    IN p_id_empleado INT,
    IN p_tamano_bytes BIGINT,
    IN p_hash_sha256 CHAR(64),
    IN p_verificado TINYINT,
    IN p_resultado VARCHAR(500),
    OUT p_id_respaldo INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NULLIF(TRIM(p_nombre_archivo), '') IS NULL OR NULLIF(TRIM(p_ruta_completa), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50030, MESSAGE_TEXT = 'Debe indicar el archivo del respaldo.';
    END IF;

    START TRANSACTION;

    INSERT INTO RESPALDO_BD (nombre_archivo, ruta_completa, id_empleado, tamano_bytes, hash_sha256, verificado, resultado)
    VALUES (TRIM(p_nombre_archivo), TRIM(p_ruta_completa), p_id_empleado, p_tamano_bytes, LOWER(p_hash_sha256),
            COALESCE(p_verificado, 0), LEFT(p_resultado, 500));

    SET p_id_respaldo = LAST_INSERT_ID();

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_respaldo_marcar_verificacion
-- =========================================

CREATE PROCEDURE sp_respaldo_marcar_verificacion(
    IN p_id_respaldo INT,
    IN p_verificado TINYINT,
    IN p_resultado VARCHAR(500)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM RESPALDO_BD WHERE id_respaldo = p_id_respaldo) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50031, MESSAGE_TEXT = 'El respaldo indicado no existe en el historial.';
    END IF;

    START TRANSACTION;

    UPDATE RESPALDO_BD
    SET verificado = COALESCE(p_verificado, 0),
        resultado = LEFT(p_resultado, 500)
    WHERE id_respaldo = p_id_respaldo;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_sesion_abrir
-- Una sola sesión por empleado. Las que llevan más de p_minutos_inactividad sin
-- actividad se descartan (el navegador se cerró sin salir).
-- =========================================

CREATE PROCEDURE sp_sesion_abrir(
    IN p_id_empleado INT,
    IN p_token CHAR(64),
    IN p_direccion_ip VARCHAR(45),
    IN p_navegador VARCHAR(255),
    IN p_minutos_inactividad INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE v_abiertas INT;

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50200, MESSAGE_TEXT = 'Esta cuenta ya tiene una sesión abierta en otro navegador o equipo.';
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_id_empleado IS NULL OR NULLIF(TRIM(p_token), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50201, MESSAGE_TEXT = 'Faltan los datos de la sesión.';
    END IF;

    START TRANSACTION;

    DELETE FROM SESION_ACTIVA
    WHERE id_empleado = p_id_empleado
      AND ultima_actividad < NOW() - INTERVAL COALESCE(p_minutos_inactividad, 5) MINUTE;

    SELECT COUNT(*) INTO v_abiertas FROM SESION_ACTIVA WHERE id_empleado = p_id_empleado FOR UPDATE;

    IF v_abiertas > 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50200, MESSAGE_TEXT = 'Esta cuenta ya tiene una sesión abierta en otro navegador o equipo.';
    END IF;

    INSERT INTO SESION_ACTIVA (id_empleado, token, direccion_ip, navegador)
    VALUES (p_id_empleado, p_token, p_direccion_ip, LEFT(p_navegador, 255));

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_sesion_validar
-- =========================================

CREATE PROCEDURE sp_sesion_validar(
    IN p_id_empleado INT,
    IN p_token CHAR(64),
    OUT p_vigente TINYINT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SET p_vigente = EXISTS (SELECT 1 FROM SESION_ACTIVA WHERE id_empleado = p_id_empleado AND token = p_token);

    IF p_vigente = 1 THEN
        UPDATE SESION_ACTIVA
        SET ultima_actividad = NOW()
        WHERE id_empleado = p_id_empleado
          AND token = p_token
          AND ultima_actividad < NOW() - INTERVAL 30 SECOND;
    END IF;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_sesion_cerrar
-- p_token NULL cierra cualquier sesión del empleado (lo usa el administrador).
-- =========================================

CREATE PROCEDURE sp_sesion_cerrar(
    IN p_id_empleado INT,
    IN p_token CHAR(64)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    DELETE FROM SESION_ACTIVA
    WHERE id_empleado = p_id_empleado
      AND (p_token IS NULL OR token = p_token);

    COMMIT;
END$$


DELIMITER ;


-- =========================================
-- ROLES DE MYSQL
-- Los roles son del servidor (no de la base), por eso se crean con IF NOT EXISTS:
-- así el script se puede ejecutar otra vez sobre una base recreada.
-- =========================================

CREATE ROLE IF NOT EXISTS rol_administrador, rol_mesero, rol_cocinero, rol_cajero;


-- =========================================
-- PERMISOS DE CADA ROL
-- MySQL no tiene DENY: lo que un rol no debe hacer, simplemente no se le concede.
-- La auditoría solo admite SELECT e INSERT, incluso para el administrador.
-- RestauranteDB_seguridad (la llave de cifrado) no se concede a ningún rol.
-- =========================================

GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.ROL TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.PERMISO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.ROL_PERMISO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.ESTACION TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.CATEGORIA TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.METODO_PAGO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.EMPLEADO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.MESERO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.COCINERO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.CAJERO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.MESA TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.CLIENTE TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.PRODUCTO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.INSUMO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.RECETA TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.PEDIDO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.DETALLE_PEDIDO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.TURNO_CAJA TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.FACTURA TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.PAGO TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.ALERTA_STOCK TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.RESPALDO_BD TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.SESION_ACTIVA TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.TIEMPO_COCINA TO rol_administrador;
GRANT SELECT, INSERT, UPDATE, DELETE ON RestauranteDB.BITACORA_EVENTO TO rol_administrador;
GRANT SELECT, INSERT ON RestauranteDB.AUDITORIA_PEDIDO TO rol_administrador;
GRANT SELECT ON RestauranteDB.vw_menu_activo TO rol_administrador;
GRANT SELECT ON RestauranteDB.vw_mesas_estado TO rol_administrador;
GRANT SELECT ON RestauranteDB.vw_cola_cocina TO rol_administrador;
GRANT SELECT ON RestauranteDB.vw_factura_ticket TO rol_administrador;
-- Solo el administrador puede leer la cédula descifrada
GRANT SELECT ON RestauranteDB.vw_cliente TO rol_administrador;
GRANT SELECT ON RestauranteDB.vw_permisos_empleado TO rol_administrador;
GRANT EXECUTE, SHOW VIEW, TRIGGER, LOCK TABLES ON RestauranteDB.* TO rol_administrador;

GRANT SELECT ON RestauranteDB.MESA TO rol_mesero;
GRANT SELECT ON RestauranteDB.PRODUCTO TO rol_mesero;
GRANT SELECT ON RestauranteDB.CATEGORIA TO rol_mesero;
GRANT SELECT ON RestauranteDB.PEDIDO TO rol_mesero;
GRANT SELECT ON RestauranteDB.DETALLE_PEDIDO TO rol_mesero;
GRANT SELECT ON RestauranteDB.vw_menu_activo TO rol_mesero;
GRANT SELECT ON RestauranteDB.vw_mesas_estado TO rol_mesero;
GRANT UPDATE (estado) ON RestauranteDB.PEDIDO TO rol_mesero;
GRANT UPDATE (estado_cocina, fecha_actualizacion) ON RestauranteDB.DETALLE_PEDIDO TO rol_mesero;
GRANT INSERT ON RestauranteDB.BITACORA_EVENTO TO rol_mesero;
GRANT EXECUTE ON PROCEDURE RestauranteDB.sp_registrar_pedido TO rol_mesero;
GRANT EXECUTE ON PROCEDURE RestauranteDB.sp_agregar_items_pedido TO rol_mesero;

GRANT SELECT ON RestauranteDB.PEDIDO TO rol_cocinero;
GRANT SELECT ON RestauranteDB.DETALLE_PEDIDO TO rol_cocinero;
GRANT SELECT ON RestauranteDB.PRODUCTO TO rol_cocinero;
GRANT SELECT ON RestauranteDB.MESA TO rol_cocinero;
GRANT SELECT ON RestauranteDB.vw_cola_cocina TO rol_cocinero;
GRANT UPDATE (estado) ON RestauranteDB.PEDIDO TO rol_cocinero;
GRANT UPDATE (estado_cocina, fecha_actualizacion) ON RestauranteDB.DETALLE_PEDIDO TO rol_cocinero;
GRANT INSERT ON RestauranteDB.TIEMPO_COCINA TO rol_cocinero;
GRANT INSERT ON RestauranteDB.BITACORA_EVENTO TO rol_cocinero;

GRANT SELECT ON RestauranteDB.PEDIDO TO rol_cajero;
GRANT SELECT ON RestauranteDB.DETALLE_PEDIDO TO rol_cajero;
GRANT SELECT ON RestauranteDB.PRODUCTO TO rol_cajero;
GRANT SELECT ON RestauranteDB.MESA TO rol_cajero;
GRANT SELECT ON RestauranteDB.METODO_PAGO TO rol_cajero;
GRANT SELECT ON RestauranteDB.FACTURA TO rol_cajero;
GRANT SELECT ON RestauranteDB.PAGO TO rol_cajero;
GRANT SELECT ON RestauranteDB.TURNO_CAJA TO rol_cajero;
GRANT SELECT ON RestauranteDB.CAJERO TO rol_cajero;
GRANT SELECT (id_cliente, nombre, apellido) ON RestauranteDB.CLIENTE TO rol_cajero;
GRANT SELECT (id_empleado, nombre, apellido) ON RestauranteDB.EMPLEADO TO rol_cajero;
GRANT SELECT ON RestauranteDB.vw_mesas_estado TO rol_cajero;
GRANT SELECT ON RestauranteDB.vw_factura_ticket TO rol_cajero;
GRANT UPDATE (fecha_cierre, monto_final) ON RestauranteDB.TURNO_CAJA TO rol_cajero;
GRANT INSERT ON RestauranteDB.BITACORA_EVENTO TO rol_cajero;
GRANT EXECUTE ON PROCEDURE RestauranteDB.sp_turno_caja_insertar TO rol_cajero;
GRANT EXECUTE ON PROCEDURE RestauranteDB.sp_cobrar_cuenta TO rol_cajero;
GRANT EXECUTE ON PROCEDURE RestauranteDB.sp_anular_pedido TO rol_cajero;

GRANT SELECT ON RestauranteDB.vw_permisos_empleado TO rol_mesero, rol_cocinero, rol_cajero;
GRANT EXECUTE ON PROCEDURE RestauranteDB.sp_sesion_validar TO rol_mesero, rol_cocinero, rol_cajero;
GRANT EXECUTE ON PROCEDURE RestauranteDB.sp_sesion_cerrar TO rol_mesero, rol_cocinero, rol_cajero;


-- =========================================
-- USUARIO DE LA APLICACION
-- La aplicación puede conectarse con este usuario (DB_USERNAME=restaurante_app en .env).
-- Tiene los cuatro roles y entra con el de administrador; con DB_IMPERSONAR_ROLES=true,
-- las pantallas de mesero, cocina y caja cambian a su rol con SET ROLE durante la petición.
-- Se crea con una contraseña ALEATORIA que nadie conoce: php artisan restaurante:instalar
-- le asigna una nueva y la escribe en el .env. Para hacerlo a mano:
--   ALTER USER 'restaurante_app'@'localhost' IDENTIFIED BY '<una-contraseña-larga-y-única>';
-- =========================================

CREATE USER IF NOT EXISTS 'restaurante_app'@'localhost' IDENTIFIED BY RANDOM PASSWORD;

GRANT rol_administrador, rol_mesero, rol_cocinero, rol_cajero TO 'restaurante_app'@'localhost';

SET DEFAULT ROLE rol_administrador TO 'restaurante_app'@'localhost';
