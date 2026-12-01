-- =========================================================================
-- Actualización 005
--   La pasarela de la página comercial pasa de Tilopay a ONVO Pay. ONVO confirma
--   cada cobro por su sesión de checkout (no por el número de orden), así que se
--   guarda el id de esa sesión para consultarla desde el servidor al volver el
--   cliente o al llegar el webhook.
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

ALTER TABLE CONTRATACION ADD COLUMN sesion_pasarela VARCHAR(64) NULL AFTER entorno_pasarela;

CREATE INDEX IX_CONTRATACION_Sesion ON CONTRATACION (sesion_pasarela);
