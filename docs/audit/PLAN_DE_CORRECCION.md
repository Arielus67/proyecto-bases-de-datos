# Plan de corrección priorizado

Complejidad: **S** = menos de medio día · **M** = 1 a 3 días · **L** = 1 a 2 semanas · **XL** = más de 2 semanas o requiere terceros.
Los IDs remiten a SEGURIDAD (S-), ARQUITECTURA (A-), BASE_DATOS (D-), UI_UX (U-) y QA_TESTING.

## Fase 0 — Bloqueantes inmediatos (antes de mostrar el sistema a nadie fuera del equipo)

| # | Tarea | Archivos | Complejidad | Depende de |
|---|---|---|---|---|
| 1 | **Rotar la APP_KEY** en toda instalación, tratar la actual como comprometida y evaluar limpiar el historial (`git filter-repo`) | `.env`, historial git | S | — |
| 2 | **Limpiar `public/`**: borrar `theme/` (incluye `bk/RestauranteDB.sql`), `tailwindadmin-v1.0.0.zip`, `package*.json`, `gulpfile.js`, `postcss.config.js`, `README.md` y `LICENSE` de la plantilla (conservar el aviso de licencia en `docs/`). Negar `*.sql`, `*.zip` y `*.bak` en `.htaccess` | `public/` | S | — |
| 3 | La contraseña de `restaurante_app` no debe venir fija en el script | `database/sql/2_RestauranteDB_programacion.sql:3721` | S | 7 |
| 4 | Arreglar las 2 pruebas que fallan con Node y fijar `APP_NAME` en `phpunit.xml` | `tests/Feature/JavascriptVistasTest.php`, `phpunit.xml` | S | — |

## Fase 1 — Seguridad y operación mínima para un primer cliente piloto

| # | Tarea | Archivos | Complejidad | Depende de |
|---|---|---|---|---|
| 5 | Configuración de producción: `.env.production` de referencia, chequeo de arranque que impida `APP_DEBUG=true` en producción y páginas de error propias | `.env.example`, `bootstrap/app.php`, `resources/views/errors/` | S | — |
| 6 | Middleware de cabeceras de seguridad (CSP, X-Frame-Options, nosniff, Referrer-Policy, HSTS), HTTPS y `SESSION_SECURE_COOKIE` | `app/Http/Middleware/`, `bootstrap/app.php` | M | 5 |
| 7 | Instalador `restaurante:instalar`: crea las bases, genera la contraseña de `restaurante_app` y el primer administrador, y escribe el `.env` | `app/Console/Commands/`, scripts SQL | M | 3 |
| 8 | Activar `DB_IMPERSONAR_ROLES=true` y quitar los privilegios sobrantes de `rol_administrador` (`DELETE` en `FACTURA`/`PAGO`, `UPDATE`/`DELETE` en `BITACORA_EVENTO`). Probar el flujo completo con `restaurante_app` | script 2, `.env` | M | 7 |
| 9 | Respaldos automáticos diarios (`schedule`), rotación y copia externa cifrada. Procedimiento escrito para respaldar la llave de cifrado | `routes/console.php`, `RespaldoMysql`, docs | M | — |
| 10 | Restaurar en modo mantenimiento y cerrando sesiones | `RespaldoController.php` | S | — |
| 11 | Política de contraseñas única (mínimo 12, `uncompromised`); cerrar sesiones al cambiar la contraseña o el rol | `AppServiceProvider`, `EmpleadoController.php:147,98`, `AsignarContrasena.php` | S | — |
| 12 | Recuperación de contraseña (correo con enlace firmado) o procedimiento documentado | rutas, `AuthController`, mail | M | correo SMTP |
| 13 | MySQL: `bind-address=127.0.0.1` o TLS; desactivar `expose_php`; rotación de registros (`daily`) | `my.ini`, `php.ini`, `.env` | S | — |

## Fase 2 — Producto vendible a más de un restaurante

| # | Tarea | Archivos | Complejidad | Depende de |
|---|---|---|---|---|
| 14 | **Versionado del esquema:** tabla `VERSION_ESQUEMA`, scripts incrementales y comando `restaurante:actualizar` | `database/sql/`, comando nuevo | L | 7 |
| 15 | **Configuración de la empresa:** razón social, cédula jurídica, dirección, teléfono, logo, tasas de IVA y servicio; usarla en ticket, login, caja y `sp_cobrar_cuenta` | tabla nueva, pantalla, `ticket.blade.php`, `login.blade.php:23`, `caja.js:79-80`, script 2 `:3187-3188` | L | 14 |
| 16 | **Documento fiscal:** renombrar «Factura» a «Comprobante interno» con leyenda inmediata; luego, integración de facturación electrónica (directa o mediante un proveedor autorizado) | `ticket.blade.php`, módulo nuevo | S + XL | asesoría tributaria |
| 17 | **Datos personales:** aviso de privacidad en el formulario de clientes, registro de consentimiento, `sp_cliente_anonimizar`, exportación de los datos de un titular, política de retención y tarea de depuración | `ClienteController`, script 2, `routes/console.php` | M | asesoría legal |
| 18 | Documentos legales: política de privacidad, términos de uso, EULA, contrato de encargo del tratamiento; enlazarlos desde el login | `docs/legal/`, `login.blade.php:87` | M | asesoría legal |
| 19 | Quitar contenido simulado del login («Abierto · Cenas», marca escrita a mano) | `login.blade.php:3,23,94` | S | 15 |
| 20 | Reporte de ventas paginado y exportación CSV/Excel; búsqueda por texto en listados | `ReporteVentasController.php`, vistas de índice | M | — |
| 21 | Confirmar la licencia de la plantilla (MaterialM o TailwindAdmin) y de `platillo.jpg` y las fotos de productos; reemplazar las que no tengan licencia | `public/img/`, `docs/ICONOS_Y_LICENCIAS.md` | S | — |

## Fase 3 — Calidad sostenible

| # | Tarea | Archivos | Complejidad | Depende de |
|---|---|---|---|---|
| 22 | CI (GitHub Actions): PHPUnit sobre SQLite **y** sobre MySQL real, `restaurante:pruebas-mysql`, Pint, `composer audit`; que falte Node o MySQL sea un error | `.github/workflows/` | M | 4 |
| 23 | Pruebas de los montos de cobro y de la anulación con devolución de inventario | `tests/` | M | 22 |
| 24 | Pruebas de navegador (Playwright o Dusk) de salón, cocina y caja en escritorio y móvil | `tests/Browser/` | L | 22 |
| 25 | Eliminar código muerto (ARQUITECTURA A-04) y unificar los layouts `app`/`operativo` | `resources/views/layouts/`, `public/css/sistema/`, `public/js/` | M | 24 (para detectar regresiones) |
| 26 | Servir localmente los recursos de CDN con SRI o empaquetados | layouts, `RecursosPlantilla` | S | 6 |
| 27 | Quitar `barryvdh/laravel-dompdf`; `composer update` de versiones menores; fijar restricciones de versión | `composer.json` | S | 22 |
| 28 | Guía de despliegue, guía de mantenimiento, CHANGELOG y etiquetas de versión | `docs/` | M | 14 |
| 29 | Docker Compose de referencia (opcional) | raíz | M | 28 |
| 30 | Prueba de volumen (un año de datos) y revisión de `EXPLAIN` | — | M | — |

## Dependencias clave

```
1,2 ──────────────────────────────► (habilitan cualquier demostración externa)
3 → 7 → 8
7 → 14 → 15 → 19
16 (leyenda) inmediato; 16 (integración) ← asesoría tributaria
17,18 ← asesoría legal
4 → 22 → 23,24 → 25
```

---

## Estado de las correcciones (2026-11-30)

Verificación: 206 pruebas automáticas en verde (2 omitidas), kit de MySQL completo en verde (incluye la fase nueva `montos`), flujo mesero → cocina → caja probado por HTTP con `restaurante_app` y `DB_IMPERSONAR_ROLES=true`, `composer audit` sin avisos.

| # | Estado | Nota |
|---|---|---|
| 1 | Hecho parcial | APP_KEY rotada en esta instalación. **No** se reescribió el historial de git: la llave anterior sigue en commits públicos y no debe usarse en ninguna instalación |
| 2 | Hecho | `public/` limpio; licencia de la plantilla copiada a `docs/licencias/`; `.htaccess` bloquea sql/zip/bak/env/md/enc |
| 3 | Hecho | `IDENTIFIED BY RANDOM PASSWORD`; el instalador asigna otra aleatoria y la escribe en `.env` |
| 4 | Hecho | |
| 5 | Hecho | `.env.production.example`, guardia de `APP_DEBUG` y páginas 403/404/419/429/500/503 |
| 6 | Hecho | CSP con `'unsafe-inline'` (las vistas usan estilos y scripts en línea); endurecer con nonces queda como mejora |
| 7 | Hecho | `restaurante:instalar` |
| 8 | Hecho | Además se corrigió un fallo real que aparecía al activarlo: MySQL oculta la firma de los procedimientos cuando el permiso viene de un rol (`Sp::precargarFirmas`) |
| 9 | Hecho | `restaurante:respaldar` (+ `--llave`), `restaurante:descifrar`, rotación y copia externa AES-256-GCM |
| 10 | Hecho | 503 para los demás usuarios durante la restauración y actualizaciones aplicadas al terminar |
| 11 | Hecho parcial | Mínimo 12 con mayúsculas, minúsculas y números; cierre de sesiones. **Sin** `uncompromised()` porque requiere salida a Internet (Have I Been Pwned) |
| 12 | Hecho | Requiere configurar `MAIL_*` en producción |
| 13 | Documentado | `LOG_STACK=daily` aplicado. `bind-address` y `expose_php` son de la configuración del servidor: ver `docs/DESPLIEGUE.md` |
| 14 | Hecho | `VERSION_ESQUEMA`, `database/sql/actualizaciones/`, `restaurante:actualizar` |
| 15 | Hecho | Control → Empresa; `sp_cobrar_cuenta` lee las tasas de `EMPRESA` |
| 16 | Hecho parcial | Ticket como «comprobante interno» con leyenda. **Pendiente:** facturación electrónica de Hacienda (requiere proveedor y asesoría tributaria) |
| 17 | Hecho | Consentimiento, exportación JSON, anonimización, retención configurable |
| 18 | Hecho parcial | `/privacidad` y `/terminos` redactados (términos completos con normativa costarricense) pero **sin revisión de un abogado**; EULA y contrato de encargo no redactados: requieren abogado |
| 19 | Hecho | |
| 20 | Hecho parcial | Paginación y CSV del reporte de ventas; la búsqueda por texto en listados queda pendiente |
| 21 | Hecho parcial | Plantilla identificada (TailwindAdmin, MIT). `platillo.jpg` y fotos de productos siguen **sin licencia verificada** (`docs/LICENCIAS.md`) |
| 22 | Hecho, sin verificar | `.github/workflows/ci.yml` escrito; no se ha ejecutado en GitHub |
| 23 | Hecho parcial | Montos de cobro, cambio de tasas, anulación, anonimización y privilegios en el kit. Falta medir la devolución exacta de inventario al anular |
| 24 | Pendiente | |
| 25 | Hecho parcial | Código muerto eliminado; layouts `app`/`operativo` sin unificar |
| 26 | Hecho | `public/vendor/` |
| 27 | Hecho | Laravel 12.74; dompdf eliminado |
| 28 | Hecho | `docs/DESPLIEGUE.md`, `docs/OPERACION.md`, `CHANGELOG.md` (sin etiqueta de versión: no se hizo commit) |
| 29 | Pendiente | Opcional |
| 30 | Hecho | `restaurante:historial`: 13 583 pedidos, 47 697 líneas, 13 334 facturas en un año. Pantallas < 0,6 s; reporte anual por producto 0,39 s; los índices existentes cubren las consultas. Encontró un fallo con roles activos en `/caja/facturas` (corregido) |

### Hallazgo nuevo
- **Cuentas de prueba con contraseña conocida.** Las cuatro cuentas del script 3 comparten un hash bcrypt público en el repositorio. `restaurante:instalar` desactiva todas salvo el administrador (a menos que se use `--conservar-demo`). En la base de desarrollo actual siguen activas.
