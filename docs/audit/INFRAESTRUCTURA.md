# Infraestructura y despliegue — La Cuchara de Luisón

## 1. Estado actual (verificado)

| Elemento | Estado | Evidencia |
|---|---|---|
| Entorno de ejecución | Solo desarrollo: XAMPP en Windows + `php artisan serve` | `.env` `APP_ENV=local`, README §16 |
| Docker / Dockerfile / Compose | **No existe** | sin archivos en la raíz |
| CI/CD | **No existe** | sin `.github/`, sin otro pipeline |
| HTTPS | **No configurado** | `APP_URL=http://localhost`, cookie sin `Secure` |
| Servidor web de producción (Nginx/Apache/IIS) | No documentado más allá de una mención | README §16 |
| PHP | 8.2.12 ZTS de XAMPP, `expose_php` activo | `X-Powered-By` en las respuestas |
| OPcache | NO VERIFICADO | — |
| MySQL | 8.4.8, `bind_address=*`, TLS no obligatorio, binlog activo (30 días) | variables del servidor |
| Sesiones / caché / colas | `file` / `file` / `sync` | `.env` |
| Registros | `stack` → `single` (un solo archivo, sin rotación), nivel `debug` | `config/logging.php:62`, `.env` |
| Monitoreo / alertas | **No existe** (solo la ruta `/up` de Laravel) | — |
| Respaldos | Manuales desde el panel (`mysqldump`), carpeta local, sin rotación ni copia externa | `RespaldoController`, `config/restaurante.php` |
| Tareas programadas | **Ninguna** | `routes/console.php` solo tiene `inspire` |
| Versionado de entregas | Sin etiquetas (`git tag` vacío), sin CHANGELOG | git |
| Archivos de desarrollo en `public/` | `theme/` (con un `.sql`), `.zip` de la plantilla, `package.json`, `gulpfile.js` | ver SEGURIDAD S-02 |
| Datos de prueba | La base principal solo tiene 4 usuarios de prueba con correos `@restaurante.cr`; el script 3 los crea siempre | `3_datos_iniciales.sql` |

## 2. Rendimiento medido

- Respuestas de 26 a 169 ms por pantalla con unos 380 pedidos, en el equipo de desarrollo y con un solo usuario a la vez (ver BASE_DATOS §4).
- **Estrés (kit, 30/11/2026):**
  - 5 usuarios simultáneos durante 5 s: 213 operaciones, 0 errores, 27 op/s, p95 203 ms.
  - 10 usuarios: 144 operaciones, 0 errores, 15 op/s, p95 662 ms.
  - Se hizo con `php artisan serve` (un solo proceso), que no es representativo de producción.
- **NO VERIFICADO:** el rendimiento con PHP-FPM y OPcache, con HTTPS y con un año de datos.
- **Carga recurrente:** cada pantalla de salón, cocina y caja consulta el servidor cada 5 s (`public/js/sondeo.js`). Con 10 terminales son unas 120 peticiones por minuto en reposo. Es aceptable, pero conviene medirlo en producción.
- **Dependencia de internet:** fuentes, iconos y Chart.js vienen de CDN. Si el local se queda sin internet, la interfaz se degrada aunque el servidor esté en la red local.

## 3. Lo que falta para producción

| Prioridad | Tarea |
|---|---|
| Crítica | Generar una APP_KEY nueva por instalación (la actual es pública; ver SEGURIDAD S-01) |
| Crítica | Limpiar `public/` (`theme/`, `.zip`, archivos de la plantilla) |
| Alta | `.env.production` de referencia: `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true` |
| Alta | Guía de despliegue: Nginx/Apache + PHP-FPM + OPcache, permisos de `storage/` y `bootstrap/cache`, `config:cache`, `route:cache`, `view:cache` |
| Alta | HTTPS (certificado local o Let's Encrypt según el modelo de instalación) |
| Alta | Respaldo automático diario, retención y copia externa cifrada; respaldo de la llave de cifrado en un lugar seguro |
| Alta | Instalador o comando `restaurante:instalar` que cree la base, genere las contraseñas y el primer administrador sin editar archivos a mano |
| Media | Rotación de registros (`LOG_STACK=daily`) y un servicio de errores (Sentry, Flare o similar) o al menos alertas por correo |
| Media | Comprobación de salud que incluya MySQL y espacio en disco, y un monitor externo |
| Media | `bind-address=127.0.0.1` en MySQL si va en el mismo equipo; TLS si no |
| Media | Docker Compose opcional para estandarizar la instalación (PHP-FPM + Nginx + MySQL 8) |
| Media | Procedimiento de actualización: respaldo → modo mantenimiento → código → scripts incrementales → caché → fin del mantenimiento |
| Baja | Servir localmente las bibliotecas de CDN; desactivar `expose_php` |

## 4. Estrategia de restauración (propuesta)

1. Aislar el equipo y activar `php artisan down`.
2. Restaurar `RestauranteDB_seguridad` desde el respaldo de la llave (si se perdió el servidor).
3. Restaurar el último `.sql` verificado (huella SHA-256) con `mysql`.
4. Si hace falta recuperar hasta un minuto concreto, aplicar los binlogs desde ese punto (requiere conservarlos fuera del equipo).
5. Verificar conteos y el último número de factura, cerrar las sesiones activas y ejecutar `php artisan up`.
6. Documentar cada restauración. Hoy no existe ninguno de estos procedimientos por escrito, salvo el botón de restaurar.
