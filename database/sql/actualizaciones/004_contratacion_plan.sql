-- =========================================================================
-- Actualización 004
--   Contrataciones de planes desde la página comercial («/»), pagadas con tarjeta
--   en el formulario seguro de Tilopay. El número de tarjeta nunca llega a esta
--   base: solo se guardan el resumen calculado en el servidor, los datos de
--   contacto del restaurante y la respuesta de Tilopay (autorización y últimos
--   dígitos que Tilopay devuelve).
--
--   El estado pasa de PENDIENTE a PAGADA o RECHAZADA solo después de consultar
--   la transacción en Tilopay desde el servidor (nunca por los parámetros del retorno).
--
--   Solo rol_administrador (rol por defecto de la conexión de la aplicación, que
--   atiende a los visitantes sin sesión) tiene acceso.
--
-- Se aplica con: php artisan restaurante:actualizar
-- {{BASE}} se reemplaza por el nombre de la base al aplicar el script.
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

CREATE TABLE CONTRATACION (
    id_contratacion INT AUTO_INCREMENT PRIMARY KEY,
    numero_orden VARCHAR(40) NOT NULL,
    plan VARCHAR(30) NOT NULL,
    periodo VARCHAR(10) NOT NULL,
    usuarios_extra INT NOT NULL DEFAULT 0,
    moneda CHAR(3) NOT NULL DEFAULT 'USD',
    subtotal DECIMAL(10,2) NOT NULL,
    iva DECIMAL(10,2) NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    nombre_restaurante VARCHAR(100) NOT NULL,
    nombre_contacto VARCHAR(60) NOT NULL,
    apellido_contacto VARCHAR(60) NOT NULL,
    correo VARCHAR(100) NOT NULL,
    telefono VARCHAR(30) NOT NULL,
    provincia VARCHAR(5) NOT NULL,
    direccion VARCHAR(150) NOT NULL,
    estado VARCHAR(12) NOT NULL DEFAULT 'PENDIENTE',
    autorizacion VARCHAR(40) NULL,
    id_transaccion VARCHAR(40) NULL,
    ultimos_digitos CHAR(4) NULL,
    respuesta_pasarela VARCHAR(255) NULL,
    entorno_pasarela VARCHAR(10) NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_pago DATETIME NULL,
    CONSTRAINT UQ_CONTRATACION_Orden UNIQUE (numero_orden),
    CONSTRAINT CK_CONTRATACION_Periodo CHECK (periodo IN ('mensual', 'anual')),
    CONSTRAINT CK_CONTRATACION_Estado CHECK (estado IN ('PENDIENTE', 'PAGADA', 'RECHAZADA')),
    CONSTRAINT CK_CONTRATACION_Extra CHECK (usuarios_extra BETWEEN 0 AND 120),
    CONSTRAINT CK_CONTRATACION_Total CHECK (total > 0 AND total = subtotal + iva)
);

CREATE INDEX IX_CONTRATACION_Estado ON CONTRATACION (estado, fecha_creacion);

GRANT SELECT, INSERT, UPDATE ON {{BASE}}.CONTRATACION TO rol_administrador;
