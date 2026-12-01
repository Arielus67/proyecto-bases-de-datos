# Cambios

## [Sin publicar] — 2026-11-30 · Correcciones de la auditoría comercial

### Nuevo
- **Rediseño de la página comercial** («baldosa hidráulica»): piso de baldosas trazado a compás, esquinas rectas y trazo monolineal como el logotipo; elegidor «Arme su equipo» que recomienda el plan según meseros, cajeros y cocina (con usuarios extra e IVA); capturas reales del sistema; precios con moneda e IVA visibles junto al selector; tarjetas más cortas y comparación plegada; plan recomendado primero y barra fija en celulares; WhatsApp de ventas (`SISTEMA_MARCA_WHATSAPP`). Sin cambios en planes ni precios.
- **Página comercial en «/»** con 3 planes (Esencial, Profesional, Premium), pago mensual o anual (2 meses gratis), usuarios incluidos por rol y usuario extra; comparación y preguntas frecuentes. Precios en `config/planes.php`; se apaga con `PAGINA_COMERCIAL=false`.
- **Instalación automática en Ubuntu Server 26.04** (`deploy/ubuntu/instalar-servidor.sh`): PHP-FPM, MySQL 8.4 local, Nginx, HTTPS, firewall, fail2ban, cron, permisos mínimos y verificación final; `actualizar.sh` para versiones nuevas. `deploy/windows/asegurar-equipo-local.ps1` para el equipo de desarrollo.
- **Configuración de la empresa** (Control → Empresa): nombre comercial, razón social, identificación, actividad económica, contacto, dirección, logo, moneda, tasas de IVA y servicio, mensaje del ticket, responsable de datos y retención de bitácora. El nombre y el logo se usan en menú, login, tickets y páginas legales; las tasas, en el cobro.
- `restaurante:instalar`: instalación guiada con contraseña aleatoria para `restaurante_app`, administrador propio y cuentas de prueba desactivadas.
- `restaurante:actualizar` y `database/sql/actualizaciones/` con la tabla `VERSION_ESQUEMA`.
- Respaldo automático diario con rotación, copia externa cifrada (AES-256-GCM) y `restaurante:descifrar`.
- `restaurante:depurar`: retención de bitácora y sesiones.
- Recuperación de contraseña por correo (enlace firmado, 30 minutos, un solo uso).
- Páginas `/privacidad` y `/terminos` (plantillas), consentimiento de clientes, exportación y anonimización.
- Exportación CSV del reporte de ventas y paginación.
- Páginas de error propias (403, 404, 419, 429, 500, 503).
- `restaurante:historial`: un año de ventas ficticias y coherentes para pruebas de volumen.
- Términos y condiciones completos (cuentas, uso, supervisión, comprobantes, propiedad intelectual, ley aplicable); siguen pendientes de revisión legal.
- País de la empresa y ubicación en cascada (país → provincia → cantón → distrito) con API interna `/api/ubicaciones` y datos locales (actualización 002).
- Marca del software «Arqenta System» (`SISTEMA_MARCA`) como firma en login, panel, páginas legales, errores, correo y ticket.
- Pantalla de permisos rediseñada (secciones, tarjetas por módulo, búsqueda, permisos sensibles) y menú lateral que conserva su posición.
- Fase `montos` en el kit de MySQL y flujo de CI en GitHub Actions.

### Seguridad
- **Verificación en dos pasos (TOTP)**: obligatoria para quien tiene permisos administrativos (`SEGURIDAD_2FA_OBLIGATORIA`), opcional para el resto. Secreto cifrado con APP_KEY, 8 códigos de respaldo de un solo uso (guardados como HMAC), protección contra reutilización de códigos, límite de intentos y desafío que vence en 5 minutos. Pantalla «Seguridad de la cuenta» y restablecimiento por un administrador. Actualización 003.
- **CSP estricta**: `script-src 'self'` y `style-src 'self'` sin `'unsafe-inline'`; los estilos y scripts en línea pasaron a archivos y una prueba impide reintroducirlos.
- APP_KEY rotada; `restaurante_app` ya no tiene una contraseña fija en el script.
- Contraseñas de 12+ caracteres con mayúsculas, minúsculas y números; se cierran las sesiones al cambiar contraseña, rol o estado.
- Cabeceras de seguridad (CSP, X-Frame-Options, nosniff, Referrer-Policy, HSTS con HTTPS).
- `rol_administrador` ya no puede borrar facturas ni pagos ni modificar la bitácora.
- `DB_IMPERSONAR_ROLES=true` por defecto; corregido que con roles activos los procedimientos no se encontraban (MySQL oculta su firma en `information_schema` cuando el permiso viene de un rol) y que la cabecera de sesión fallara para cajeros (el rol del empleado se carga antes de `SET ROLE`).
- Bloqueo de escrituras (503) mientras se restaura un respaldo.
- Fotos y logos re-codificados (sin EXIF ni contenido incrustado).
- Sin CDN: íconos, fuentes y librerías servidos desde `public/vendor`.
- Limpieza de `public/` (plantilla de demostración, zip, archivos de compilación) y reglas en `.htaccess`.
- Dependencias actualizadas (Laravel 12.74, Symfony 7.4.2x); `composer audit` sin avisos. Eliminado `barryvdh/laravel-dompdf` (sin uso).
- En producción, `APP_DEBUG=true` se ignora y se registra.

### Cambios
- **PHP 8.6 y Laravel 13** (13.44, PHPUnit 12, Symfony 8.x): sin avisos de obsolescencia; mínimo PHP 8.4. `config/database.php` usa `Pdo\Mysql::ATTR_SSL_CA` en PHP 8.5+.
- El ticket se identifica como **comprobante interno** y muestra los datos fiscales de la empresa.
- El cobro toma el IVA y el servicio de la configuración de la empresa.
- Logs diarios (`LOG_STACK=daily`).

### Eliminado
- Código sin uso: `User`, `UserFactory`, layouts y estilos antiguos, `sondeo.js`, fondos fotográficos.
