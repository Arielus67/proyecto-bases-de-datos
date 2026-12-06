-- =========================================================================
-- Actualización 012
--   El restaurante trabaja en su país (Costa Rica, Panamá, Nicaragua, Honduras, El Salvador o
--   Guatemala): EMPRESA.pais y EMPRESA.moneda ya existían; al elegir el país en la bienvenida
--   se fijan la moneda, las tasas de impuesto y servicio y las formas de pago (config/paises.php).
--
--   EMPRESA.tipo_cambio   Tipo de cambio del dólar fijado por el administrador para recibir
--                         dólares en caja. NULL: se usa el automático, que se baja cada día.
--
--   sp_empresa_pais         Guarda país, moneda y tasas.
--   sp_empresa_tipo_cambio  Guarda (o quita, con NULL) el tipo de cambio propio.
-- =========================================================================

ALTER TABLE EMPRESA
    ADD COLUMN tipo_cambio DECIMAL(12,4) NULL,
    ADD CONSTRAINT CK_EMPRESA_TipoCambio CHECK (tipo_cambio IS NULL OR tipo_cambio > 0);

DELIMITER $$

DROP PROCEDURE IF EXISTS sp_empresa_pais$$

CREATE PROCEDURE sp_empresa_pais(
    IN p_pais CHAR(2),
    IN p_moneda CHAR(3),
    IN p_tasa_iva DECIMAL(5,2),
    IN p_tasa_servicio DECIMAL(5,2)
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF COALESCE(p_pais, '') NOT REGEXP '^[A-Z]{2}$' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50144, MESSAGE_TEXT = 'El país debe ser un código ISO de dos letras.';
    END IF;
    IF COALESCE(p_moneda, '') NOT REGEXP '^[A-Z]{3}$' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50145, MESSAGE_TEXT = 'La moneda debe ser un código ISO de tres letras.';
    END IF;
    IF p_tasa_iva IS NULL OR p_tasa_iva < 0 OR p_tasa_iva > 100
       OR p_tasa_servicio IS NULL OR p_tasa_servicio < 0 OR p_tasa_servicio > 100 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50142, MESSAGE_TEXT = 'Las tasas deben estar entre 0 y 100 %.';
    END IF;

    START TRANSACTION;

    UPDATE EMPRESA
    -- MySQL asigna de izquierda a derecha: el tipo de cambio se revisa antes de cambiar la moneda
    -- (el propio era de la moneda anterior)
    SET tipo_cambio = IF(moneda = p_moneda, tipo_cambio, NULL),
        pais = p_pais,
        moneda = p_moneda,
        tasa_iva = p_tasa_iva,
        tasa_servicio = p_tasa_servicio
    WHERE id_empresa = 1;

    COMMIT;
END$$

DROP PROCEDURE IF EXISTS sp_empresa_tipo_cambio$$

CREATE PROCEDURE sp_empresa_tipo_cambio(
    IN p_tipo_cambio DECIMAL(12,4)
)
MODIFIES SQL DATA
BEGIN
    IF p_tipo_cambio IS NOT NULL AND (p_tipo_cambio <= 0 OR p_tipo_cambio > 100000) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50146, MESSAGE_TEXT = 'El tipo de cambio debe ser mayor que cero.';
    END IF;

    UPDATE EMPRESA SET tipo_cambio = p_tipo_cambio WHERE id_empresa = 1;
END$$

DELIMITER ;
