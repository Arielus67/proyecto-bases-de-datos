# Base de datos (MySQL 8.4) — La Cuchara de Luisón

## 1. Modelo de datos (verificado en el servidor)

| Elemento | Cantidad | Fuente |
|---|---:|---|
| Tablas (InnoDB, `utf8mb4_0900_as_ci`) | 26 | `information_schema.TABLES` |
| Llaves foráneas con nombre | 30 | `information_schema.TABLE_CONSTRAINTS` |
| Restricciones CHECK | 28 | `information_schema.CHECK_CONSTRAINTS` |
| Índices (incluye PK y únicos) | 71 | `information_schema.STATISTICS` |
| Vistas / rutinas / triggers | 6 / 77 / 13 | `information_schema` |
| Esquema aparte para la llave de cifrado | `RestauranteDB_seguridad.LLAVE_CIFRADO` | script 1 |

**Diseño:**
- Normalizado en tercera forma normal en lo esencial. `EMPLEADO` es la entidad general y `MESERO`, `COCINERO` y `CAJERO` sus subtipos 1:1.
- `PEDIDO` → `DETALLE_PEDIDO` (con `ronda` y `fecha_envio`) → `FACTURA` → `PAGO`.
- Recetas: `PRODUCTO` ↔ `INSUMO` mediante `RECETA`.
- Tipos adecuados: dinero en `DECIMAL(10,2)`, estados como `VARCHAR` con CHECK y fechas en `DATETIME`.
- Reglas de unicidad condicionales resueltas con columnas generadas `STORED` + `UNIQUE`:
  - `PEDIDO.mesa_activa`: una mesa no puede tener dos pedidos abiertos.
  - `TURNO_CAJA.turno_abierto`: un cajero no puede tener dos turnos abiertos.

## 2. Integridad y transacciones — CUMPLIDO (con evidencia)

- Todo procedimiento que abre una transacción tiene `EXIT HANDLER … ROLLBACK; RESIGNAL` (comprobado por `tests/Unit/ScriptsSqlTest.php::test_las_transacciones_se_revierten_ante_errores`).
- Las facturas y los pagos no se pueden borrar ni modificar (triggers; errores 50010, 50011 y 50012, verificados en la fase «fallos» del kit).
- **Concurrencia real** (`php artisan restaurante:pruebas-mysql`, ejecutado el 30/11/2026, 23/23 aprobadas):

| Prueba | Resultado |
|---|---|
| 10 pedidos simultáneos en la misma mesa | 1 éxito, 9 rechazos |
| Mismo token enviado 8 veces a la vez | 1 pedido |
| 5 cobros simultáneos del mismo pedido | 1 factura |
| 12 pedidos simultáneos con stock para 5 | 5 éxitos, stock final 0 (nunca negativo) |
| Conexión que se corta sin COMMIT | la mesa queda disponible (se revierte) |
| Aislamiento: `REPEATABLE READ` / `FOR UPDATE` / `READ COMMITTED` | comportamiento esperado |

## 3. Problemas

| ID | Nivel | Problema | Evidencia | Solución |
|---|---|---|---|---|
| D-01 | ALTO | Sin control de versiones del esquema ni scripts de actualización (ver ARQUITECTURA A-01). Actualizar un cliente exige borrar la base | README §10 «instalación limpia» | Tabla `VERSION_ESQUEMA` y scripts incrementales |
| D-02 | ALTO | **Respaldos solo manuales.** No hay tarea programada (`routes/console.php` solo tiene `inspire`), ni rotación, ni copia fuera del equipo. El respaldo y la base viven en el mismo disco. La llave de cifrado se respalda aparte a mano | `routes/console.php`, `RespaldoController` | Respaldo diario programado (`schedule`), retención (p. ej. 7 diarios, 4 semanales, 12 mensuales) y copia cifrada externa |
| D-03 | ALTO | **No se pueden borrar clientes con facturas** (`sp_cliente_eliminar` → 50102) y no existe anonimización: no hay cómo atender una solicitud de supresión de datos personales (Ley 8968) sin romper la contabilidad | `2_RestauranteDB_programacion.sql`, `sp_cliente_eliminar` | Procedimiento `sp_cliente_anonimizar` que borre nombre, cédula, teléfono y correo y deje la factura |
| D-04 | MEDIO | **Sin retención de datos.** `BITACORA_EVENTO`, `AUDITORIA_PEDIDO`, `TIEMPO_COCINA` y `RESPALDO_BD` crecen sin límite. `SESION_ACTIVA` guarda IP y navegador | estructura de tablas | Política escrita y tarea de depuración |
| D-05 | MEDIO | La aplicación usa `rol_administrador`, con `DELETE` sobre `FACTURA`/`PAGO` y `UPDATE`/`DELETE` sobre `BITACORA_EVENTO` (ver SEGURIDAD S-05 y S-09) | `SHOW GRANTS FOR rol_administrador` | Quitar privilegios y activar `DB_IMPERSONAR_ROLES` |
| D-06 | MEDIO | Rutinas con `SQL SECURITY DEFINER` y `DEFINER=root@localhost`: se ejecutan con todos los privilegios de `root` y restaurar en otro servidor exige que exista ese usuario | `information_schema.ROUTINES` | Definer dedicado con privilegios mínimos |
| D-07 | MEDIO | Restaurar no activa mantenimiento: puede perder cobros concurrentes (SEGURIDAD S-14) | `RespaldoController.php:124` | `artisan down` durante la restauración |
| D-08 | MEDIO | `rol_mesero` puede hacer `UPDATE` directo de `PEDIDO.estado` y `DETALLE_PEDIDO.estado_cocina`: se pueden saltar las reglas de los procedimientos si se usa ese rol fuera de la aplicación | `SHOW GRANTS FOR rol_mesero` | Que los cambios de estado pasen por un procedimiento |
| D-09 | BAJO | `lower_case_table_names=1` (Windows): los nombres en MAYÚSCULAS se guardan en minúsculas. Llevar el volcado a Linux (valor 0) exige normalizar mayúsculas y minúsculas | `@@lower_case_table_names` | Probar la restauración en Linux antes de vender en ese entorno |
| D-10 | BAJO | Zona horaria fija en la conexión (`DB_TIMEZONE=-06:00`) y servidor en «Hora estándar, América Central». Correcto para Costa Rica, pero no configurable por cliente | `.env`, `@@system_time_zone` | Parámetro por instalación |
| D-11 | BAJO | Los datos de prueba del kit (mesas 100 a 159 y pedidos de estrés) quedan en `RestauranteDB_Pruebas`. La base principal está limpia (0 pedidos, 4 empleados de prueba) | consulta directa | Documentar y no distribuir `RestauranteDB_Pruebas` |

## 4. Rendimiento

- **Índices:** existen índices compuestos para los accesos frecuentes: cocina (`IX_DETALLE_PEDIDO_Cocina`), pedidos por mesa y estado, facturas por fecha y turno, alertas pendientes, auditoría y bitácora.
- **N+1: no se encontró.** Medición real, autenticado, sobre `RestauranteDB_Pruebas` con unos 380 pedidos:

| Pantalla | Consultas | Tiempo |
|---|---:|---:|
| Dashboard | 20 | 169 ms |
| Pedidos | 11 | 91 ms |
| Facturas | 10 | 59 ms |
| Empleados | 15 | 46 ms |
| Salón (mesero) | 11 | 33 ms |
| Cocina | 11 | 26 ms |
| Caja | 12 | 42 ms |

- Los listados usan `paginate(15)` y `with(...)`.
- **Problema:** el **Reporte de ventas no pagina**. Con 362 facturas devuelve una página de **416 KB** (`ReporteVentasController.php:49`), que crece sin límite. Solución: paginar y exportar a CSV.
- **NO VERIFICADO:** el comportamiento con un año de datos (≈100 000 pedidos). Queda pendiente una prueba de volumen y revisar `EXPLAIN` de `sp_reporte_ventas` y del dashboard con ese volumen.

## 5. Respaldo y recuperación

- **Verificado:**
  - `mysqldump --single-transaction` con rutinas y triggers;
  - huella SHA-256;
  - detección de archivos truncados;
  - restauración que devuelve los mismos conteos (fase «respaldos» del kit, 6/6).
- **Verificado:** la llave de cifrado **no** viaja en el respaldo, lo cual es intencional.
- **Riesgos:**
  - Si se pierde la llave, las cédulas de todos los respaldos son irrecuperables, y hoy se respalda a mano.
  - No hay recuperación a un punto en el tiempo, aunque el binlog está activo (`log_bin=1`, retención de 30 días).
  - No hay procedimiento escrito de recuperación ante desastre (equipo perdido).
- **Recomendación:** respaldo diario automático cifrado y copiado fuera del equipo. Llave guardada en un gestor de secretos. Prueba de restauración mensual documentada.
