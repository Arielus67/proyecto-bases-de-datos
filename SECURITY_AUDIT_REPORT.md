# Informe de auditoría de seguridad — Arqenta System

**Fecha:** 03/12/2026 · **Rama:** `migracion-mysql` · **Base:** commit `51f8551` más las correcciones de este informe.

**Alcance:**

- El código completo: 214 rutas, 42 controladores, 14 middleware, los procedimientos almacenados que se usan para cobrar y los scripts de despliegue.
- MySQL 8.4 local.
- Dos restaurantes ficticios creados y borrados para la prueba de aislamiento.
- El sitio público `https://arqentasystem.tech`, solo con peticiones de lectura y sin ataques.

**Sin acceso:** el servidor de producción por SSH. No se revisaron ni su Nginx, ni sus permisos de archivos, ni su MySQL.

Este informe no contiene contraseñas, tokens, cookies ni secretos. Donde aparece uno, se menciona su tipo, nunca su valor.

Complementa la auditoría anterior (`docs/audit/SEGURIDAD.md`, 30/11/2026). Esa auditoría es anterior a la plataforma multiempresa, a los pagos con ONVO, a la consola de la plataforma, a la factura electrónica y a proveedores, que son el foco de esta.

---

## 1. Resumen ejecutivo

| Gravedad | Encontradas | Corregidas y verificadas | Pendientes |
|---|---:|---:|---:|
| CRÍTICO | 0 | 0 | 0 |
| ALTO | 1 | 1 | 0 |
| MEDIO | 4 | 4 | 0 |
| BAJO | 5 | 5 | 0 |
| INFORMATIVO | 4 | 1 | 3 |
| **Total** | **14** | **11** | **3** |

**Lo más importante:**

- **Escalamiento de privilegios (ALTO).** Quien tenía permiso para editar empleados podía cambiar el ID en la dirección y cambiarle la contraseña al administrador, o asignarse un rol superior. Está corregido y verificado.
- **Aislamiento entre restaurantes.** Se atacó con dos restaurantes reales en MySQL y pasaron las 16 pruebas. El restaurante activo se decide en el servidor, a partir de la sesión, y nunca a partir de un dato que mande el navegador.
- **Cada restaurante entra a MySQL con su propio usuario** (segunda ronda). Ese usuario solo ve su base: aunque una consulta se saliera de control, MySQL no la dejaría leer otro restaurante, la base principal ni la central (34 de 34 pruebas).
- **Descuentos** ahora con permiso propio, y **ONVO** exige monto y moneda para dar un pago por bueno.
- **Pendiente:** solo lo informativo y aceptado (AUD-12, AUD-13) y cambiar la contraseña de `root` local (AUD-14), que no se hace desde el código.

**Nivel general:** bueno para el código revisado, con la reserva de que la configuración real del servidor de producción no se pudo auditar (sección 11). No se declara el sistema «seguro». Se declara que los ataques probados no funcionaron y se indica qué no se probó.

---

## 2. Arquitectura analizada

- **Aplicación:** Laravel 13 sobre PHP 8.6, con vistas Blade y JavaScript sin compilar. Usa una CSP estricta, sin scripts ni estilos en línea.
- **Datos:** MySQL 8.4. Las escrituras de negocio pasan por procedimientos almacenados (`Sp::`). En las rutas operativas, la conexión cambia a un rol de MySQL por módulo (`SET ROLE rol_mesero`, etc.).
- **Multiempresa:**
  - Una base central (`RestauranteCentral`) guarda las empresas, las cuentas (correo → empresa), los pagos y la bitácora.
  - Cada restaurante tiene su base propia (`RestauranteDB_e{id}`).
  - `IdentificarEmpresa` elige la base después de `StartSession` y antes de autenticar, usando el id guardado en la sesión al iniciar sesión.
- **Accesos:** hay dos guardias separadas.
  - `web`: empleados del restaurante, con permisos por rol, sesión única, verificación en dos pasos (2FA) para los administradores y límite según el plan.
  - `plataforma`: operadores de la consola, con 2FA obligatoria, cierre por inactividad y límites de peticiones propios.
- **Pagos:** ONVO. El webhook va firmado, y al confirmar un pago se vuelve a consultar el cobro a ONVO.

## 3. Superficie de ataque

| Grupo | Rutas | Protección |
|---|---:|---|
| Públicas sin sesión | 39 | Comerciales de solo lectura. Las que escriben llevan límite de peticiones: login 10/min, recuperación de contraseña 5/10 min, demostración 5/10 min, contratación 6/10 min, webhook 120/min. Los enlaces de contraseña y de «mi plan» van firmados. |
| Panel del restaurante (`/admin`, `/mesero`, `/cocina`, `/caja`) | ≈130 | `auth`, más `can:<permiso>` en cada ruta (comprobado por prueba), sesión única, 2FA y plan. |
| Consola de la plataforma (`/plataforma`) | ≈45 | `auth:plataforma`, `VerificarOperador` (2FA, inactividad) y límites `consola`, `consola-cambios`, `consola-critica` y `consola-exportar`. |

- **Subida de archivos:** logo de la empresa, foto de producto y llave `.p12` de la factura electrónica.
- **Descarga de archivos:** exportaciones CSV (reportes, clientes, consola) y respaldos.
- **Funciones que permitían escalar privilegios:** editar empleados, asignar roles y editar roles (AUD-01).

---

## 4. Vulnerabilidades encontradas

| ID | Vulnerabilidad | Gravedad | Archivo | Estado | Solución |
|---|---|---|---|---|---|
| AUD-01 | Editar o eliminar a alguien con más permisos cambiando el ID; asignarse un rol superior; repartir permisos propios de otro | ALTO | `EmpleadoController`, `RolController`, `DosPasosController` | **Corregida** (51f8551) | Regla de jerarquía `App\Support\Jerarquia`, con 403 y validación |
| AUD-02 | Al borrar la base de una empresa, sus permisos de MySQL quedaban huérfanos (381 en 5 empresas borradas) | MEDIO | `AprovisionadorEmpresa` | **Corregida** | `revocarPermisos()` después de cada `DROP DATABASE`; se limpiaron los existentes |
| AUD-03 | Fuerza bruta repartida entre IP: el límite era solo correo + IP (era S-18 de la auditoría anterior) | MEDIO | `AuthController` | **Corregida** | Segundo límite por correo: 20 intentos cada 15 min |
| AUD-04 | Un solo usuario de MySQL (`restaurante_app`) tenía permisos sobre las bases de todos los restaurantes | MEDIO | `Inquilino`, `AprovisionadorEmpresa`, `AplicarRolSql` | **Corregida** (2.ª ronda) | Usuario `app_eN` y roles `rol_*_eN` por empresa, solo con permisos sobre su base |
| AUD-05 | Cualquier cajero aplicaba hasta 100 % de descuento sin un permiso propio | MEDIO | `ControllerCaja::cobrar` | **Corregida** (2.ª ronda) | Permiso `caja.descuento` (actualización 009); sin él, 403 y sin campo de descuento |
| AUD-06 | La empresa suspendida decía su motivo antes de comprobar la contraseña, lo que revelaba que el correo existe | BAJO | `AuthController` | **Corregida** | El motivo solo se muestra con la contraseña correcta |
| AUD-07 | Un correo sin cuenta respondía sin calcular bcrypt: por el tiempo de respuesta se sabía si existe | BAJO | `AuthController` | **Corregida** | Se calcula un hash de relleno |
| AUD-08 | `IdentificarEmpresa` elegía la base de `?empresa=` antes de validar la firma del enlace | BAJO | `IdentificarEmpresa` | **Corregida** | Solo con `hasValidSignature()` |
| AUD-09 | El reporte de ventas no tenía rango máximo y la exportación no tenía límite de peticiones | BAJO | `ReporteVentasController`, `routes/web.php` | **Corregida** | Máximo 731 días; exportar 10 veces por minuto |
| AUD-10 | Si ONVO no informaba el monto del cobro, la confirmación lo aceptaba | BAJO | `ContratacionController::confirmar` | **Corregida** (2.ª ronda) | Monto y moneda obligatorios y coincidentes |
| AUD-11 | Ruta pública `storage/{path}` (GET y PUT) sin uso | INFORMATIVO | `config/filesystems.php` | **Corregida** | `'serve' => false` |
| AUD-12 | El límite por correo (AUD-03) permite bloquear a otra persona 15 minutos | INFORMATIVO | `AuthController` | Aceptado | Es el compromiso habitual; se registra en la bitácora de seguridad |
| AUD-13 | La cookie `XSRF-TOKEN` no es `HttpOnly` | INFORMATIVO | Laravel | Aceptado | Es así por diseño: el JavaScript la lee para enviar el token |
| AUD-14 | La cuenta de respaldos local es `root` de MySQL, y su contraseña se imprimió una vez en la sesión de esta auditoría | INFORMATIVO | `.env` local | Pendiente | Cambiar esa contraseña y usar una cuenta dedicada sin privilegios globales |

También corregido en esta auditoría, aunque no es una vulnerabilidad sino un fallo de disponibilidad: `actualizar.sh` no actualizaba las bases de cada empresa. Por eso, crear insumos fallaba en los restaurantes contratados (commit 51f8551).

### Detalle de los hallazgos principales

**AUD-01 · ALTO · Escalamiento de privilegios dentro del restaurante.**
- **Causa:** el permiso `empleados.editar` bastaba para editar a cualquier empleado y asignarle cualquier rol. `roles.editar` bastaba para dar cualquier permiso.
- **Cómo se explotaba:** un rol «Supervisor» con `empleados.editar` abre `/admin/empleados/{id del administrador}/edit`, cambia la contraseña y entra como administrador. O bien edita su propia ficha con el `id_rol` del administrador.
- **Corrección:** nadie edita, elimina, cierra la sesión ni restablece la 2FA de una persona con permisos que no tiene; la respuesta es 403. Solo se ofrecen y aceptan roles cuyos permisos estén incluidos en los propios. Un rol no se crea ni se amplía con permisos ajenos. En el formulario, los permisos ajenos se ven bloqueados.
- **Verificación:** `PermisosTest` (4 pruebas nuevas). El administrador, que tiene todos los permisos, no cambia.

**AUD-02 · MEDIO · Permisos huérfanos en MySQL.**
- **Causa:** `DROP DATABASE` no borra los `GRANT` a nivel de tabla.
- **Riesgo:** quedaron 76–77 permisos por cada base borrada, entre los de `restaurante_app` y los de los roles `rol_*`. Una base nueva con el mismo nombre los heredaría.
- **Corrección y verificación:** se revocaron 381 permisos (e2–e6) y otros 154 de las bases de prueba (e7 y e8). Después se contó: quedan **0** permisos sobre bases que no existen.

**AUD-04 · MEDIO · Un usuario de MySQL para todas las empresas (corregida).**
- **Situación anterior:** `restaurante_app` y los roles compartidos (`rol_administrador`, `rol_mesero`...) tenían permisos sobre cada `RestauranteDB_e*`. El aislamiento dependía solo de que la aplicación eligiera bien la base.
- **Corrección (`App\Support\UsuarioBdEmpresa`):**
  - Cada empresa tiene su usuario `app_eN` y sus roles `rol_administrador_eN`, `rol_mesero_eN`, `rol_cocinero_eN` y `rol_cajero_eN`, con permisos solo sobre su base y su esquema de seguridad. Los roles compartidos y `restaurante_app` pierden los permisos sobre ella.
  - `Inquilino::activar` se conecta con ese usuario; `AplicarRolSql` usa los roles propios.
  - Las actualizaciones del esquema y la restauración de respaldos conceden a los roles propios, no a los compartidos.
  - La contraseña no se guarda: se deriva de `APP_KEY` con HMAC. Si `APP_KEY` cambia, `php artisan empresas:usuarios-bd` la vuelve a sincronizar.
  - Las empresas nuevas lo reciben al crearse; las existentes, con `php artisan empresas:usuarios-bd` (ya incluido en `actualizar.sh`). La empresa principal sigue con `restaurante_app`.
  - Al borrar la base de una empresa se borran también su usuario y sus roles.
- **Verificación con MySQL real**, con dos restaurantes temporales que después se borraron:
  - 34 de 34 pruebas: el usuario de cada uno lee su base y no puede leer ni escribir la del otro, ni la base principal, ni la central, ni `mysql.user`. `SHOW DATABASES` solo muestra la suya, ni siquiera con cualquiera de sus cuatro roles activo, y los roles compartidos ya no tienen permisos sobre esas bases.
  - La aplicación funciona con el usuario propio: 11 pantallas (panel, productos, empleados, roles, insumos, proveedores, reportes, respaldos, mesero, cocina y caja) responden 200. Un pedido real se registró con el rol de mesero y se cobró con el de cajero, generando la factura `FAC-00000001`.
  - El comando se puede repetir y, al borrar las empresas, no quedan usuarios, roles ni permisos huérfanos.

**AUD-05 · MEDIO · Descuentos sin control (corregida).**
- **Situación anterior:** `cobrar` aceptaba `descuento` entre 0 y 100 para cualquiera con `caja.usar`.
- **Corrección:** permiso `caja.descuento` («Aplicar descuentos al cobrar», actualización 009). Lo recibe el rol Administrador; para que un cajero dé descuentos, se agrega a su rol. Sin el permiso, el servidor responde 403 a cualquier descuento mayor que 0 y la pantalla de caja no muestra el campo.
- **Verificación:** prueba `test_solo_quien_tiene_el_permiso_puede_dar_descuento`.

---

## 5. Pruebas realizadas y resultados

### 5.1 Automáticas (PHPUnit sobre SQLite)

**Suite completa: 384 pasan, 2 omitidas, 0 fallan** (después de la segunda ronda; incluye `UsuarioBdEmpresaTest`, la prueba de descuentos y la de ONVO sin monto).

Nuevas en esta auditoría:

| Prueba | Archivo | Resultado |
|---|---|---|
| Fuerza bruta desde 20 IP distintas: la contraseña correcta queda bloqueada y otra cuenta no se afecta | `AuditoriaSeguridadTest` | Pasa |
| Un correo inexistente y una contraseña mala reciben el mismo mensaje | `AuditoriaSeguridadTest` | Pasa |
| Un reporte de 11 años se rechaza y uno de 1 año se acepta | `AuditoriaSeguridadTest` | Pasa |
| `storage/{path}` ya no existe (404) | `AuditoriaSeguridadTest` | Pasa |
| Ninguna ruta GET borra, anula, cierra, cobra ni guarda | `AuditoriaSeguridadTest` | Pasa |
| Inyección SQL (`' OR '1'='1`, `UNION SELECT contrasena_hash`, `; DROP TABLE`) en la búsqueda y los filtros: sin filas de más, sin hashes en la página, sin tablas borradas | `AuditoriaSeguridadTest` | Pasa |
| XSS guardado (`<script>`, `<img onerror>`) en producto y cliente: escapado en el listado y en la edición | `AuditoriaSeguridadTest` | Pasa |
| `id_empleado`, `id_empresa` e `is_admin` agregados al formulario se ignoran: el ID sale de la ruta | `AuditoriaSeguridadTest` | Pasa |
| Cambiar el ID para editar al administrador: 403 al ver, guardar, eliminar, cerrar sesión y restablecer 2FA, y su contraseña no cambia | `PermisosTest` | Pasa |
| Asignarse el rol de administrador: no se ofrece y el servidor lo rechaza | `PermisosTest` | Pasa |
| Crear o ampliar un rol con permisos ajenos: rechazado; el rol del administrador da 403 | `PermisosTest` | Pasa |
| Los permisos ajenos se muestran bloqueados en el formulario | `PermisosTest` | Pasa |

Ya existían y siguen pasando:
- Todas las rutas exigen sesión y permiso (`PermisosTest`).
- Bitácora de seguridad, CORS, cabeceras y cookies (`SeguridadLanzamientoTest`).
- Roles y accesos (`SeguridadRolesTest`).
- Sesión única (`SesionUnicaTest`).
- 2FA (`DosPasosTest`).
- Respaldos (`RespaldosTest`).
- Contratación y webhook (`ContratacionTest`).

### 5.2 Aislamiento entre restaurantes (MySQL real, servidor local)

Se crearon RESTAURANTE_A y RESTAURANTE_B con el sistema, cada uno con un plato y una categoría «secretos». El administrador de cada uno tiene **el mismo ID (1)**. **Resultado: 16 de 16 pasan.**

| Ataque desde A | Resultado |
|---|---|
| Listado de platos | Solo los de A |
| `/admin/productos/{id del plato de B}/edit` | 404 (ese ID no existe en la base de A) |
| `/admin/empleados/1/edit` (mismo ID en ambos) | Muestra al de A, nunca al de B |
| `?empresa=`, `?id_empresa=`, `?tenant_id=`, `?restaurant_id=`, `?restaurante=` con el id de B | Sin efecto |
| POST de categoría con `id_empresa` y `empresa` de B en campos ocultos | Se guarda en A; en B no aparece |
| Cookie de sesión alterada | Enviado al login |
| Cookie de sesión de A reutilizada después de cerrar sesión | Enviado al login |
| Enlace de contraseña de B con `empresa` cambiada a A | 403 (firma inválida) |
| El enlace legítimo de B, sin alterar | 200 (sigue funcionando) |
| B ve solo lo suyo | Pasa |

Con B suspendida, una contraseña incorrecta recibe el mensaje genérico y la correcta recibe «La cuenta de este restaurante está suspendida».

Al terminar se borraron por completo A y B: bases, cuentas, permisos de MySQL, caché y las credenciales temporales.

### 5.3 Peticiones manuales (curl)

| Prueba | Resultado |
|---|---|
| POST `/login` sin token CSRF / con token falso | 419 / 419 |
| DELETE `/admin/empleados/1` sin sesión | 419 |
| GET `/admin/empleados` como JSON sin sesión | 401 |
| `Origin: https://atacante.example` | Sin `Access-Control-Allow-Origin` |

### 5.4 Producción (solo lectura)

| Prueba | Resultado |
|---|---|
| Cookie de sesión | `secure; httponly; samesite=lax`, cifrada |
| Cabeceras | CSP estricta, HSTS de 1 año, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`; sin `X-Powered-By` |
| `/.env`, `/.env.example`, `/.git/config`, `/.git/HEAD`, `/.htaccess` | 403 |
| `/composer.json`, `/artisan`, `/storage/logs/laravel.log`, `/vendor/autoload.php`, `/phpinfo.php`, scripts SQL y de despliegue | 404 |
| Método no permitido y un ID desbordado | 405 / 404, sin trazas ni SQL en la respuesta |

### 5.5 Revisión del código

| Tema | Resultado |
|---|---|
| SQL crudo | Todo usa parámetros o valores fijos. `SET ROLE {$rol}` sale de una lista blanca y `SET @app_{$clave}` se valida con `/^[a-z_]+$/`. Las búsquedas escapan `%` y `_`, y limitan a 100 caracteres y 6 palabras. Los filtros validan enteros. No se ordena por columnas que mande el usuario. |
| Blade | Los únicos `{!! !!}` imprimen atributos `aria-*` fijos. |
| JavaScript | Todo `innerHTML` con datos pasa por `esc()` o es HTML ya escapado por Blade. La CSP bloquea los scripts en línea. |
| Funciones peligrosas | No hay `eval`, `unserialize`, `shell_exec` ni `system` en `app/`. `Process` se usa solo con argumentos en arreglo (respaldos y pruebas). |
| Subidas | `image` + `mimes` + tamaño máximo. Las imágenes se vuelven a codificar con GD, lo que quita EXIF y cualquier contenido escondido, y se guardan con nombre aleatorio. La llave `.p12` (máx. 100 KB) se valida abriéndola con su PIN y se guarda cifrada con `APP_KEY`. |
| CSV | Las celdas que empiezan con `= + - @` se neutralizan (inyección de fórmulas). |
| Webhook de ONVO | Rechaza si no hay secreto configurado, compara la firma en tiempo constante, y al confirmar vuelve a consultar el cobro a ONVO. El simulador no existe en producción. |
| Recuperación de contraseña | Enlace firmado de 30 minutos, de un solo uso (la huella es un HMAC del hash actual) y con la misma respuesta exista o no el correo. Al cambiar la contraseña se cierran las sesiones. |
| Consola | Un operador no puede desactivarse a sí mismo ni desactivar al último operador activo. |
| Dependencias | `composer audit`: sin avisos de seguridad. El proyecto no usa npm. |

## 6. Pruebas no ejecutadas o funcionalidades no verificadas

- **Servidor de producción:** no hubo acceso SSH. No se revisaron el sitio de Nginx real, los permisos de archivos, si MySQL escucha solo en local y con TLS (S-07 de la auditoría anterior), el cron, la cola ni los respaldos externos.
- **Herramientas que no estaban instaladas:** Semgrep, PHPStan o Larastan, OWASP Dependency-Check y un escáner dinámico (OWASP ZAP).
- **Pruebas de carga o abuso masivo:** no se hicieron, por la regla de no hacer pruebas destructivas. El abuso se cubrió revisando los límites configurados y con la prueba de fuerza bruta.
- **Procedimientos almacenados:** no se probaron todas las combinaciones de `fn_tiene_permiso`, solo los flujos principales y las rutas.
- **Correo:** no se verificó el envío real ni SPF, DKIM y DMARC.

## 7. Recomendaciones antes de publicar a más clientes

1. **Actualizar el servidor** con estos cambios y aplicarlos a todas las empresas:
   ```
   sudo bash /var/www/restaurante/deploy/ubuntu/actualizar.sh migracion-mysql
   ```
   `actualizar.sh` ya aplica la actualización 009 a todas las empresas y les crea su usuario de MySQL (`empresas:usuarios-bd`).
2. **Limpiar los permisos huérfanos en producción** si ya se borraron empresas allí: `sudo php artisan empresas:limpiar-permisos --revisar` para verlos, y sin `--revisar` para revocarlos.
3. Si un cajero debe dar descuentos, agregar «Aplicar descuentos» a su rol.
4. Si alguna vez se cambia `APP_KEY`, ejecutar `sudo php artisan empresas:usuarios-bd`.
5. **AUD-14:** cambiar la contraseña de `root` local y crear una cuenta de respaldos con los privilegios mínimos.
6. **Revisar el servidor:**
   - Que MySQL escuche solo en `127.0.0.1` o use TLS obligatorio.
   - Que `.env` tenga permisos 640.
   - Que `APP_DEBUG=false`.
   - Que los respaldos externos estén cifrados.
7. **Agregar Semgrep y PHPStan a la integración continua**, y correr OWASP ZAP contra un entorno de pruebas.
