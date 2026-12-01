# La Cuchara de Luison — Sistema de gestión del restaurante

## 1. Nombre del proyecto

**La Cuchara de Luison**, sistema de pedidos, cocina, caja e inventario. Proyecto final de IF0010 Bases de Datos II (Sede del Caribe, II ciclo 2026).

## 2. Descripción general

Aplicación web hecha en Laravel 13 sobre una sola base de datos **MySQL 8** (`RestauranteDB`): mesas, menú, inventario, recetas, pedidos, cola de cocina, facturas, pagos, turnos de caja, roles y permisos, auditoría, alertas de inventario, bitácora de eventos, tiempos de cocina, respaldos y sesiones activas. Las reglas de negocio importantes viven en procedimientos almacenados y triggers.

La llave con la que se cifran las cédulas de los clientes se guarda aparte, en el esquema `RestauranteDB_seguridad`, para que no viaje dentro de los respaldos.

## 3. Objetivo del sistema

Que el salón, la cocina y la caja trabajen sobre la misma información sin errores. Los objetivos concretos son estos:

- Que no se dupliquen pedidos ni cobros.
- Que el inventario se descuente una sola vez.
- Que cada persona vea solo lo que su rol le permite.

## 4. Tecnologías utilizadas

| Capa | Tecnología |
|---|---|
| Servidor web | PHP 8.4 o superior (recomendado 8.6), Laravel 13 |
| Base de datos | MySQL 8.0 o superior (probado con 8.4) |
| Interfaz | Plantilla MaterialM (Tailwind CSS), Tabler Icons, Chart.js |
| Pruebas | PHPUnit 11 (`php artisan test`) y un kit de pruebas para MySQL (`php artisan restaurante:pruebas-mysql`) |

## 5. Requisitos para ejecutarlo

- PHP 8.4 o superior (recomendado **8.6**) con las extensiones `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`, `gd`, `intl` y `sodium`. El PHP 8.2 de XAMPP ya no sirve: en Windows se usa `C:\php\8.6\php.exe` (ver `docs/DESPLIEGUE.md`).
- Composer 2.
- MySQL 8.0 o superior con una cuenta que pueda crear bases de datos (para instalar) y las herramientas `mysql` y `mysqldump` (vienen con MySQL Server; se usan para respaldar y restaurar).
- Un cliente para ejecutar los scripts: la consola `mysql` o MySQL Workbench. El cliente de MariaDB que trae XAMPP no sirve con MySQL 8.4 (no tiene el método de autenticación `caching_sha2_password`).

## 6. Instalación de dependencias

```bash
composer install
```

El proyecto no necesita Node.js: los estilos de la plantilla ya vienen compilados en `public/src/assets/css/theme.css`.

## 7. Configuración del archivo `.env`

```bash
copy .env.example .env        # Linux o Mac: cp .env.example .env
php artisan key:generate
```

Variables importantes:

| Variable | Para qué sirve |
|---|---|
| `APP_NAME` | Nombre comercial que aparece en pantallas, ticket y respaldos. Por defecto: La Cuchara de Luison |
| `APP_DEBUG` | `false` en producción, para no mostrar detalles de errores |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Conexión a MySQL (por defecto `127.0.0.1:3306`, base `RestauranteDB`). Se recomienda el usuario `restaurante_app` que crea el script 2 |
| `DB_COLLATION` | `utf8mb4_0900_as_ci`, la misma de los scripts (distingue tildes, no mayúsculas) |
| `DB_TIMEZONE` | Zona horaria de la sesión de MySQL para `NOW()`: `-06:00` (Costa Rica) |
| `DB_BACKUP_PATH` | Carpeta donde la aplicación guarda los respaldos `.sql`. Si no existe, se crea al generar el primero |
| `MYSQL_BIN_PATH` | Carpeta que contiene `mysqldump.exe` y `mysql.exe`, por ejemplo `'C:\Program Files\MySQL\MySQL Server 8.4\bin'` (entre comillas simples). Vacía = se buscan en el `PATH` |
| `DB_BACKUP_USERNAME`, `DB_BACKUP_PASSWORD` | Cuenta administradora (por ejemplo `root`) que se usa solo para `mysqldump`, restaurar y el kit de pruebas: `restaurante_app` no puede recrear procedimientos ni triggers. Vacía = se usa la cuenta de la aplicación |
| `DB_IMPERSONAR_ROLES` | `true` para que cada petición de mesero, cocina o caja se ejecute con el rol de MySQL correspondiente (`SET ROLE`). Solo tiene efecto si se conecta con `restaurante_app` |
| `SESION_UNICA_MINUTOS` | Minutos sin actividad tras los que una sesión abandonada libera la cuenta |
| `ONVO_SECRET_KEY` | Llave secreta de ONVO Pay (panel de ONVO → Desarrolladores → Llaves de API) para cobrar con tarjeta los planes en la ventana de pago de la página comercial. `onvo_test_secret_key_…` cobra con tarjetas de prueba y `onvo_live_secret_key_…` cobra de verdad. Sin ella, la ventana invita a contratar por WhatsApp o correo. Nunca use aquí la llave pública (`onvo_…_publishable_key_…`) |
| `ONVO_PUBLIC_KEY` | Llave pública de ONVO (`onvo_test_publishable_key_…` / `onvo_live_publishable_key_…`). La usa el formulario de tarjeta de ONVO que se muestra en `/contratar/pagar/{orden}`; hacen falta las dos llaves del mismo modo (prueba o real) |
| `ONVO_WEBHOOK_SECRET` | Secreto del webhook (`whsec_…`) creado en ONVO → Desarrolladores → Webhooks con la URL `https://SU-DOMINIO/contratar/webhook/onvo`. Confirma el pago aunque el cliente cierre el navegador antes de volver |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Servidor de correo para la recuperación de contraseña, el comprobante que recibe el cliente al pagar su plan y el aviso a ventas. Con `MAIL_MAILER=log` los correos solo se escriben en `storage/logs` |
| `ONVO_SIMULAR` | Solo desarrollo: `true` simula la pasarela cuando no hay llave (nunca en producción). Requiere las actualizaciones 004 y 005 (`php artisan restaurante:actualizar`) |

No suba el archivo `.env` al repositorio, porque contiene la llave de la aplicación y los datos de conexión.

## 8. Configuración de MySQL

1. Instale MySQL Server 8 y deje el servicio iniciado (en Windows se llama, por ejemplo, `MySQL84`).
2. Para instalar use una cuenta administradora (por ejemplo `root`). Para el día a día, la aplicación puede conectarse con `restaurante_app`, que crea el script 2 con los cuatro roles del sistema.
3. Cambie la contraseña de `restaurante_app` después de instalar: `ALTER USER 'restaurante_app'@'localhost' IDENTIFIED BY '...';`

## 9. Creación y configuración de la base de datos

El script `1_RestauranteDB_estructura.sql` crea el esquema `RestauranteDB_seguridad` (con una llave AES de 256 bits generada al azar) y la base `RestauranteDB` con juego de caracteres `utf8mb4` y collation `utf8mb4_0900_as_ci`. Todas las tablas usan InnoDB, que da transacciones, llaves foráneas y bloqueo por fila. Las lecturas de las pantallas que se refrescan cada 5 segundos no se bloquean con los cobros porque InnoDB lee instantáneas (MVCC).

Las reglas que en SQL Server eran índices únicos filtrados se implementan con columnas generadas: `PEDIDO.mesa_activa` (una mesa no puede tener dos pedidos abiertos) y `TURNO_CAJA.turno_abierto` (un cajero no puede tener dos turnos abiertos).

## 10. Ejecución de los scripts SQL

**Forma recomendada:** el instalador crea las bases, aplica las actualizaciones, le da a `restaurante_app` una contraseña aleatoria (y la escribe en `.env`), convierte la cuenta `admin` en el administrador real y desactiva las cuentas de prueba:

```bash
php artisan restaurante:instalar --empresa="Mi Restaurante" --correo=admin@mirestaurante.cr
```

Pide la contraseña del administrador de forma oculta (12+ caracteres, mayúsculas, minúsculas y números). Requiere `DB_BACKUP_USERNAME`/`DB_BACKUP_PASSWORD` con una cuenta administradora de MySQL. Opciones: `--conservar-demo` (deja activas las cuentas de prueba), `--reinstalar` (borra las bases existentes) y `--nueva-llave`.

**Actualizar una instalación existente** sin perder datos: los cambios de esquema posteriores a la instalación están en `database/sql/actualizaciones/NNN_nombre.sql` y se registran en la tabla `VERSION_ESQUEMA`:

```bash
php artisan restaurante:actualizar --estado   # ver la versión y lo pendiente
php artisan restaurante:actualizar            # aplicar lo pendiente
```

Al restaurar un respaldo antiguo desde la aplicación, las actualizaciones pendientes se aplican solas.

**Forma manual** (equivalente): ejecute **en este orden** los archivos de `database/sql/` y luego `php artisan restaurante:actualizar`:

```bash
mysql -u root -p < database/sql/1_RestauranteDB_estructura.sql
mysql -u root -p < database/sql/2_RestauranteDB_programacion.sql
mysql -u root -p < database/sql/3_datos_iniciales.sql
```

1. `1_RestauranteDB_estructura.sql`: esquema de seguridad con la llave de cifrado, la base de datos y las 26 tablas con sus restricciones e índices.
2. `2_RestauranteDB_programacion.sql`: vistas, funciones (permisos y cifrado de cédulas), triggers, procedimientos almacenados, roles de MySQL, permisos y el usuario `restaurante_app`.
3. `3_datos_iniciales.sql`: catálogos, menú de ejemplo, catálogo de permisos y un usuario de prueba por rol.

Los scripts son de **instalación limpia**: se ejecutan una sola vez, en un servidor donde todavía no existen `RestauranteDB` ni `RestauranteDB_seguridad`. Para reinstalar, borre antes las dos bases. **Ojo:** si borra `RestauranteDB_seguridad`, se genera una llave nueva y las cédulas de respaldos anteriores ya no se pueden descifrar.

## 11. Configuración de respaldos

- Escriba la carpeta en `.env`, por ejemplo `DB_BACKUP_PATH=C:\RespaldosRestaurante\`, y la carpeta de las herramientas en `MYSQL_BIN_PATH`. El usuario con el que corre PHP debe poder escribir en esa carpeta.
- Desde **Control → Respaldos** se genera un archivo `.sql` con `mysqldump` (`--single-transaction`, así que no detiene el restaurante; incluye datos, vistas, procedimientos, funciones y triggers). Se guarda su tamaño y su huella SHA-256 en `RESPALDO_BD`.
- **Verificar** comprueba que el archivo existe, que terminó completo y que su huella SHA-256 no cambió.
- El botón **Restaurar base de datos** pide la contraseña del administrador y una confirmación. Antes de restaurar guarda automáticamente un respaldo del estado actual y después ejecuta el archivo con `mysql`. La cola de cocina, la bitácora y los tiempos vuelven también al estado del respaldo.
- La llave de cifrado (`RestauranteDB_seguridad`) no entra en los respaldos: respáldela por separado y guárdela en un lugar distinto (`php artisan restaurante:respaldar --llave` la exporta cifrada; requiere `DB_BACKUP_FRASE`).
- Mientras se restaura, el resto de usuarios recibe una página de mantenimiento (503) y no puede escribir.

**Respaldo automático diario.** Programe `php artisan schedule:run` cada minuto (Programador de tareas de Windows o cron). Así se ejecutan:

| Tarea | Hora | Qué hace |
|---|---|---|
| `restaurante:respaldar` | `DB_BACKUP_HORA` (03:00) | Respaldo completo, copia externa y rotación (conserva `DB_BACKUP_CONSERVAR` automáticos) |
| `restaurante:depurar` | 03:45 | Borra bitácora más antigua que lo configurado en Empresa y sesiones vencidas |

Si `DB_BACKUP_COPIA_EXTERNA` apunta a otra unidad o carpeta sincronizada, el respaldo se copia ahí; con `DB_BACKUP_FRASE` (12+ caracteres) la copia va cifrada con AES-256-GCM. Para recuperarla:

```bash
php artisan restaurante:descifrar ruta\respaldo.sql.enc ruta\respaldo.sql
```

Procedimiento completo de restauración: `docs/OPERACION.md`.

## 12. Configuración de usuarios y roles

Los usuarios de prueba creados por el script 3 son `admin@restaurante.cr`, `mesero@restaurante.cr`, `cocina@restaurante.cr` y `cajero@restaurante.cr`, y **comparten una contraseña conocida**. `restaurante:instalar` desactiva todos menos el administrador (salvo con `--conservar-demo`). Si instaló a mano, asigne a cada uno su propia contraseña antes de usar el sistema:

```bash
php artisan restaurante:contrasena admin@restaurante.cr
```

El comando pide la contraseña nueva, la guarda como hash bcrypt, activa la cuenta y cierra sus sesiones abiertas. Las contraseñas deben tener al menos 12 caracteres con mayúsculas, minúsculas y números. Quien olvide la suya puede pedir un enlace desde «¿Olvidaste tu contraseña?» en el inicio de sesión (válido 30 minutos y de un solo uso; requiere configurar `MAIL_*`).

**Datos de la empresa.** En **Control → Empresa** (permiso `empresa.configurar`) se cambian el nombre comercial, razón social, identificación, actividad económica, contacto, dirección, logo, moneda, tasas de IVA y servicio, mensaje del ticket, responsable de los datos personales y días de retención de la bitácora. El nombre y el logo aparecen en el menú, el inicio de sesión, los tickets y las páginas legales; las tasas las usa el procedimiento de cobro.

Para crear roles nuevos entre en **Personal → Roles y permisos → Nuevo rol**, escriba el nombre y marque los permisos. Un rol se puede eliminar solo si no tiene empleados. El sistema no permite quitar el permiso «Editar roles y asignar permisos» si eso dejaría a nadie capaz de administrar roles.

Si un rol tiene un único permiso de operación (`mesero.usar`, `cocina.usar` o `caja.usar`), al crear un empleado con ese rol se piden los datos del puesto: zona, estación o código de caja.

## 13. Permisos disponibles

| Módulo | Permisos |
|---|---|
| Dashboard | `dashboard.ver` |
| Roles, Empleados, Categorías, Estaciones, Productos, Insumos, Recetas, Mesas, Clientes, Métodos de pago | `<módulo>.ver`, `.crear`, `.editar`, `.eliminar` (por ejemplo `productos.crear`) |
| Turnos de caja | `turnos.ver`, `turnos.crear`, `turnos.editar` |
| Pedidos | `pedidos.ver`, `pedidos.anular` |
| Facturas | `facturas.ver`, `facturas.anular` |
| Pagos, Reportes, Auditoría | `pagos.ver`, `reportes.ver`, `auditoria.ver` |
| Alertas de stock | `alertas.ver`, `alertas.atender` |
| Respaldos | `respaldos.ver`, `respaldos.generar`, `respaldos.restaurar` |
| Operación | `mesero.usar`, `cocina.usar`, `caja.usar`, `caja.supervisar` (cobrar y consultar en nombre de cualquier cajero) |

Cómo se aplican los permisos:

- **En Laravel:** cada ruta declara su permiso con el middleware `can:` (ver `routes/web.php`). Si alguien entra por la URL sin permiso recibe 403. El menú y los botones se muestran según esos mismos permisos (`App\Support\Acceso`).
- **En MySQL:** las tablas `PERMISO` y `ROL_PERMISO`, la función `fn_tiene_permiso` y la vista `vw_permisos_empleado`. Los procedimientos `sp_registrar_pedido`, `sp_cobrar_cuenta` y `sp_anular_pedido` rechazan a empleados sin el permiso necesario, aunque la llamada no venga de la aplicación.

## 14. Estructura general del proyecto

```
app/
  Console/Commands/      comandos: contraseña y kit de pruebas de MySQL
  Http/Controllers/      un controlador por módulo (panel, salón, cocina, caja)
  Http/Middleware/       sesión única, identificación del usuario en MySQL, rol de MySQL por módulo
  Models/                modelos Eloquent
  Support/               Sp (llamadas a procedimientos), ColaCocina, RespaldoMysql, SesionUnica, Acceso
database/sql/            los tres scripts de MySQL
docs/                    documento del proyecto e inventario de iconos y licencias
public/                  CSS y JS del sistema, plantilla MaterialM, imágenes
resources/views/         vistas Blade (layouts de la plantilla, panel, salón, cocina, caja)
routes/web.php           rutas con su permiso
tests/                   pruebas automáticas
```

## 15. Módulos y funcionalidades

- **Panel administrativo:** dashboard; catálogos de categorías, estaciones, productos con foto, insumos, recetas, mesas, clientes y métodos de pago; empleados; roles y permisos; pedidos; facturas; pagos; turnos de caja; reporte de ventas; auditoría de pedidos; alertas de stock; respaldos y restauración.
- **Salón (mesero):** mapa de mesas, toma de pedidos y rondas adicionales, entrega.
- **Cocina:** cola de comandas en tiempo real con cambio de estado. Se arma con las líneas pendientes de `DETALLE_PEDIDO` (cada ronda que agrega el mesero lleva su número y su hora de envío) y los tiempos de espera se guardan en `TIEMPO_COCINA`.
- **Caja:** cobro con varios métodos de pago, descuento, ticket, facturas emitidas y cierre de turno.
- **Seguridad:**
  - Una sola sesión activa por cuenta, y bloqueo de pestañas duplicadas en el mismo navegador.
  - Límite de intentos de inicio de sesión.
  - Protección CSRF y contraseñas guardadas con bcrypt.

## 16. Procedimiento para iniciar el sistema

```bash
php artisan serve
```

Abra <http://localhost:8000> e inicie sesión.

Para un uso con varios equipos a la vez (producción), sirva el sistema con IIS, Apache o Nginx con PHP-FPM, active OPcache y ejecute:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

En las pruebas de carga de esta auditoría, esa configuración casi triplicó las solicitudes atendidas por segundo.

## 17. Procedimiento para ejecutar pruebas

Pruebas automáticas, que no necesitan MySQL porque usan una base SQLite temporal:

```bash
php artisan test
```

Pruebas reales sobre MySQL: concurrencia (procesos en paralelo contra la misma mesa, el mismo pedido y el mismo insumo), niveles de aislamiento, estrés, respaldos, restauración y fallos. Trabajan sobre una copia aparte (`RestauranteDB_Pruebas`), que el kit borra y vuelve a crear desde la base principal. Nunca modifican `RestauranteDB`:

```bash
php artisan restaurante:pruebas-mysql
php artisan restaurante:pruebas-mysql --solo=concurrencia,aislamiento
php artisan restaurante:pruebas-mysql --usuarios=5,10,25 --segundos=10
```

La fase `montos` comprueba los importes exactos del cobro (descuento, IVA y servicio tomados de la empresa, pago mixto y vuelto), el cambio de tasas, la anulación de facturas, la anonimización de clientes y que `rol_administrador` no pueda borrar facturas, pagos ni bitácora.

El informe queda en `storage/app/pruebas/informe_mysql_<fecha>.md`.

Historial de ventas ficticio para probar reportes y rendimiento (solo en una base sin pedidos y nunca en producción; respalde antes):

```bash
php artisan restaurante:historial --dias=365
```

Genera unos 13 500 pedidos con sus líneas, tiempos de cocina, facturas, pagos, turnos diarios, 240 clientes y personal adicional sin contraseña. Con ese volumen, todas las pantallas responden en menos de 0,6 s y el reporte anual por producto tarda unos 0,4 s.

En GitHub, `.github/workflows/ci.yml` ejecuta las pruebas, el kit de MySQL, Pint y `composer audit` en cada push.

## 18. Consideraciones de seguridad

- Use `APP_DEBUG=false` y HTTPS (`FORZAR_HTTPS=true`, `SESSION_SECURE_COOKIE=true`) en producción. Si `APP_DEBUG` queda en `true` en producción, la aplicación lo apaga y lo registra en el log. Referencia completa: `.env.production.example` y `docs/DESPLIEGUE.md`.
- Cambie o desactive las cuentas de prueba antes de usar el sistema con datos reales (el instalador lo hace).
- Conecte la aplicación con `restaurante_app` y no con `root`, con `DB_IMPERSONAR_ROLES=true` (valor por defecto) para que MySQL aplique los permisos de cada rol en cada petición.
- Todas las respuestas llevan cabeceras de seguridad (CSP, `X-Frame-Options`, `nosniff`, HSTS con HTTPS). Las fuentes, íconos y librerías se sirven desde `public/vendor`, sin CDN.
- Las fotos subidas se vuelven a codificar (se eliminan metadatos EXIF y contenido incrustado).
- Los clientes se pueden exportar (derecho de acceso) y anonimizar (supresión) desde **Clientes**; el consentimiento queda registrado. Los textos de `/privacidad` y `/terminos` son plantillas: revíselos con un abogado.
- Los tickets son **comprobantes internos**, no comprobantes electrónicos de Hacienda.
- Guarde los respaldos fuera de la carpeta `public` (la aplicación lo exige) y copie los `.sql` a otro equipo o a la nube con regularidad.
- Las fotos que suban los usuarios deben ser propias o tener licencia (ver `docs/LICENCIAS.md`).

## 19. Solución de problemas comunes

| Problema | Solución |
|---|---|
| `could not find driver` | Active la extensión `pdo_mysql` en `php.ini` |
| `Access denied for user` | Revise `DB_USERNAME` y `DB_PASSWORD` (el instalador los escribe) |
| «El procedimiento … no existe» con roles activos | `php artisan cache:clear` (renueva la caché de firmas de procedimientos) |
| Pantalla de mantenimiento que no desaparece | Ver `docs/OPERACION.md`, caso D |
| `Authentication plugin 'caching_sha2_password' cannot be loaded` | Está usando el cliente de MariaDB de XAMPP: use el `mysql.exe` de MySQL Server o MySQL Workbench |
| `The environment file is invalid` | En `.env`, escriba las rutas de Windows entre comillas simples (`'C:\Program Files\...'`), no dobles |
| Error al generar respaldo: `No se encontró mysqldump.exe` | Revise `MYSQL_BIN_PATH` |
| `Tu rol no tiene permisos asignados` | Ejecute `3_datos_iniciales.sql` o asigne permisos al rol desde Roles y permisos |
| `Esta cuenta ya tiene una sesión abierta` | Cierre la otra sesión con «Salir», pida a un administrador que la cierre desde Empleados, o espere `SESION_UNICA_MINUTOS` |
| `Too Many Attempts` al iniciar sesión | Hubo demasiados intentos desde la misma dirección. Espere un minuto |
| Los iconos o gráficos no aparecen | Verifique que existe `public/vendor/` (íconos, fuentes y Chart.js se sirven localmente, sin Internet) |
