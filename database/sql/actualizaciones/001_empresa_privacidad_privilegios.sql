-- =========================================================================
-- Actualización 001
--   1. Configuración de la empresa (EMPRESA): nombre, datos fiscales, contacto, logo y tasas.
--   2. sp_cobrar_cuenta toma el IVA y el servicio de EMPRESA (antes 13 % y 10 % fijos).
--   3. Protección de datos de clientes (Ley 8968): consentimiento, anonimización y
--      depuración de datos antiguos.
--   4. Menos privilegios para rol_administrador: no borra facturas ni pagos y no altera la
--      bitácora (solo la depura sp_depurar_datos).
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;


-- =========================================
-- TABLA EMPRESA (una sola fila, id_empresa = 1)
-- =========================================

CREATE TABLE EMPRESA (
    id_empresa TINYINT PRIMARY KEY DEFAULT 1,
    nombre_comercial VARCHAR(100) NOT NULL,
    razon_social VARCHAR(150),
    tipo_identificacion VARCHAR(10) NOT NULL DEFAULT 'JURIDICA',
    identificacion VARCHAR(20),
    actividad_economica VARCHAR(20),
    telefono VARCHAR(30),
    correo VARCHAR(100),
    sitio_web VARCHAR(150),
    provincia VARCHAR(50),
    canton VARCHAR(50),
    distrito VARCHAR(50),
    direccion VARCHAR(255),
    logo VARCHAR(255),
    moneda CHAR(3) NOT NULL DEFAULT 'CRC',
    tasa_iva DECIMAL(5,2) NOT NULL DEFAULT 13.00,
    tasa_servicio DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    mensaje_ticket VARCHAR(255),
    responsable_datos VARCHAR(150),
    correo_privacidad VARCHAR(100),
    dias_retencion_bitacora INT NOT NULL DEFAULT 365,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT CK_EMPRESA_Unica CHECK (id_empresa = 1),
    CONSTRAINT CK_EMPRESA_TipoId CHECK (tipo_identificacion IN ('FISICA', 'JURIDICA', 'DIMEX', 'NITE')),
    CONSTRAINT CK_EMPRESA_Iva CHECK (tasa_iva BETWEEN 0 AND 100),
    CONSTRAINT CK_EMPRESA_Servicio CHECK (tasa_servicio BETWEEN 0 AND 100),
    CONSTRAINT CK_EMPRESA_Retencion CHECK (dias_retencion_bitacora BETWEEN 30 AND 3650)
) ENGINE = InnoDB;

INSERT INTO EMPRESA (id_empresa, nombre_comercial, mensaje_ticket)
VALUES (1, 'La Cuchara de Luisón', '¡Gracias por su visita!');


-- =========================================
-- CLIENTE: consentimiento y anonimización
-- =========================================

ALTER TABLE CLIENTE
    ADD COLUMN fecha_consentimiento DATETIME NULL,
    ADD COLUMN fecha_anonimizacion DATETIME NULL;

DROP VIEW IF EXISTS vw_cliente;
CREATE SQL SECURITY DEFINER VIEW vw_cliente AS
SELECT
    c.id_cliente,
    fn_descifrar_cedula(c.cedula) AS cedula,
    c.nombre,
    c.apellido,
    c.telefono,
    c.correo,
    c.fecha_consentimiento,
    c.fecha_anonimizacion
FROM CLIENTE c;


-- =========================================
-- PERMISOS NUEVOS (el rol Administrador los recibe)
-- =========================================

INSERT INTO PERMISO (clave, modulo, descripcion)
VALUES
('empresa.configurar', 'Empresa', 'Cambiar el nombre, los datos fiscales, el logo y las tasas de la empresa'),
('clientes.privacidad', 'Clientes', 'Exportar y anonimizar los datos personales de un cliente');

INSERT INTO ROL_PERMISO (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso
FROM ROL r
JOIN PERMISO p ON p.clave IN ('empresa.configurar', 'clientes.privacidad')
WHERE r.nombre_rol = 'Administrador';


DELIMITER $$

-- =========================================
-- PROCEDIMIENTO sp_empresa_actualizar
-- =========================================

CREATE PROCEDURE sp_empresa_actualizar(
    IN p_nombre_comercial VARCHAR(100),
    IN p_razon_social VARCHAR(150),
    IN p_tipo_identificacion VARCHAR(10),
    IN p_identificacion VARCHAR(20),
    IN p_actividad_economica VARCHAR(20),
    IN p_telefono VARCHAR(30),
    IN p_correo VARCHAR(100),
    IN p_sitio_web VARCHAR(150),
    IN p_provincia VARCHAR(50),
    IN p_canton VARCHAR(50),
    IN p_distrito VARCHAR(50),
    IN p_direccion VARCHAR(255),
    IN p_logo VARCHAR(255),
    IN p_tasa_iva DECIMAL(5,2),
    IN p_tasa_servicio DECIMAL(5,2),
    IN p_mensaje_ticket VARCHAR(255),
    IN p_responsable_datos VARCHAR(150),
    IN p_correo_privacidad VARCHAR(100),
    IN p_dias_retencion_bitacora INT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF TRIM(COALESCE(p_nombre_comercial, '')) = '' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50140, MESSAGE_TEXT = 'El nombre comercial es obligatorio.';
    END IF;
    IF COALESCE(p_tipo_identificacion, '') NOT IN ('FISICA', 'JURIDICA', 'DIMEX', 'NITE') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50141, MESSAGE_TEXT = 'El tipo de identificación no es válido.';
    END IF;
    IF p_tasa_iva IS NULL OR p_tasa_iva < 0 OR p_tasa_iva > 100
       OR p_tasa_servicio IS NULL OR p_tasa_servicio < 0 OR p_tasa_servicio > 100 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50142, MESSAGE_TEXT = 'Las tasas deben estar entre 0 y 100 %.';
    END IF;
    IF p_dias_retencion_bitacora IS NULL OR p_dias_retencion_bitacora < 30 OR p_dias_retencion_bitacora > 3650 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50143, MESSAGE_TEXT = 'La retención de la bitácora debe estar entre 30 y 3650 días.';
    END IF;

    START TRANSACTION;

    INSERT INTO EMPRESA (id_empresa, nombre_comercial) VALUES (1, TRIM(p_nombre_comercial))
    ON DUPLICATE KEY UPDATE id_empresa = id_empresa;

    UPDATE EMPRESA
    SET nombre_comercial = TRIM(p_nombre_comercial),
        razon_social = NULLIF(TRIM(p_razon_social), ''),
        tipo_identificacion = p_tipo_identificacion,
        identificacion = NULLIF(TRIM(p_identificacion), ''),
        actividad_economica = NULLIF(TRIM(p_actividad_economica), ''),
        telefono = NULLIF(TRIM(p_telefono), ''),
        correo = NULLIF(TRIM(p_correo), ''),
        sitio_web = NULLIF(TRIM(p_sitio_web), ''),
        provincia = NULLIF(TRIM(p_provincia), ''),
        canton = NULLIF(TRIM(p_canton), ''),
        distrito = NULLIF(TRIM(p_distrito), ''),
        direccion = NULLIF(TRIM(p_direccion), ''),
        logo = NULLIF(TRIM(p_logo), ''),
        tasa_iva = p_tasa_iva,
        tasa_servicio = p_tasa_servicio,
        mensaje_ticket = NULLIF(TRIM(p_mensaje_ticket), ''),
        responsable_datos = NULLIF(TRIM(p_responsable_datos), ''),
        correo_privacidad = NULLIF(TRIM(p_correo_privacidad), ''),
        dias_retencion_bitacora = p_dias_retencion_bitacora
    WHERE id_empresa = 1;

    INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado)
    VALUES ('EMPRESA_ACTUALIZADA', CONCAT('Datos de la empresa actualizados (IVA ', p_tasa_iva, ' %, servicio ', p_tasa_servicio, ' %).'), @app_id_empleado);

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cliente_consentimiento
-- Registra (o retira) la aceptación del aviso de privacidad.
-- =========================================

CREATE PROCEDURE sp_cliente_consentimiento(IN p_id_cliente INT, IN p_acepta TINYINT)
MODIFIES SQL DATA
BEGIN
    IF NOT EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cliente no existe.';
    END IF;

    UPDATE CLIENTE
    SET fecha_consentimiento = CASE
            WHEN p_acepta = 1 THEN COALESCE(fecha_consentimiento, NOW())
            ELSE NULL
        END
    WHERE id_cliente = p_id_cliente;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cliente_anonimizar
-- Atiende el derecho de supresión sin romper la contabilidad: borra nombre, cédula,
-- teléfono y correo, y conserva las facturas (que siguen apuntando al cliente anónimo).
-- =========================================

CREATE PROCEDURE sp_cliente_anonimizar(IN p_id_cliente INT)
MODIFIES SQL DATA
BEGIN
    DECLARE v_marca VARCHAR(20);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF NOT EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50101, MESSAGE_TEXT = 'El cliente no existe.';
    END IF;
    IF EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente AND fecha_anonimizacion IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50103, MESSAGE_TEXT = 'El cliente ya fue anonimizado.';
    END IF;

    SET v_marca = CONCAT('ANON-', p_id_cliente);

    START TRANSACTION;

    UPDATE CLIENTE
    SET cedula = fn_cifrar_cedula(v_marca),
        cedula_hash = UNHEX(SHA2(v_marca, 256)),
        nombre = 'Cliente',
        apellido = 'anonimizado',
        telefono = NULL,
        correo = NULL,
        fecha_consentimiento = NULL,
        fecha_anonimizacion = NOW()
    WHERE id_cliente = p_id_cliente;

    INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado)
    VALUES ('CLIENTE_ANONIMIZADO', CONCAT('Cliente #', p_id_cliente, ' anonimizado por solicitud de supresión.'), @app_id_empleado);

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_depurar_datos
-- Política de retención: borra la bitácora más antigua que EMPRESA.dias_retencion_bitacora
-- y las sesiones sin actividad desde hace más de un día. Es la única vía para borrar la
-- bitácora (la cuenta de la aplicación ya no tiene DELETE sobre ella).
-- =========================================

CREATE PROCEDURE sp_depurar_datos(OUT p_bitacora_borrada INT, OUT p_sesiones_borradas INT)
MODIFIES SQL DATA
BEGIN
    DECLARE v_dias INT DEFAULT 365;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SELECT dias_retencion_bitacora INTO v_dias FROM EMPRESA WHERE id_empresa = 1;

    START TRANSACTION;

    DELETE FROM BITACORA_EVENTO WHERE fecha_hora < NOW() - INTERVAL v_dias DAY;
    SET p_bitacora_borrada = ROW_COUNT();

    DELETE FROM SESION_ACTIVA WHERE ultima_actividad < NOW() - INTERVAL 1 DAY;
    SET p_sesiones_borradas = ROW_COUNT();

    INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado)
    VALUES ('DEPURACION', CONCAT('Retención aplicada: ', p_bitacora_borrada, ' eventos de más de ', v_dias, ' días y ', p_sesiones_borradas, ' sesiones vencidas.'), NULL);

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cobrar_cuenta (las tasas salen de EMPRESA)
-- =========================================

DROP PROCEDURE IF EXISTS sp_cobrar_cuenta$$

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
    DECLARE v_tasa_iva DECIMAL(5,2) DEFAULT 13.00;
    DECLARE v_tasa_servicio DECIMAL(5,2) DEFAULT 10.00;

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
    SELECT tasa_iva, tasa_servicio INTO v_tasa_iva, v_tasa_servicio FROM EMPRESA WHERE id_empresa = 1;

    SET v_iva = ROUND(v_base_imponible * v_tasa_iva / 100.00, 2);
    SET v_servicio = ROUND(v_base_imponible * v_tasa_servicio / 100.00, 2);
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

DELIMITER ;


-- =========================================
-- PRIVILEGIOS
-- EMPRESA la leen todos los roles (ticket, caja, encabezados); solo se cambia con
-- sp_empresa_actualizar. Las facturas, los pagos y la bitácora ya no se pueden borrar ni
-- modificar desde la cuenta de la aplicación.
-- =========================================

GRANT SELECT ON {{BASE}}.EMPRESA TO rol_administrador, rol_mesero, rol_cocinero, rol_cajero;
GRANT SELECT ON {{BASE}}.vw_cliente TO rol_administrador;
GRANT EXECUTE ON PROCEDURE {{BASE}}.sp_cobrar_cuenta TO rol_cajero;

REVOKE IF EXISTS DELETE ON {{BASE}}.FACTURA FROM rol_administrador;
REVOKE IF EXISTS DELETE ON {{BASE}}.PAGO FROM rol_administrador;
REVOKE IF EXISTS UPDATE, DELETE ON {{BASE}}.BITACORA_EVENTO FROM rol_administrador;
