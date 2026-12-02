-- =========================================================================
-- Actualización 006
--   Factura electrónica de Hacienda (comprobantes v4.4).
--
--   FE_CONFIGURACION   Credenciales del ATV y llave criptográfica (.p12) del emisor. Va en
--                      una tabla aparte de EMPRESA porque EMPRESA la leen todos los roles;
--                      esta solo el administrador. Los secretos llegan ya cifrados por la
--                      aplicación (APP_KEY), que no viaja dentro de los respaldos.
--   PRODUCTO.cabys     Código CABYS (13 dígitos) obligatorio en cada línea del comprobante.
--   CONSECUTIVO_FE     Último número usado por tipo de documento, sucursal y terminal.
--   COMPROBANTE_ELECTRONICO
--                      Lo fiscal de cada FACTURA (tiquete, factura o nota de crédito): clave,
--                      consecutivo, XML firmado, respuesta de Hacienda, estado del envío y
--                      cuándo se le envió al cliente por correo.
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

CREATE TABLE FE_CONFIGURACION (
    id_configuracion TINYINT PRIMARY KEY DEFAULT 1,
    activa TINYINT(1) NOT NULL DEFAULT 0,
    ambiente VARCHAR(10) NOT NULL DEFAULT 'sandbox',
    usuario_atv VARCHAR(150) NULL,
    clave_atv TEXT NULL,
    llave_p12 MEDIUMTEXT NULL,
    pin_p12 TEXT NULL,
    certificado_titular VARCHAR(255) NULL,
    certificado_vence DATETIME NULL,
    sucursal CHAR(3) NOT NULL DEFAULT '001',
    terminal CHAR(5) NOT NULL DEFAULT '00001',
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT CK_FE_CONFIGURACION_Unica CHECK (id_configuracion = 1),
    CONSTRAINT CK_FE_CONFIGURACION_Activa CHECK (activa IN (0, 1)),
    CONSTRAINT CK_FE_CONFIGURACION_Ambiente CHECK (ambiente IN ('sandbox', 'produccion')),
    CONSTRAINT CK_FE_CONFIGURACION_Sucursal CHECK (sucursal REGEXP '^[0-9]{3}$'),
    CONSTRAINT CK_FE_CONFIGURACION_Terminal CHECK (terminal REGEXP '^[0-9]{5}$')
) ENGINE = InnoDB;

INSERT INTO FE_CONFIGURACION (id_configuracion) VALUES (1);

ALTER TABLE PRODUCTO
    ADD COLUMN cabys CHAR(13) NULL AFTER foto,
    ADD CONSTRAINT CK_PRODUCTO_Cabys CHECK (cabys IS NULL OR cabys REGEXP '^[0-9]{13}$');

-- CABYS del menú de ejemplo (script 3), tomados del catálogo de Hacienda (api.hacienda.go.cr/fe/cabys).
-- Cada restaurante revisa los de su propio menú en Productos.
UPDATE PRODUCTO SET cabys = '6331000000000'   -- Suministro de comida, servicio de restaurante con mesero
WHERE cabys IS NULL AND nombre_producto IN ('Casado con pollo', 'Casado con bistec', 'Arroz con pollo', 'Gallo pinto con huevo', 'Patacones', 'Tres leches');
UPDATE PRODUCTO SET cabys = '6340001000100'   -- Café caliente, vendido en restaurantes
WHERE cabys IS NULL AND nombre_producto = 'Café chorreado';
UPDATE PRODUCTO SET cabys = '6340002020200'   -- Bebidas naturales preparadas en agua, vendidas en restaurantes
WHERE cabys IS NULL AND nombre_producto = 'Refresco natural';

CREATE TABLE CONSECUTIVO_FE (
    tipo CHAR(2) NOT NULL,
    sucursal CHAR(3) NOT NULL,
    terminal CHAR(5) NOT NULL,
    ultimo BIGINT NOT NULL DEFAULT 0,

    PRIMARY KEY (tipo, sucursal, terminal),
    CONSTRAINT CK_CONSECUTIVO_FE_Tipo CHECK (tipo IN ('01', '03', '04')),
    CONSTRAINT CK_CONSECUTIVO_FE_Ultimo CHECK (ultimo BETWEEN 0 AND 9999999999)
) ENGINE = InnoDB;

CREATE TABLE COMPROBANTE_ELECTRONICO (
    id_comprobante INT AUTO_INCREMENT PRIMARY KEY,
    id_factura INT NOT NULL,
    tipo CHAR(2) NOT NULL,
    clave CHAR(50) NOT NULL,
    consecutivo CHAR(20) NOT NULL,
    fecha_emision DATETIME NOT NULL,
    ambiente VARCHAR(10) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
    total DECIMAL(18,5) NOT NULL DEFAULT 0,
    receptor_nombre VARCHAR(100) NULL,
    receptor_correo VARCHAR(160) NULL,
    correo_enviado DATETIME NULL,
    xml_firmado MEDIUMTEXT NULL,
    xml_respuesta MEDIUMTEXT NULL,
    detalle_estado VARCHAR(1000) NULL,
    intentos INT NOT NULL DEFAULT 0,
    proximo_intento DATETIME NULL,
    id_referencia INT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT UQ_COMPROBANTE_Clave UNIQUE (clave),
    CONSTRAINT UQ_COMPROBANTE_Consecutivo UNIQUE (consecutivo),
    -- Cada factura tiene a lo sumo un comprobante de venta y una nota de crédito
    CONSTRAINT UQ_COMPROBANTE_FacturaTipo UNIQUE (id_factura, tipo),
    CONSTRAINT CK_COMPROBANTE_Tipo CHECK (tipo IN ('01', '03', '04')),
    CONSTRAINT CK_COMPROBANTE_Estado CHECK (estado IN ('PENDIENTE', 'ENVIADO', 'ACEPTADO', 'RECHAZADO', 'ERROR')),
    CONSTRAINT CK_COMPROBANTE_Ambiente CHECK (ambiente IN ('sandbox', 'produccion')),
    CONSTRAINT CK_COMPROBANTE_Referencia CHECK (tipo <> '03' OR id_referencia IS NOT NULL),

    CONSTRAINT FK_COMPROBANTE_FACTURA
        FOREIGN KEY (id_factura)
        REFERENCES FACTURA(id_factura),

    CONSTRAINT FK_COMPROBANTE_REFERENCIA
        FOREIGN KEY (id_referencia)
        REFERENCES COMPROBANTE_ELECTRONICO(id_comprobante)
) ENGINE = InnoDB;

CREATE INDEX IX_COMPROBANTE_Cola ON COMPROBANTE_ELECTRONICO (estado, proximo_intento);

-- La aplicación se conecta con rol_administrador como rol por defecto; los demás roles no
-- ven las credenciales de Hacienda.
GRANT SELECT, INSERT, UPDATE ON {{BASE}}.FE_CONFIGURACION TO rol_administrador;
GRANT SELECT, INSERT, UPDATE ON {{BASE}}.CONSECUTIVO_FE TO rol_administrador;
GRANT SELECT, INSERT, UPDATE ON {{BASE}}.COMPROBANTE_ELECTRONICO TO rol_administrador;
GRANT SELECT ON {{BASE}}.COMPROBANTE_ELECTRONICO TO rol_cajero;
