-- =========================================================================
-- Actualización 010
--   Modalidades de servicio: el sistema se adapta a cómo trabaja cada negocio.
--
--   EMPRESA.modo_operacion   RESTAURANTE (meseros toman pedidos por mesa) o MOSTRADOR (soda o
--                            cafetería: la caja registra lo que se vendió, sin mesas ni meseros).
--   EMPRESA.modo_cocina      PANTALLA (pantalla de cocina), COMANDERA (cada pedido se imprime en
--                            la impresora de la cocina o del bar) o SIN_COCINA (nada que preparar).
--   EMPRESA.venta_rapida     En un restaurante, permite además ventas de mostrador (para llevar).
--
--   PEDIDO.tipo_servicio     MESA o MOSTRADOR. Un pedido de mostrador no tiene mesa (id_mesa NULL)
--   PEDIDO.nombre_cliente    y puede llevar el nombre con que se llama al cliente cuando está listo.
--
--   COMANDA_IMPRESION        Cola de la comandera: una comanda por pedido, ronda y estación (cocina,
--                            bar...). La crea trg_detalle_pedido_comanda cuando el negocio trabaja
--                            con comandera; la pantalla /comandera la imprime y la marca impresa.
--
--   sp_venta_rapida          Registra y cobra una venta de mostrador en una sola transacción: descuenta
--                            el inventario, emite la factura (sin el 10 % de servicio, que solo se cobra
--                            en el servicio a la mesa) y guarda los pagos. Idempotente por token.
--   sp_cobrar_cuenta         Un pedido de mostrador (factura anulada y vuelta a cobrar) no lleva servicio.
--   sp_empresa_modalidad     Guarda la modalidad.
--
--   Permisos                 venta_rapida.usar (Administrador y Cajero) y comandera.usar
--                            (Administrador, Cocinero y Cajero).
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;


-- =========================================
-- EMPRESA: modalidad de servicio
-- =========================================

ALTER TABLE EMPRESA
    ADD COLUMN modo_operacion VARCHAR(12) NOT NULL DEFAULT 'RESTAURANTE',
    ADD COLUMN modo_cocina VARCHAR(12) NOT NULL DEFAULT 'PANTALLA',
    ADD COLUMN venta_rapida TINYINT NOT NULL DEFAULT 0,
    ADD CONSTRAINT CK_EMPRESA_ModoOperacion CHECK (modo_operacion IN ('RESTAURANTE', 'MOSTRADOR')),
    ADD CONSTRAINT CK_EMPRESA_ModoCocina CHECK (modo_cocina IN ('PANTALLA', 'COMANDERA', 'SIN_COCINA')),
    ADD CONSTRAINT CK_EMPRESA_VentaRapida CHECK (venta_rapida IN (0, 1));


-- =========================================
-- PEDIDO: pedidos de mostrador (sin mesa)
-- =========================================

ALTER TABLE PEDIDO
    MODIFY COLUMN id_mesa INT NULL,
    ADD COLUMN tipo_servicio VARCHAR(10) NOT NULL DEFAULT 'MESA' AFTER id_mesa,
    ADD COLUMN nombre_cliente VARCHAR(60) NULL AFTER tipo_servicio,
    ADD CONSTRAINT CK_PEDIDO_TipoServicio CHECK (tipo_servicio IN ('MESA', 'MOSTRADOR')),
    ADD CONSTRAINT CK_PEDIDO_MesaSegunTipo CHECK (
        (tipo_servicio = 'MESA' AND id_mesa IS NOT NULL) OR (tipo_servicio = 'MOSTRADOR' AND id_mesa IS NULL)
    );

CREATE INDEX IX_PEDIDO_TipoFecha ON PEDIDO (tipo_servicio, fecha_hora);


-- =========================================
-- COMANDA_IMPRESION: cola de la comandera
-- impresiones cuenta también las reimpresiones; fecha_impresion es la primera.
-- =========================================

CREATE TABLE COMANDA_IMPRESION (
    id_comanda INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    ronda INT NOT NULL,
    id_estacion INT NOT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_impresion DATETIME NULL,
    impresiones INT NOT NULL DEFAULT 0,

    CONSTRAINT UQ_COMANDA_PedidoRondaEstacion UNIQUE (id_pedido, ronda, id_estacion),
    CONSTRAINT CK_COMANDA_Ronda CHECK (ronda > 0),
    CONSTRAINT CK_COMANDA_Impresiones CHECK (impresiones >= 0),

    CONSTRAINT FK_COMANDA_PEDIDO
        FOREIGN KEY (id_pedido)
        REFERENCES PEDIDO(id_pedido),

    CONSTRAINT FK_COMANDA_ESTACION
        FOREIGN KEY (id_estacion)
        REFERENCES ESTACION(id_estacion),

    INDEX IX_COMANDA_Pendientes (fecha_impresion, fecha_creacion)
) ENGINE = InnoDB;


-- =========================================
-- PERMISOS NUEVOS
-- =========================================

INSERT INTO PERMISO (clave, modulo, descripcion)
VALUES
('venta_rapida.usar', 'Operación', 'Registrar ventas rápidas de mostrador'),
('comandera.usar', 'Operación', 'Imprimir comandas en la comandera');

INSERT INTO ROL_PERMISO (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso
FROM ROL r
JOIN PERMISO p ON p.clave IN ('venta_rapida.usar', 'comandera.usar')
WHERE r.nombre_rol = 'Administrador'
   OR (r.nombre_rol = 'Cajero' AND p.clave IN ('venta_rapida.usar', 'comandera.usar'))
   OR (r.nombre_rol = 'Cocinero' AND p.clave = 'comandera.usar');


-- =========================================
-- VISTAS: un pedido de mostrador no tiene mesa (LEFT JOIN)
-- =========================================

CREATE OR REPLACE VIEW vw_cola_cocina AS
SELECT
    dp.id_pedido,
    ped.estado AS estado_pedido,
    ped.fecha_hora AS fecha_pedido,
    ped.id_mesa,
    m.numero_mesa,
    ped.tipo_servicio,
    ped.nombre_cliente,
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
LEFT JOIN MESA m ON ped.id_mesa = m.id_mesa
WHERE dp.estado_cocina IN ('PENDIENTE', 'PREPARANDO')
  AND (ped.estado IN ('ABIERTO', 'EN_PREPARACION')
       OR (ped.tipo_servicio = 'MOSTRADOR' AND ped.estado = 'FACTURADO'));

CREATE OR REPLACE VIEW vw_factura_ticket AS
SELECT
    f.numero_factura,
    f.fecha_hora,
    m.numero_mesa,
    p.id_pedido,
    p.tipo_servicio,
    p.nombre_cliente,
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
LEFT JOIN MESA m ON p.id_mesa = m.id_mesa
INNER JOIN EMPLEADO emp ON f.id_empleado = emp.id_empleado;


DELIMITER $$

-- =========================================
-- TRIGGER trg_detalle_pedido_comanda
-- Con comandera, cada línea nueva deja en cola la comanda de su pedido, ronda y estación.
-- Corre con los privilegios de quien lo definió: el mesero no necesita permiso sobre la tabla.
-- =========================================

CREATE TRIGGER trg_detalle_pedido_comanda
AFTER INSERT ON DETALLE_PEDIDO
FOR EACH ROW
BEGIN
    IF NEW.estado_cocina <> 'CANCELADO'
       AND (SELECT modo_cocina FROM EMPRESA WHERE id_empresa = 1) = 'COMANDERA' THEN
        INSERT INTO COMANDA_IMPRESION (id_pedido, ronda, id_estacion)
        SELECT NEW.id_pedido, NEW.ronda, p.id_estacion
        FROM PRODUCTO p
        WHERE p.id_producto = NEW.id_producto
        ON DUPLICATE KEY UPDATE id_comanda = id_comanda;
    END IF;
END$$


-- =========================================
-- PROCEDIMIENTO sp_empresa_modalidad
-- =========================================

CREATE PROCEDURE sp_empresa_modalidad(
    IN p_modo_operacion VARCHAR(12),
    IN p_modo_cocina VARCHAR(12),
    IN p_venta_rapida TINYINT
)
MODIFIES SQL DATA
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_modo_operacion NOT IN ('RESTAURANTE', 'MOSTRADOR') OR p_modo_operacion IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50300, MESSAGE_TEXT = 'La forma de trabajo del negocio no es válida.';
    END IF;
    IF p_modo_cocina NOT IN ('PANTALLA', 'COMANDERA', 'SIN_COCINA') OR p_modo_cocina IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50301, MESSAGE_TEXT = 'La forma de enviar los pedidos a cocina no es válida.';
    END IF;

    START TRANSACTION;

    UPDATE EMPRESA
    SET modo_operacion = p_modo_operacion,
        modo_cocina = p_modo_cocina,
        -- En una soda o cafetería la venta de mostrador es la forma de vender
        venta_rapida = IF(p_modo_operacion = 'MOSTRADOR', 1, IF(COALESCE(p_venta_rapida, 0) = 1, 1, 0))
    WHERE id_empresa = 1;

    COMMIT;
END$$


-- =========================================
-- PROCEDIMIENTO sp_venta_rapida
-- Venta de mostrador: pedido sin mesa, factura y pagos en una sola transacción.
-- Idempotente: con el mismo token devuelve la venta ya registrada sin repetirla.
-- p_json_lineas: [{"id_producto": 3, "cantidad": 2, "notas": "sin hielo"}, ...]
-- p_json_pagos:  [{"id_metodo_pago": 1, "monto": 5000, "referencia": null}, ...]
-- Las líneas quedan PENDIENTE si el negocio tiene pantalla de cocina (la cocina las ve) y
-- ENTREGADO con comandera o sin cocina (la comandera imprime la comanda igual).
-- =========================================

CREATE PROCEDURE sp_venta_rapida(
    IN p_token_idempotencia VARCHAR(100),
    IN p_id_cajero INT,
    IN p_nombre_cliente VARCHAR(60),
    IN p_id_cliente INT,
    IN p_descuento DECIMAL(10,2),
    IN p_json_lineas LONGTEXT,
    IN p_json_pagos LONGTEXT,
    OUT p_id_pedido INT,
    OUT p_numero_factura VARCHAR(50)
)
MODIFIES SQL DATA
proc: BEGIN
    DECLARE v_descuento DECIMAL(10,2) DEFAULT COALESCE(p_descuento, 0);
    DECLARE v_subtotal DECIMAL(10,2);
    DECLARE v_id_turno INT;
    DECLARE v_monto_descuento DECIMAL(10,2);
    DECLARE v_base_imponible DECIMAL(10,2);
    DECLARE v_iva DECIMAL(10,2);
    DECLARE v_total DECIMAL(10,2);
    DECLARE v_total_pagado DECIMAL(12,2);
    DECLARE v_id_factura INT;
    DECLARE v_tasa_iva DECIMAL(5,2) DEFAULT 13.00;
    DECLARE v_modo_cocina VARCHAR(12) DEFAULT 'PANTALLA';
    DECLARE v_faltante VARCHAR(100);
    DECLARE v_bloqueados INT;

    DECLARE EXIT HANDLER FOR 1062
    BEGIN
        ROLLBACK;
        SET p_id_pedido = (SELECT id_pedido FROM PEDIDO WHERE token_idempotencia = p_token_idempotencia);
        SET p_numero_factura = (SELECT numero_factura FROM FACTURA WHERE id_pedido = p_id_pedido);

        IF p_id_pedido IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50310, MESSAGE_TEXT = 'No se pudo registrar la venta: se repitió un dato único. Intente de nuevo.';
        END IF;
    END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    -- Reintento del mismo envío (doble clic, red lenta): la venta ya existe
    SET p_id_pedido = (SELECT id_pedido FROM PEDIDO WHERE token_idempotencia = p_token_idempotencia);

    IF p_id_pedido IS NOT NULL THEN
        SET p_numero_factura = (SELECT numero_factura FROM FACTURA WHERE id_pedido = p_id_pedido);
        LEAVE proc;
    END IF;

    IF NULLIF(TRIM(p_token_idempotencia), '') IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50040, MESSAGE_TEXT = 'Falta el identificador de la solicitud (token).';
    END IF;
    IF v_descuento < 0 OR v_descuento > 100 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50049, MESSAGE_TEXT = 'El descuento debe estar entre 0 y 100 %.';
    END IF;
    IF COALESCE(JSON_VALID(p_json_lineas), 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50041, MESSAGE_TEXT = 'Las líneas de la venta no tienen un formato válido.';
    END IF;
    IF JSON_TYPE(p_json_lineas) <> 'ARRAY' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50041, MESSAGE_TEXT = 'Las líneas de la venta no tienen un formato válido.';
    END IF;
    IF COALESCE(JSON_VALID(p_json_pagos), 0) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50050, MESSAGE_TEXT = 'Los pagos no tienen un formato válido.';
    END IF;
    IF JSON_TYPE(p_json_pagos) <> 'ARRAY' THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50050, MESSAGE_TEXT = 'Los pagos no tienen un formato válido.';
    END IF;
    IF fn_tiene_permiso(p_id_cajero, 'venta_rapida.usar') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50311, MESSAGE_TEXT = 'El empleado no está activo o no tiene permiso para registrar ventas de mostrador.';
    END IF;
    IF p_id_cliente IS NOT NULL AND NOT EXISTS (SELECT 1 FROM CLIENTE WHERE id_cliente = p_id_cliente) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50054, MESSAGE_TEXT = 'El cliente indicado no existe.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_venta_lineas;
    CREATE TEMPORARY TABLE tmp_venta_lineas (
        orden INT NOT NULL,
        id_producto INT NULL,
        cantidad INT NULL,
        notas VARCHAR(200) NULL,
        precio DECIMAL(10,2) NULL
    );

    INSERT INTO tmp_venta_lineas (orden, id_producto, cantidad, notas)
    SELECT jt.orden, jt.id_producto, jt.cantidad, NULLIF(TRIM(LEFT(jt.notas, 200)), '')
    FROM JSON_TABLE(p_json_lineas, '$[*]' COLUMNS (
        orden FOR ORDINALITY,
        id_producto INT PATH '$.id_producto' NULL ON ERROR,
        cantidad INT PATH '$.cantidad' NULL ON ERROR,
        notas VARCHAR(1000) PATH '$.notas' NULL ON ERROR)) jt;

    IF NOT EXISTS (SELECT 1 FROM tmp_venta_lineas) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50042, MESSAGE_TEXT = 'La venta debe tener al menos un producto.';
    END IF;
    IF EXISTS (SELECT 1 FROM tmp_venta_lineas WHERE cantidad IS NULL OR cantidad < 1 OR cantidad > 999) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50043, MESSAGE_TEXT = 'Cada producto debe tener una cantidad entre 1 y 999.';
    END IF;

    UPDATE tmp_venta_lineas l
    INNER JOIN PRODUCTO p ON p.id_producto = l.id_producto AND p.activo = 1
    SET l.precio = p.precio;

    IF EXISTS (SELECT 1 FROM tmp_venta_lineas WHERE precio IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50045, MESSAGE_TEXT = 'Uno de los productos no existe o ya no está disponible.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_venta_pagos;
    CREATE TEMPORARY TABLE tmp_venta_pagos (
        id_metodo_pago INT NULL,
        monto DECIMAL(10,2) NULL,
        referencia VARCHAR(100) NULL
    );

    INSERT INTO tmp_venta_pagos (id_metodo_pago, monto, referencia)
    SELECT jt.id_metodo_pago, jt.monto, NULLIF(TRIM(LEFT(jt.referencia, 100)), '')
    FROM JSON_TABLE(p_json_pagos, '$[*]' COLUMNS (
        id_metodo_pago INT PATH '$.id_metodo_pago' NULL ON ERROR,
        monto DECIMAL(10,2) PATH '$.monto' NULL ON ERROR,
        referencia VARCHAR(1000) PATH '$.referencia' NULL ON ERROR)) jt;

    IF NOT EXISTS (SELECT 1 FROM tmp_venta_pagos) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50051, MESSAGE_TEXT = 'Debe registrar al menos un pago.';
    END IF;
    IF EXISTS (SELECT 1 FROM tmp_venta_pagos WHERE monto IS NULL OR monto <= 0) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50052, MESSAGE_TEXT = 'Cada pago debe tener un monto mayor que cero.';
    END IF;
    IF EXISTS (SELECT 1 FROM tmp_venta_pagos pg
               WHERE NOT EXISTS (SELECT 1 FROM METODO_PAGO mp WHERE mp.id_metodo_pago = pg.id_metodo_pago)) THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50053, MESSAGE_TEXT = 'Uno de los métodos de pago no existe.';
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_venta_requerido;
    CREATE TEMPORARY TABLE tmp_venta_requerido (
        id_insumo INT PRIMARY KEY,
        cantidad DECIMAL(14,2) NOT NULL
    );

    INSERT INTO tmp_venta_requerido (id_insumo, cantidad)
    SELECT r.id_insumo, SUM(l.cantidad * r.cantidad)
    FROM tmp_venta_lineas l
    INNER JOIN RECETA r ON r.id_producto = l.id_producto
    GROUP BY r.id_insumo;

    SELECT tasa_iva, modo_cocina INTO v_tasa_iva, v_modo_cocina FROM EMPRESA WHERE id_empresa = 1;

    START TRANSACTION;

    SELECT id_turno INTO v_id_turno
    FROM TURNO_CAJA
    WHERE id_empleado = p_id_cajero AND fecha_cierre IS NULL
    FOR UPDATE;

    IF v_id_turno IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50004, MESSAGE_TEXT = 'El cajero no tiene un turno de caja abierto.';
    END IF;

    -- Bloquea los insumos de la receta antes de revisar el stock (lectura actual, no instantánea)
    SELECT COUNT(*) INTO v_bloqueados
    FROM INSUMO
    WHERE id_insumo IN (SELECT id_insumo FROM tmp_venta_requerido)
    FOR UPDATE;

    SELECT i.nombre_insumo INTO v_faltante
    FROM INSUMO i
    INNER JOIN tmp_venta_requerido q ON q.id_insumo = i.id_insumo
    WHERE i.stock_actual < q.cantidad
    ORDER BY i.nombre_insumo
    LIMIT 1
    FOR UPDATE;

    IF v_faltante IS NOT NULL THEN
        SET @mensaje_error = CONCAT('Stock insuficiente de ', v_faltante, ' para completar la venta.');
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50002, MESSAGE_TEXT = @mensaje_error;
    END IF;

    UPDATE INSUMO i
    INNER JOIN tmp_venta_requerido q ON q.id_insumo = i.id_insumo
    SET i.stock_actual = i.stock_actual - q.cantidad;

    SET v_subtotal = (SELECT SUM(cantidad * precio) FROM tmp_venta_lineas);

    INSERT INTO PEDIDO (token_idempotencia, id_mesa, tipo_servicio, nombre_cliente, id_empleado, observaciones, subtotal)
    VALUES (TRIM(p_token_idempotencia), NULL, 'MOSTRADOR', NULLIF(TRIM(LEFT(p_nombre_cliente, 60)), ''), p_id_cajero, NULL, v_subtotal);

    SET p_id_pedido = LAST_INSERT_ID();

    INSERT INTO DETALLE_PEDIDO (id_pedido, num_linea, id_producto, cantidad, precio_unitario, notas, ronda, estado_cocina)
    SELECT p_id_pedido, ROW_NUMBER() OVER (ORDER BY orden), id_producto, cantidad, precio, notas, 1,
           IF(v_modo_cocina = 'PANTALLA', 'PENDIENTE', 'ENTREGADO')
    FROM tmp_venta_lineas;

    -- Mostrador: IVA sí; el impuesto de servicio (10 %) solo se cobra en el servicio a la mesa
    SET v_monto_descuento = ROUND(v_subtotal * (v_descuento / 100.00), 2);
    SET v_base_imponible = v_subtotal - v_monto_descuento;
    SET v_iva = ROUND(v_base_imponible * v_tasa_iva / 100.00, 2);
    SET v_total = v_base_imponible + v_iva;

    SET v_total_pagado = (SELECT SUM(monto) FROM tmp_venta_pagos);

    IF v_total_pagado < v_total THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50005, MESSAGE_TEXT = 'El monto acumulado de pagos es inferior al total de la factura.';
    END IF;

    SET p_numero_factura = CONCAT('FAC-', LPAD(p_id_pedido, 8, '0'));

    INSERT INTO FACTURA (numero_factura, id_pedido, id_cliente, id_empleado, id_turno, subtotal, descuento, impuesto_ventas, servicio, total, vuelto)
    VALUES (p_numero_factura, p_id_pedido, p_id_cliente, p_id_cajero, v_id_turno, v_subtotal, v_monto_descuento, v_iva, 0, v_total, v_total_pagado - v_total);

    SET v_id_factura = LAST_INSERT_ID();

    INSERT INTO PAGO (id_factura, id_metodo_pago, monto, referencia)
    SELECT v_id_factura, id_metodo_pago, monto, referencia
    FROM tmp_venta_pagos;

    UPDATE PEDIDO SET estado = 'FACTURADO' WHERE id_pedido = p_id_pedido;

    COMMIT;

    DROP TEMPORARY TABLE IF EXISTS tmp_venta_lineas;
    DROP TEMPORARY TABLE IF EXISTS tmp_venta_pagos;
    DROP TEMPORARY TABLE IF EXISTS tmp_venta_requerido;
END$$


-- =========================================
-- PROCEDIMIENTO sp_cobrar_cuenta
-- Igual que en la actualización 001; un pedido de mostrador no tiene mesa que bloquear ni
-- lleva impuesto de servicio.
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
    DECLARE v_tipo_servicio VARCHAR(10);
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

    SELECT id_mesa, tipo_servicio INTO v_id_mesa, v_tipo_servicio FROM PEDIDO WHERE id_pedido = p_id_pedido;

    START TRANSACTION;

    -- Mismo orden de bloqueo que sp_registrar_pedido y sp_anular_pedido (mesa y luego pedido)
    IF v_id_mesa IS NOT NULL THEN
        SELECT id_mesa INTO v_id_mesa FROM MESA WHERE id_mesa = v_id_mesa FOR UPDATE;
    END IF;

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

    IF v_tipo_servicio = 'MOSTRADOR' THEN
        SET v_tasa_servicio = 0;
    END IF;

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

    IF v_id_mesa IS NOT NULL THEN
        UPDATE MESA SET estado = 'DISPONIBLE' WHERE id_mesa = v_id_mesa;
    END IF;

    COMMIT;

    DROP TEMPORARY TABLE IF EXISTS tmp_cobro_pagos;
END$$


-- =========================================
-- PROCEDIMIENTO sp_reporte_ventas
-- Las ventas de mostrador no tienen mesa (LEFT JOIN): la columna «Lugar» dice «Mesa 4» o
-- «Mostrador». Agrupación nueva MODALIDAD: cuánto se vende en mesas y cuánto en mostrador.
-- =========================================

DROP PROCEDURE IF EXISTS sp_reporte_ventas$$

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
    IF p_agrupar_por IS NULL OR p_agrupar_por NOT IN ('FACTURA', 'DIA', 'PRODUCTO', 'MESERO', 'PAGO', 'MODALIDAD') THEN
        SIGNAL SQLSTATE '45000' SET MYSQL_ERRNO = 50057, MESSAGE_TEXT = 'Agrupación no válida. Use FACTURA, DIA, PRODUCTO, MESERO, PAGO o MODALIDAD.';
    END IF;

    IF p_agrupar_por = 'FACTURA' THEN
        SELECT
            f.numero_factura AS Factura,
            f.fecha_hora AS Fecha_Hora,
            COALESCE(CONCAT('Mesa ', m.numero_mesa), 'Mostrador') AS Lugar,
            CONCAT(cj.nombre, ' ', cj.apellido) AS Cajero,
            f.subtotal AS Subtotal,
            f.descuento AS Descuento,
            f.impuesto_ventas AS IVA,
            f.servicio AS Servicio,
            f.total AS Total
        FROM FACTURA f
        INNER JOIN PEDIDO p ON f.id_pedido = p.id_pedido
        LEFT JOIN MESA m ON p.id_mesa = m.id_mesa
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
    ELSEIF p_agrupar_por = 'MODALIDAD' THEN
        SELECT
            IF(p.tipo_servicio = 'MOSTRADOR', 'Mostrador', 'Mesas') AS Modalidad,
            COUNT(f.id_factura) AS Total_Facturas,
            SUM(f.subtotal) AS Subtotal_Acumulado,
            SUM(f.servicio) AS Servicio_Acumulado,
            SUM(f.total) AS Venta_Total
        FROM FACTURA f
        INNER JOIN PEDIDO p ON f.id_pedido = p.id_pedido
        WHERE f.fecha_hora BETWEEN p_fecha_inicio AND p_fecha_fin AND f.estado = 'COBRADA'
        GROUP BY IF(p.tipo_servicio = 'MOSTRADOR', 'Mostrador', 'Mesas')
        ORDER BY Venta_Total DESC;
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

DELIMITER ;


-- =========================================
-- PRIVILEGIOS
-- La comandera corre con rol_cocinero (la cocina o el bar imprime sus comandas).
-- La caja entrega los pedidos de mostrador que la cocina dejó listos.
-- =========================================

GRANT SELECT, INSERT, UPDATE ON {{BASE}}.COMANDA_IMPRESION TO rol_administrador;
GRANT SELECT ON {{BASE}}.COMANDA_IMPRESION TO rol_cocinero;
GRANT UPDATE (fecha_impresion, impresiones) ON {{BASE}}.COMANDA_IMPRESION TO rol_cocinero;
GRANT SELECT ON {{BASE}}.ESTACION TO rol_cocinero;
GRANT SELECT (id_empleado, nombre, apellido) ON {{BASE}}.EMPLEADO TO rol_cocinero;
GRANT SELECT ON {{BASE}}.CATEGORIA TO rol_cajero;
GRANT UPDATE (estado_cocina, fecha_actualizacion) ON {{BASE}}.DETALLE_PEDIDO TO rol_cajero;
GRANT EXECUTE ON PROCEDURE {{BASE}}.sp_cobrar_cuenta TO rol_cajero;
GRANT EXECUTE ON PROCEDURE {{BASE}}.sp_venta_rapida TO rol_cajero;
GRANT SELECT ON {{BASE}}.vw_cola_cocina TO rol_administrador, rol_cocinero;
GRANT SELECT ON {{BASE}}.vw_factura_ticket TO rol_administrador, rol_cajero;
