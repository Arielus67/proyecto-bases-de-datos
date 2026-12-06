-- =========================================================================
-- Actualización 013
--   Se contrata desde cualquier país de Centroamérica (config/paises.php).
--
--   CONTRATACION.pais        Código ISO del país del restaurante (CR, PA, NI, HN, SV o GT).
--   CONTRATACION.provincia   Sigue siendo el código ISO 3166-2 de la provincia o departamento
--                            (p. ej. CR-H, GT-01, PA-10): cabe en sus 5 caracteres.
--
-- En la plataforma multiempresa, empresas:preparar agrega la misma columna a la base central.
-- Se aplica con: php artisan restaurante:actualizar
-- =========================================================================

ALTER TABLE CONTRATACION
    ADD COLUMN pais CHAR(2) NOT NULL DEFAULT 'CR' AFTER telefono;
