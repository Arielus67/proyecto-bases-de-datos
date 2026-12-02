-- =========================================================================
-- Actualización 007
--   Clientes desde la caja: el cajero busca clientes por nombre o cédula y registra
--   clientes nuevos al cobrar (para emitirles factura electrónica).
--
--   sp_cliente_buscar  Busca por cédula (exacta, con la huella cedula_hash) o por nombre.
--                      Devuelve solo los últimos 4 dígitos de la cédula: el cajero no lee
--                      cédulas completas ni la tabla CLIENTE entera.
--   Permisos           rol_cajero puede buscar, registrar clientes y guardar su consentimiento.
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

DROP PROCEDURE IF EXISTS sp_cliente_buscar;

DELIMITER $$

CREATE PROCEDURE sp_cliente_buscar(IN p_texto VARCHAR(100))
READS SQL DATA
SQL SECURITY DEFINER
BEGIN
    DECLARE v_texto VARCHAR(100) DEFAULT TRIM(COALESCE(p_texto, ''));
    DECLARE v_cedula VARCHAR(100) DEFAULT UPPER(REPLACE(REPLACE(TRIM(COALESCE(p_texto, '')), '-', ''), ' ', ''));
    DECLARE v_es_cedula TINYINT DEFAULT (v_cedula REGEXP '^[0-9]{9,12}$');

    IF CHAR_LENGTH(v_texto) < 3 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50104, MESSAGE_TEXT = 'Escriba al menos 3 letras o la cédula completa.';
    END IF;

    SELECT
        c.id_cliente,
        c.nombre,
        c.apellido,
        RIGHT(fn_descifrar_cedula(c.cedula), 4) AS cedula_final,
        c.correo
    FROM CLIENTE c
    WHERE c.fecha_anonimizacion IS NULL
      AND (
            (v_es_cedula = 1 AND c.cedula_hash = UNHEX(SHA2(v_cedula, 256)))
         OR (v_es_cedula = 0
             AND CONCAT(c.nombre, ' ', c.apellido) COLLATE utf8mb4_0900_ai_ci
                 LIKE CONCAT('%', v_texto, '%') COLLATE utf8mb4_0900_ai_ci)
      )
    ORDER BY c.apellido, c.nombre
    LIMIT 15;
END$$

DELIMITER ;

GRANT EXECUTE ON PROCEDURE {{BASE}}.sp_cliente_buscar TO rol_cajero;
GRANT EXECUTE ON PROCEDURE {{BASE}}.sp_cliente_insertar TO rol_cajero;
GRANT EXECUTE ON PROCEDURE {{BASE}}.sp_cliente_consentimiento TO rol_cajero;
