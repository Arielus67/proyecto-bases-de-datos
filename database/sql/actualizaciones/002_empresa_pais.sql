-- =========================================================================
-- Actualización 002
--   País de la empresa (código ISO 3166-1 alfa-2). La dirección se elige en cascada:
--   país → provincia → cantón → distrito (Costa Rica) o se escribe a mano (otros países).
--
-- Se aplica con: php artisan restaurante:actualizar
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

ALTER TABLE EMPRESA
    ADD COLUMN pais CHAR(2) NOT NULL DEFAULT 'CR' AFTER sitio_web,
    ADD CONSTRAINT CK_EMPRESA_Pais CHECK (pais REGEXP '^[A-Z]{2}$');

DELIMITER $$

DROP PROCEDURE IF EXISTS sp_empresa_actualizar$$

CREATE PROCEDURE sp_empresa_actualizar(
    IN p_nombre_comercial VARCHAR(100),
    IN p_razon_social VARCHAR(150),
    IN p_tipo_identificacion VARCHAR(10),
    IN p_identificacion VARCHAR(20),
    IN p_actividad_economica VARCHAR(20),
    IN p_telefono VARCHAR(30),
    IN p_correo VARCHAR(100),
    IN p_sitio_web VARCHAR(150),
    IN p_pais CHAR(2),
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
    IF COALESCE(p_pais, '') NOT REGEXP '^[A-Z]{2}$' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50144, MESSAGE_TEXT = 'El país debe ser un código ISO de dos letras.';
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
        pais = p_pais,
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

DELIMITER ;
