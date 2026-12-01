# Auditoría de seguridad — La Cuchara de Luisón

Fecha: 30/11/2026 · Alcance: repositorio local (rama `migracion-mysql`, con los cambios visuales aún sin confirmar), servidor MySQL 8.4 local y el historial de git. No se ejecutaron ataques contra terceros; las pruebas HTTP se hicieron contra `http://127.0.0.1:8000`.

Este documento no expone secretos: donde se encontró uno, se indica su tipo y ubicación, nunca su valor.

## 1. Resumen

| Nivel | Cantidad | Hallazgos |
|---|---:|---|
| CRÍTICO | 2 | S-01 APP_KEY filtrada en un repositorio público · S-02 archivos internos descargables desde `public/` |
| ALTO | 5 | S-03 configuración de desarrollo · S-04 sin HTTPS ni cookies seguras · S-05 la aplicación opera siempre como `rol_administrador` en MySQL · S-06 contraseña por defecto de `restaurante_app` en un script versionado · S-07 MySQL escucha en todas las interfaces y sin TLS obligatorio |
| MEDIO | 7 | S-08 sin cabeceras de seguridad · S-09 la bitácora se puede alterar · S-10 política de contraseñas débil e inconsistente · S-11 sin recuperación de contraseña · S-12 cambiar la contraseña no cierra las sesiones · S-13 las fotos se guardan directamente en `public/` · S-14 restaurar sin modo de mantenimiento |
| BAJO | 4 | S-15 `X-Powered-By` expuesto · S-16 dependencias con avisos o desactualizadas · S-17 recursos desde CDN sin SRI · S-18 la protección contra fuerza bruta se puede rodear rotando la IP |

## 2. Controles verificados como CUMPLIDOS

| Control | Evidencia |
|---|---|
| Todas las rutas (105) exigen autenticación y un permiso concreto | `php artisan route:list`: cada ruta lleva `auth` y `can:<permiso>`; solo `GET/POST /login` son públicas (`guest`). `routes/web.php` |
| Permisos comprobados en el backend, no solo ocultando botones | Middleware `can:` en cada ruta; `tests/Feature/PermisosTest.php` y `SeguridadRolesTest.php` comprueban el 403 por URL directa |
| Contraseñas con bcrypt | `EmpleadoController.php:62,98` (`Hash::make`), `BCRYPT_ROUNDS=12` |
| Regeneración de la sesión al entrar e invalidación al salir | `AuthController.php:57` (`regenerate`), `:120-121` (`invalidate`, `regenerateToken`) |
| Límite de intentos de inicio de sesión | `AuthController.php:36` (5 intentos por correo+IP, 60 s) y `routes/web.php:30` (`throttle:10,1`) |
| Sesión única por cuenta y expiración por inactividad | `app/Support/SesionUnica.php`, `VerificarSesionUnica.php:25` (un usuario desactivado se expulsa en la siguiente petición) |
| CSRF activo en todos los formularios y peticiones AJAX | Middleware `web` de Laravel; prueba en vivo: `POST /logout` sin token → 419 |
| Sin inyección SQL en el código PHP | Ningún `whereRaw`/`DB::raw` concatena entradas del usuario (`ControllerCaja.php:333,342`, `DashboardController.php:75-76,131` usan texto fijo); los procedimientos reciben parámetros enlazados (`app/Support/Sp.php`) |
| Sin XSS por salida sin escapar | `grep "{!!"` en `resources/views`: 0 coincidencias |
| Protección contra IDOR en caja | `ControllerCaja.php:198-203` (ticket solo propio salvo `caja.supervisar`), `:131-132` (el cajero no puede cobrar a nombre de otro), `:229,250` (turno solo propio) |
| Validación de subida de imágenes | `ProductoController.php:108` (`image`, `mimes:jpg,jpeg,png,webp`, `max:2048`); nombre aleatorio en `:128` |
| Sin asignación masiva peligrosa | No hay `$request->all()` ni `::create($request...)`; los datos pasan por `validate()` y procedimientos |
| Cédulas cifradas en reposo | AES-256-CBC en `fn_cifrar_cedula`; la llave vive en `RestauranteDB_seguridad`, fuera de los respaldos (verificado por `restaurante:pruebas-mysql`) |
| `.env` no se sirve por HTTP | `GET /.env` → 404 |

## 3. Hallazgos

### S-01 · CRÍTICO · La APP_KEY en uso está publicada en GitHub

- **Evidencia:** el archivo `.env` se versionó en 6 commits (de `7b5a362` a `29f2854`) hasta `aee59cd` («Dejar de versionar .env»). El historial incluye una línea `APP_KEY=base64:…`. Se comparó su huella SHA-256 con la del `.env` actual y **son la misma clave**. El remoto `origin` (`github.com/Arielus67/proyecto-bases-de-datos`) es **público** (`gh repo view` → `PUBLIC`).
- **Riesgo:** con la APP_KEY, cualquiera puede descifrar y falsificar cookies cifradas y valores protegidos con `Crypt`, y firmar URLs. Dejar de versionar `.env` no basta: la clave sigue en el historial.
- **Solución:** `php artisan key:generate` en cada instalación y nunca reutilizar esta clave. Opcionalmente, limpiar el historial (`git filter-repo`) y forzar el push, aunque la clave ya debe considerarse comprometida. Configurar un escáner de secretos (gitleaks o GitHub secret scanning).
- **Prioridad:** inmediata.

### S-02 · CRÍTICO · Archivos internos descargables desde `public/`

- **Evidencia (prueba HTTP en vivo):**
  - `GET /theme/bk/RestauranteDB.sql` → **200, 31 228 bytes**. Es un script antiguo (SQL Server) con la estructura completa y los procedimientos de negocio. Está versionado (commit `42c077e`). No contiene datos de clientes ni contraseñas: solo la definición de la columna `contrasena_hash`.
  - `GET /tailwindadmin-v1.0.0.zip` → **200, 8,2 MB** (la plantilla completa).
  - También se sirven `public/package.json`, `package-lock.json`, `gulpfile.js`, `README.md` y `LICENSE` de la plantilla.
- **Riesgo:** expone la lógica de negocio y la estructura de la base, lo que facilita ataques dirigidos. Además, aumenta el tamaño del despliegue y la superficie de ataque.
- **Solución:** quitar de `public/` todo lo que no sea un recurso que la aplicación sirve (`theme/`, `*.zip`, `package*.json`, `gulpfile.js`, `README.md`). Agregar una regla en `.htaccess` o Nginx que niegue `*.sql`, `*.zip`, `*.bak` y `*.md`.

### S-03 · ALTO · Configuración de desarrollo activa

- **Evidencia:** en `.env`, `APP_ENV=local`, `APP_DEBUG=true` y `LOG_LEVEL=debug`. En `bootstrap/app.php:28-30`, `withExceptions` está vacío. El README pide `APP_DEBUG=false` en producción, pero nada lo garantiza.
- **Riesgo:** con `APP_DEBUG=true`, cualquier excepción muestra la traza, rutas internas, consultas SQL y variables de entorno.
- **Solución:** crear un `.env.production` de referencia y agregar un chequeo de arranque (o de `php artisan about`) que falle si `APP_ENV=production` y `APP_DEBUG=true`. Usar páginas de error propias (`resources/views/errors/`).

### S-04 · ALTO · Sin HTTPS ni cookies `Secure`

- **Evidencia:** `APP_URL=http://localhost`. `config/session.php:172` toma `'secure' => env('SESSION_SECURE_COOKIE')`, que no está definido. La cookie real (`curl -I /login`) sale sin el atributo `Secure`. `SESSION_ENCRYPT=false`.
- **Riesgo:** en una red de restaurante (wifi compartido), la cookie de sesión y las contraseñas viajan en claro.
- **Solución:** TLS obligatorio en el servidor web, `SESSION_SECURE_COOKIE=true`, HSTS y `URL::forceScheme('https')` en producción.

### S-05 · ALTO · La aplicación opera siempre con el rol administrador de MySQL

- **Evidencia:** `restaurante_app` tiene los 4 roles y `rol_administrador` por defecto (`SHOW GRANTS`). `DB_IMPERSONAR_ROLES=false` en `.env`, por lo que `AplicarRolSql` no cambia de rol. `rol_administrador` tiene `DELETE` sobre `FACTURA` y `PAGO` (los triggers lo bloquean) y `UPDATE`/`DELETE` sobre `BITACORA_EVENTO`.
- **Riesgo:** si alguien encuentra una falla en la aplicación, tiene en la base los privilegios máximos, no los del mesero. La defensa en profundidad que diseñaron los roles queda inactiva.
- **Solución:** activar `DB_IMPERSONAR_ROLES=true` después de probar el flujo completo con `restaurante_app`. Quitar a `rol_administrador` los `DELETE` innecesarios sobre `FACTURA`, `PAGO` y `BITACORA_EVENTO`.

### S-06 · ALTO · Contraseña por defecto del usuario de base de datos en un script versionado

- **Evidencia:** `database/sql/2_RestauranteDB_programacion.sql:3721` crea `restaurante_app` con una contraseña literal y conocida. En esta instalación ya se cambió, pero cualquier instalación nueva queda con la contraseña publicada.
- **Solución:** que el script no fije contraseña (crear el usuario desde un comando de instalación que genere una aleatoria) o que la instalación se niegue a continuar hasta cambiarla.

### S-07 · ALTO · MySQL expuesto en la red y sin TLS

- **Evidencia:** `@@bind_address = *`, `@@require_secure_transport = 0`.
- **Riesgo:** si el puerto 3306 es accesible desde la red del local, se puede intentar fuerza bruta directa contra `root`.
- **Solución:** `bind-address=127.0.0.1` cuando la base y la aplicación estén en el mismo equipo; si no, TLS obligatorio y firewall. Contraseña fuerte para `root`.

### S-08 · MEDIO · Sin cabeceras de seguridad

- **Evidencia:** la respuesta de `/login` no incluye `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` ni `Strict-Transport-Security`. No existe ningún middleware que las agregue.
- **Riesgo:** clickjacking del panel y mayor impacto de un XSS futuro.
- **Solución:** un middleware de cabeceras, con CSP que permita solo los CDN usados o, mejor, con los recursos servidos localmente.

### S-09 · MEDIO · La bitácora de eventos se puede alterar

- **Evidencia:** `rol_administrador` tiene `UPDATE, DELETE` sobre `BITACORA_EVENTO` (`SHOW GRANTS`). `AUDITORIA_PEDIDO` sí está limitada a `SELECT, INSERT`.
- **Solución:** dejar la bitácora en solo inserción y lectura para todos los roles de la aplicación.

### S-10 · MEDIO · Política de contraseñas débil e inconsistente

- **Evidencia:** el formulario de empleados exige `min:8` (`EmpleadoController.php:147`); el comando de consola exige `min:12` (`AsignarContrasena.php:37`). No se valida complejidad ni contraseñas filtradas, y no hay doble factor.
- **Solución:** `Password::defaults()` en un solo lugar (mínimo 12, `uncompromised()`). Doble factor opcional para administradores.

### S-11 · MEDIO · No existe recuperación de contraseña

- **Evidencia:** el enlace «¿Olvidaste tu contraseña?» (`login.blade.php:70`) solo muestra un aviso (`public/js/modulos/login.js:51`). No hay rutas de restablecimiento y `MAIL_MAILER=log`.
- **Riesgo:** si el único administrador olvida su contraseña, el restaurante depende del desarrollador (acceso a la consola).
- **Solución:** restablecimiento por correo con enlace firmado y caducidad, o al menos un procedimiento documentado de recuperación.

### S-12 · MEDIO · Cambiar la contraseña no cierra las sesiones abiertas

- **Evidencia:** `EmpleadoController.php:98` actualiza el hash pero solo se cierra la sesión al eliminar el empleado (`:42`). Una sesión robada sigue viva hasta que expire.
- **Solución:** llamar a `SesionUnica::cerrar()` al cambiar la contraseña o el rol.

### S-13 · MEDIO · Las fotos subidas se guardan directamente en `public/`

- **Evidencia:** `ProductoController.php:130`, `move(public_path('img/productos'))`. La validación usa `image` + `mimes` (con detección real del tipo), por lo que el riesgo de ejecutar código es bajo. Pero los archivos no se recodifican (pueden conservar metadatos EXIF, como la ubicación) y viven junto al código.
- **Solución:** `Storage::disk('public')` con `storage:link`, recodificar la imagen y eliminar los metadatos.

### S-14 · MEDIO · Restaurar no detiene la operación

- **Evidencia:** `RespaldoController.php:124` hace un respaldo previo y restaura mientras otros usuarios pueden seguir cobrando. No usa `php artisan down` ni bloqueo.
- **Riesgo:** se pueden perder cobros hechos durante la restauración o quedar datos mezclados.
- **Solución:** activar el modo de mantenimiento durante la restauración y cerrar todas las sesiones antes de empezar.

### S-15 · BAJO · `X-Powered-By: PHP/8.2.12`

Desactivar `expose_php` en `php.ini`.

### S-16 · BAJO · Dependencias

- `composer audit`: aviso CVE-2026-123792 en `symfony/yaml 7.4.21` (DoS por análisis de YAML). La trae `laravel/sail`, que es solo de desarrollo; el código de producción no la usa → riesgo bajo.
- `composer outdated`: `laravel/framework 12.70.0 → 12.74.0` y otras versiones menores.
- `barryvdh/laravel-dompdf` está en `require` sin usarse (no hay referencias en `app/`) y con versión `*` (sin restricción).
- **Solución:** `composer update` de versiones menores, quitar dompdf y fijar las restricciones de versión.

### S-17 · BAJO · Recursos externos desde CDN sin integridad

Tabler Icons, Preline, Chart.js y Google Fonts se cargan desde CDN sin `integrity` (SRI). Si el CDN se compromete, se puede inyectar JavaScript en el panel. Además, sin internet el sistema pierde iconos y gráficos. Solución: servirlos localmente.

### S-18 · BAJO · La fuerza bruta distribuida no se frena

La llave del limitador es `correo|IP` (`AuthController.php:34`). Rotando direcciones IP se evita el límite. No hay bloqueo de cuenta ni aviso al administrador. Solución: un límite adicional por correo y alertas.

## 4. NO VERIFICADO

- Comportamiento real detrás de un proxy (`TrustProxies`) y con HTTPS: no hay entorno de producción.
- Análisis dinámico automatizado (OWASP ZAP o similar): no se ejecutó.
- Contenido de los procedimientos almacenados frente a todas las combinaciones de permisos de `fn_tiene_permiso`: verificado solo para los flujos principales.
