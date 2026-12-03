-- =========================================================================
-- Actualización 009
--   Permiso para aplicar descuentos al cobrar (auditoría de seguridad AUD-05).
--
--   caja.descuento   Sin él, la caja cobra sin descuento. El Administrador lo recibe;
--                    para que un cajero pueda dar descuentos, se agrega a su rol.
--
-- Se aplica con: php artisan restaurante:actualizar
-- =========================================================================

INSERT INTO PERMISO (clave, modulo, descripcion)
VALUES
('caja.descuento', 'Operación', 'Aplicar descuentos al cobrar');

INSERT INTO ROL_PERMISO (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso
FROM ROL r
JOIN PERMISO p ON p.clave = 'caja.descuento'
WHERE r.nombre_rol = 'Administrador';
