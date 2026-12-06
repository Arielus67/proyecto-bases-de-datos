-- =========================================================================
-- Actualización 011
--   Los planes también se pagan con PayPal, en dólares (PayPal no acepta colones).
--
--   CONTRATACION.pasarela   ONVO (tarjeta, en colones) o PAYPAL (en dólares). En las de PayPal,
--                           sesion_pasarela guarda el id de la orden de PayPal y id_transaccion
--                           el de la captura.
--   CONTRATACION.idioma     es o en: idioma en que el cliente contrató; su comprobante va en ese idioma.
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

ALTER TABLE CONTRATACION
    ADD COLUMN pasarela VARCHAR(10) NOT NULL DEFAULT 'ONVO' AFTER moneda,
    ADD COLUMN idioma CHAR(2) NOT NULL DEFAULT 'es' AFTER pasarela;
