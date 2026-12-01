-- =========================================================================
-- La Cuchara de Luisón - RestauranteDB
-- Script 1 de 3: ESTRUCTURA (MySQL 8.0.16 o superior)
--
-- Ejecutar con el cliente de MySQL (o MySQL Workbench) con un usuario administrador:
--   mysql -u root -p < 1_RestauranteDB_estructura.sql
-- =========================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;


-- =========================================
-- LLAVE DE CIFRADO DE DATOS PERSONALES
-- La cédula de los clientes se cifra con AES-256 (funciones fn_cifrar_cedula /
-- fn_descifrar_cedula del script 2). La llave se genera al azar en cada instalación y
-- vive en un esquema aparte, RestauranteDB_seguridad: ningún rol de la aplicación tiene
-- permiso sobre él; solo lo leen esas funciones (SQL SECURITY DEFINER).
-- Los respaldos de RestauranteDB no incluyen la llave: con un respaldo robado, las
-- cédulas no se pueden descifrar en otro servidor.
-- =========================================

CREATE DATABASE RestauranteDB_seguridad
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_as_ci;

CREATE TABLE RestauranteDB_seguridad.LLAVE_CIFRADO (
    id_llave TINYINT PRIMARY KEY,
    llave VARBINARY(32) NOT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT CK_LLAVE_CIFRADO_Unica CHECK (id_llave = 1)
) ENGINE = InnoDB;

INSERT INTO RestauranteDB_seguridad.LLAVE_CIFRADO (id_llave, llave) VALUES (1, RANDOM_BYTES(32));


-- =========================================
-- BASE DE DATOS DEL RESTAURANTE
-- utf8mb4_0900_as_ci: distingue tildes ("Cafe" y "Café" son distintos) pero no mayúsculas.
-- =========================================

CREATE DATABASE RestauranteDB
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_as_ci;

USE RestauranteDB;


-- =========================================
-- TABLA ROL
-- =========================================

CREATE TABLE ROL (
    id_rol INT AUTO_INCREMENT PRIMARY KEY,
    nombre_rol VARCHAR(50) NOT NULL,

    CONSTRAINT UQ_ROL_Nombre UNIQUE (nombre_rol)
) ENGINE = InnoDB;


-- =========================================
-- TABLA PERMISO
-- =========================================

CREATE TABLE PERMISO (
    id_permiso INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(60) NOT NULL,
    modulo VARCHAR(50) NOT NULL,
    descripcion VARCHAR(150) NOT NULL,

    CONSTRAINT UQ_PERMISO_Clave UNIQUE (clave)
) ENGINE = InnoDB;


-- =========================================
-- TABLA ROL_PERMISO
-- =========================================

CREATE TABLE ROL_PERMISO (
    id_rol INT NOT NULL,
    id_permiso INT NOT NULL,

    PRIMARY KEY (id_rol, id_permiso),

    CONSTRAINT FK_ROL_PERMISO_ROL
        FOREIGN KEY (id_rol)
        REFERENCES ROL(id_rol)
        ON DELETE CASCADE,

    CONSTRAINT FK_ROL_PERMISO_PERMISO
        FOREIGN KEY (id_permiso)
        REFERENCES PERMISO(id_permiso)
        ON DELETE CASCADE
) ENGINE = InnoDB;


-- =========================================
-- TABLA ESTACION
-- =========================================

CREATE TABLE ESTACION (
    id_estacion INT AUTO_INCREMENT PRIMARY KEY,
    nombre_estacion VARCHAR(50) NOT NULL,

    CONSTRAINT UQ_ESTACION_Nombre UNIQUE (nombre_estacion)
) ENGINE = InnoDB;


-- =========================================
-- TABLA CATEGORIA
-- =========================================

CREATE TABLE CATEGORIA (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    nombre_categoria VARCHAR(50) NOT NULL,
    descripcion VARCHAR(200),

    CONSTRAINT UQ_CATEGORIA_Nombre UNIQUE (nombre_categoria)
) ENGINE = InnoDB;


-- =========================================
-- TABLA METODO_PAGO
-- =========================================

CREATE TABLE METODO_PAGO (
    id_metodo_pago INT AUTO_INCREMENT PRIMARY KEY,
    nombre_metodo VARCHAR(50) NOT NULL,

    CONSTRAINT UQ_METODO_PAGO_Nombre UNIQUE (nombre_metodo)
) ENGINE = InnoDB;


-- =========================================
-- TABLA EMPLEADO
-- =========================================

CREATE TABLE EMPLEADO (
    id_empleado INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    correo VARCHAR(100) NOT NULL,
    contrasena_hash VARCHAR(255) NOT NULL,
    id_rol INT NOT NULL,
    fecha_ingreso DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    activo TINYINT(1) NOT NULL DEFAULT 1,

    CONSTRAINT UQ_EMPLEADO_Correo UNIQUE (correo),
    CONSTRAINT CK_EMPLEADO_Activo CHECK (activo IN (0, 1)),

    CONSTRAINT FK_EMPLEADO_ROL
        FOREIGN KEY (id_rol)
        REFERENCES ROL(id_rol)
) ENGINE = InnoDB;


-- =========================================
-- TABLA MESERO (subclase de EMPLEADO)
-- =========================================

CREATE TABLE MESERO (
    id_empleado INT PRIMARY KEY,
    zona_asignada VARCHAR(50) NOT NULL,

    CONSTRAINT FK_MESERO_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
        ON DELETE CASCADE
) ENGINE = InnoDB;


-- =========================================
-- TABLA COCINERO (subclase de EMPLEADO)
-- =========================================

CREATE TABLE COCINERO (
    id_empleado INT PRIMARY KEY,
    id_estacion INT NOT NULL,
    especialidad VARCHAR(50) NOT NULL,

    CONSTRAINT FK_COCINERO_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
        ON DELETE CASCADE,

    CONSTRAINT FK_COCINERO_ESTACION
        FOREIGN KEY (id_estacion)
        REFERENCES ESTACION(id_estacion)
) ENGINE = InnoDB;


-- =========================================
-- TABLA CAJERO (subclase de EMPLEADO)
-- =========================================

CREATE TABLE CAJERO (
    id_empleado INT PRIMARY KEY,
    codigo_caja VARCHAR(20) NOT NULL,

    CONSTRAINT UQ_CAJERO_Codigo UNIQUE (codigo_caja),

    CONSTRAINT FK_CAJERO_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
        ON DELETE CASCADE
) ENGINE = InnoDB;


-- =========================================
-- TABLA MESA
-- =========================================

CREATE TABLE MESA (
    id_mesa INT AUTO_INCREMENT PRIMARY KEY,
    numero_mesa INT NOT NULL,
    capacidad INT NOT NULL,
    zona VARCHAR(50) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'DISPONIBLE',

    CONSTRAINT UQ_MESA_Numero UNIQUE (numero_mesa),
    CONSTRAINT CK_MESA_Capacidad CHECK (capacidad > 0),
    CONSTRAINT CK_MESA_Estado CHECK (estado IN ('DISPONIBLE', 'OCUPADA', 'RESERVADA', 'MANTENIMIENTO'))
) ENGINE = InnoDB;


-- =========================================
-- TABLA CLIENTE
-- =========================================

CREATE TABLE CLIENTE (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    -- Cédula cifrada con AES-256 (fn_cifrar_cedula). Cifrada no se puede comparar,
    -- por eso se guarda además su huella SHA2-256, que es la que garantiza que no se repita.
    cedula VARBINARY(256) NOT NULL,
    cedula_hash BINARY(32) NOT NULL,
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    telefono VARCHAR(20),
    correo VARCHAR(100),

    CONSTRAINT UQ_CLIENTE_CedulaHash UNIQUE (cedula_hash)
) ENGINE = InnoDB;


-- =========================================
-- TABLA PRODUCTO
-- =========================================

CREATE TABLE PRODUCTO (
    id_producto INT AUTO_INCREMENT PRIMARY KEY,
    nombre_producto VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255),
    precio DECIMAL(10,2) NOT NULL,
    id_categoria INT NOT NULL,
    id_estacion INT NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    foto VARCHAR(255),

    CONSTRAINT UQ_PRODUCTO_Nombre UNIQUE (nombre_producto),
    CONSTRAINT CK_PRODUCTO_Precio CHECK (precio >= 0),
    CONSTRAINT CK_PRODUCTO_Activo CHECK (activo IN (0, 1)),

    CONSTRAINT FK_PRODUCTO_CATEGORIA
        FOREIGN KEY (id_categoria)
        REFERENCES CATEGORIA(id_categoria),

    CONSTRAINT FK_PRODUCTO_ESTACION
        FOREIGN KEY (id_estacion)
        REFERENCES ESTACION(id_estacion)
) ENGINE = InnoDB;


-- =========================================
-- TABLA INSUMO
-- =========================================

CREATE TABLE INSUMO (
    id_insumo INT AUTO_INCREMENT PRIMARY KEY,
    nombre_insumo VARCHAR(100) NOT NULL,
    unidad_medida VARCHAR(20) NOT NULL,
    stock_actual DECIMAL(10,2) NOT NULL,
    stock_minimo DECIMAL(10,2) NOT NULL,
    costo_unitario DECIMAL(10,2) NOT NULL,

    CONSTRAINT UQ_INSUMO_Nombre UNIQUE (nombre_insumo),
    CONSTRAINT CK_INSUMO_StockActual CHECK (stock_actual >= 0),
    CONSTRAINT CK_INSUMO_StockMinimo CHECK (stock_minimo >= 0),
    CONSTRAINT CK_INSUMO_Costo CHECK (costo_unitario >= 0)
) ENGINE = InnoDB;


-- =========================================
-- TABLA RECETA (N:M entre PRODUCTO e INSUMO)
-- =========================================

CREATE TABLE RECETA (
    id_producto INT NOT NULL,
    id_insumo INT NOT NULL,
    cantidad DECIMAL(10,2) NOT NULL,

    PRIMARY KEY (id_producto, id_insumo),

    CONSTRAINT CK_RECETA_Cantidad CHECK (cantidad > 0),

    CONSTRAINT FK_RECETA_PRODUCTO
        FOREIGN KEY (id_producto)
        REFERENCES PRODUCTO(id_producto)
        ON DELETE CASCADE,

    CONSTRAINT FK_RECETA_INSUMO
        FOREIGN KEY (id_insumo)
        REFERENCES INSUMO(id_insumo)
) ENGINE = InnoDB;


-- =========================================
-- TABLA PEDIDO
-- mesa_activa es una columna calculada: vale id_mesa mientras el pedido sigue abierto y
-- NULL cuando se factura o anula. Con su índice único, una mesa no puede tener dos
-- pedidos activos a la vez (MySQL no tiene índices filtrados con WHERE).
-- =========================================

CREATE TABLE PEDIDO (
    id_pedido INT AUTO_INCREMENT PRIMARY KEY,
    token_idempotencia VARCHAR(100) NOT NULL,
    id_mesa INT NOT NULL,
    id_empleado INT NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado VARCHAR(20) NOT NULL DEFAULT 'ABIERTO',
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
    observaciones VARCHAR(255),
    anulado_por INT,
    motivo_anulacion VARCHAR(255),
    mesa_activa INT GENERATED ALWAYS AS (
        CASE WHEN estado IN ('ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO') THEN id_mesa END
    ) STORED,

    CONSTRAINT UQ_PEDIDO_Token UNIQUE (token_idempotencia),
    CONSTRAINT UQ_PEDIDO_MesaAbierta UNIQUE (mesa_activa),
    CONSTRAINT CK_PEDIDO_Estado CHECK (estado IN ('ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO', 'FACTURADO', 'ANULADO')),
    CONSTRAINT CK_PEDIDO_Subtotal CHECK (subtotal >= 0),
    CONSTRAINT CK_PEDIDO_Anulacion CHECK (estado <> 'ANULADO' OR (anulado_por IS NOT NULL AND motivo_anulacion IS NOT NULL)),

    CONSTRAINT FK_PEDIDO_MESA
        FOREIGN KEY (id_mesa)
        REFERENCES MESA(id_mesa),

    CONSTRAINT FK_PEDIDO_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado),

    CONSTRAINT FK_PEDIDO_EMPLEADO_ANULA
        FOREIGN KEY (anulado_por)
        REFERENCES EMPLEADO(id_empleado)
) ENGINE = InnoDB;


-- =========================================
-- TABLA DETALLE_PEDIDO
-- ronda: 1 para las líneas con que se abrió el pedido; cada vez que el mesero agrega
-- productos a la misma mesa se crea una ronda nueva. fecha_envio es la hora en que la
-- línea llegó a cocina (con ella se mide el tiempo de espera en la pantalla de cocina).
-- =========================================

CREATE TABLE DETALLE_PEDIDO (
    id_pedido INT NOT NULL,
    num_linea INT NOT NULL,
    id_producto INT NOT NULL,
    cantidad INT NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    estado_cocina VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
    notas VARCHAR(200),
    ronda INT NOT NULL DEFAULT 1,
    fecha_envio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id_pedido, num_linea),

    CONSTRAINT CK_DETALLE_PEDIDO_Cantidad CHECK (cantidad > 0),
    CONSTRAINT CK_DETALLE_PEDIDO_Precio CHECK (precio_unitario >= 0),
    CONSTRAINT CK_DETALLE_PEDIDO_Ronda CHECK (ronda > 0),
    CONSTRAINT CK_DETALLE_PEDIDO_Estado CHECK (estado_cocina IN ('PENDIENTE', 'PREPARANDO', 'LISTO', 'ENTREGADO', 'CANCELADO')),

    CONSTRAINT FK_DETALLE_PEDIDO_PEDIDO
        FOREIGN KEY (id_pedido)
        REFERENCES PEDIDO(id_pedido)
        ON DELETE CASCADE,

    CONSTRAINT FK_DETALLE_PEDIDO_PRODUCTO
        FOREIGN KEY (id_producto)
        REFERENCES PRODUCTO(id_producto)
) ENGINE = InnoDB;


-- =========================================
-- TABLA TURNO_CAJA
-- turno_abierto vale id_empleado mientras el turno no se cierra: con su índice único
-- un cajero solo puede tener un turno abierto a la vez.
-- =========================================

CREATE TABLE TURNO_CAJA (
    id_turno INT AUTO_INCREMENT PRIMARY KEY,
    id_empleado INT NOT NULL,
    fecha_apertura DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_cierre DATETIME,
    monto_inicial DECIMAL(10,2) NOT NULL,
    monto_final DECIMAL(10,2),
    turno_abierto INT GENERATED ALWAYS AS (
        CASE WHEN fecha_cierre IS NULL THEN id_empleado END
    ) STORED,

    CONSTRAINT UQ_TURNO_CAJA_Abierto UNIQUE (turno_abierto),
    CONSTRAINT CK_TURNO_CAJA_MontoInicial CHECK (monto_inicial >= 0),
    CONSTRAINT CK_TURNO_CAJA_MontoFinal CHECK (monto_final >= 0),
    CONSTRAINT CK_TURNO_CAJA_Cierre CHECK (fecha_cierre IS NULL OR (fecha_cierre >= fecha_apertura AND monto_final IS NOT NULL)),

    CONSTRAINT FK_TURNO_CAJA_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
) ENGINE = InnoDB;


-- =========================================
-- TABLA FACTURA
-- =========================================

CREATE TABLE FACTURA (
    id_factura INT AUTO_INCREMENT PRIMARY KEY,
    numero_factura VARCHAR(50) NOT NULL,
    id_pedido INT NOT NULL,
    id_cliente INT,
    id_empleado INT NOT NULL,
    id_turno INT NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subtotal DECIMAL(10,2) NOT NULL,
    descuento DECIMAL(10,2) NOT NULL DEFAULT 0,
    impuesto_ventas DECIMAL(10,2) NOT NULL,
    servicio DECIMAL(10,2) NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    vuelto DECIMAL(10,2) NOT NULL DEFAULT 0,
    estado VARCHAR(20) NOT NULL DEFAULT 'COBRADA',
    anulada_por INT,
    motivo_anulacion VARCHAR(255),
    fecha_anulacion DATETIME,

    CONSTRAINT UQ_FACTURA_Numero UNIQUE (numero_factura),
    CONSTRAINT UQ_FACTURA_Pedido UNIQUE (id_pedido),
    CONSTRAINT CK_FACTURA_Montos CHECK (subtotal >= 0 AND descuento >= 0 AND impuesto_ventas >= 0 AND servicio >= 0 AND total >= 0 AND vuelto >= 0),
    CONSTRAINT CK_FACTURA_Estado CHECK (estado IN ('COBRADA', 'ANULADA')),
    CONSTRAINT CK_FACTURA_Total CHECK (descuento <= subtotal AND total = subtotal - descuento + impuesto_ventas + servicio),
    CONSTRAINT CK_FACTURA_Anulacion CHECK (estado <> 'ANULADA' OR (anulada_por IS NOT NULL AND motivo_anulacion IS NOT NULL AND fecha_anulacion IS NOT NULL)),

    CONSTRAINT FK_FACTURA_PEDIDO
        FOREIGN KEY (id_pedido)
        REFERENCES PEDIDO(id_pedido),

    CONSTRAINT FK_FACTURA_CLIENTE
        FOREIGN KEY (id_cliente)
        REFERENCES CLIENTE(id_cliente),

    CONSTRAINT FK_FACTURA_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado),

    CONSTRAINT FK_FACTURA_TURNO_CAJA
        FOREIGN KEY (id_turno)
        REFERENCES TURNO_CAJA(id_turno),

    CONSTRAINT FK_FACTURA_EMPLEADO_ANULA
        FOREIGN KEY (anulada_por)
        REFERENCES EMPLEADO(id_empleado)
) ENGINE = InnoDB;


-- =========================================
-- TABLA PAGO
-- =========================================

CREATE TABLE PAGO (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_factura INT NOT NULL,
    id_metodo_pago INT NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    referencia VARCHAR(100),
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT CK_PAGO_Monto CHECK (monto > 0),

    CONSTRAINT FK_PAGO_FACTURA
        FOREIGN KEY (id_factura)
        REFERENCES FACTURA(id_factura),

    CONSTRAINT FK_PAGO_METODO_PAGO
        FOREIGN KEY (id_metodo_pago)
        REFERENCES METODO_PAGO(id_metodo_pago)
) ENGINE = InnoDB;


-- =========================================
-- TABLA AUDITORIA_PEDIDO
-- =========================================

CREATE TABLE AUDITORIA_PEDIDO (
    id_auditoria INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    accion VARCHAR(20) NOT NULL,
    usuario_bd VARCHAR(100) NOT NULL DEFAULT (USER()),
    id_empleado INT,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado_anterior VARCHAR(20),
    estado_nuevo VARCHAR(20),
    subtotal_anterior DECIMAL(10,2),
    subtotal_nuevo DECIMAL(10,2)
) ENGINE = InnoDB;


-- =========================================
-- TABLA ALERTA_STOCK
-- =========================================

CREATE TABLE ALERTA_STOCK (
    id_alerta INT AUTO_INCREMENT PRIMARY KEY,
    id_insumo INT NOT NULL,
    stock_actual DECIMAL(10,2) NOT NULL,
    stock_minimo DECIMAL(10,2) NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendida TINYINT(1) NOT NULL DEFAULT 0,

    CONSTRAINT CK_ALERTA_STOCK_Atendida CHECK (atendida IN (0, 1)),

    CONSTRAINT FK_ALERTA_STOCK_INSUMO
        FOREIGN KEY (id_insumo)
        REFERENCES INSUMO(id_insumo)
) ENGINE = InnoDB;


-- =========================================
-- TABLA RESPALDO_BD
-- Historial de respaldos (mysqldump). hash_sha256 es la huella del archivo al generarlo:
-- verificar un respaldo es comprobar que el archivo sigue completo y con la misma huella.
-- =========================================

CREATE TABLE RESPALDO_BD (
    id_respaldo INT AUTO_INCREMENT PRIMARY KEY,
    nombre_archivo VARCHAR(200) NOT NULL,
    ruta_completa VARCHAR(460) NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_empleado INT,
    tamano_bytes BIGINT,
    hash_sha256 CHAR(64),
    verificado TINYINT(1) NOT NULL DEFAULT 0,
    resultado VARCHAR(500),

    CONSTRAINT CK_RESPALDO_BD_Verificado CHECK (verificado IN (0, 1)),

    CONSTRAINT FK_RESPALDO_BD_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
) ENGINE = InnoDB;


-- =========================================
-- TABLA SESION_ACTIVA
-- =========================================

CREATE TABLE SESION_ACTIVA (
    id_sesion INT AUTO_INCREMENT PRIMARY KEY,
    id_empleado INT NOT NULL,
    token CHAR(64) NOT NULL,
    direccion_ip VARCHAR(45),
    navegador VARCHAR(255),
    fecha_inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultima_actividad DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT UQ_SESION_ACTIVA_Empleado UNIQUE (id_empleado),

    CONSTRAINT FK_SESION_ACTIVA_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
        ON DELETE CASCADE
) ENGINE = InnoDB;


-- =========================================
-- TABLA TIEMPO_COCINA
-- Cada cambio de estado en cocina deja un registro con los minutos que esperó la ronda
-- (antes vivía en la colección tiempos_cocina de MongoDB).
-- =========================================

CREATE TABLE TIEMPO_COCINA (
    id_tiempo INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    ronda INT NOT NULL,
    etapa VARCHAR(20) NOT NULL,
    minutos_espera INT NOT NULL,
    id_empleado INT,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT CK_TIEMPO_COCINA_Etapa CHECK (etapa IN ('EN_PREPARACION', 'LISTO')),
    CONSTRAINT CK_TIEMPO_COCINA_Minutos CHECK (minutos_espera >= 0),

    CONSTRAINT FK_TIEMPO_COCINA_PEDIDO
        FOREIGN KEY (id_pedido)
        REFERENCES PEDIDO(id_pedido)
        ON DELETE CASCADE,

    CONSTRAINT FK_TIEMPO_COCINA_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
        ON DELETE SET NULL
) ENGINE = InnoDB;


-- =========================================
-- TABLA BITACORA_EVENTO
-- Eventos del negocio (pedido creado, entregado, facturado, turno cerrado...).
-- Antes vivía en la colección bitacora_eventos de MongoDB.
-- =========================================

CREATE TABLE BITACORA_EVENTO (
    id_evento INT AUTO_INCREMENT PRIMARY KEY,
    evento VARCHAR(40) NOT NULL,
    detalles VARCHAR(500) NOT NULL,
    id_empleado INT,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT FK_BITACORA_EVENTO_EMPLEADO
        FOREIGN KEY (id_empleado)
        REFERENCES EMPLEADO(id_empleado)
        ON DELETE SET NULL
) ENGINE = InnoDB;


-- =========================================
-- INDICES
-- =========================================

CREATE INDEX IX_DETALLE_PEDIDO_Cocina ON DETALLE_PEDIDO (estado_cocina, id_pedido);
CREATE INDEX IX_DETALLE_PEDIDO_Producto ON DETALLE_PEDIDO (id_producto, cantidad, precio_unitario, estado_cocina);
CREATE INDEX IX_PEDIDO_MesaEstado ON PEDIDO (id_mesa, estado);
CREATE INDEX IX_PEDIDO_Estado_Fecha ON PEDIDO (estado, fecha_hora, id_mesa, subtotal);
CREATE INDEX IX_FACTURA_FechaTotal ON FACTURA (fecha_hora, estado, total);
CREATE INDEX IX_FACTURA_Turno ON FACTURA (id_turno, estado, total, vuelto);
CREATE INDEX IX_PAGO_Factura ON PAGO (id_factura, id_metodo_pago, monto);
CREATE INDEX IX_PRODUCTO_CategoriaActivo ON PRODUCTO (id_categoria, activo, nombre_producto, precio);
CREATE INDEX IX_ALERTA_STOCK_Pendiente ON ALERTA_STOCK (atendida, id_insumo);
CREATE INDEX IX_ROL_PERMISO_Permiso ON ROL_PERMISO (id_permiso);
CREATE INDEX IX_AUDITORIA_PEDIDO_Pedido ON AUDITORIA_PEDIDO (id_pedido, fecha_hora);
CREATE INDEX IX_TIEMPO_COCINA_Pedido ON TIEMPO_COCINA (id_pedido, fecha_hora);
CREATE INDEX IX_BITACORA_EVENTO_Fecha ON BITACORA_EVENTO (fecha_hora, evento);
