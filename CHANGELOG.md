# Cambios

## [Sin publicar] — 2026-11-30 · Correcciones de la auditoría comercial

### Nuevo
- **Formulario de tarjeta de ONVO dentro del sitio** (`/contratar/pagar/{orden}`): el servidor crea el cobro (`POST /v1/payment-intents`) y la página muestra el formulario de ONVO (SDK en un iframe de `sdk.onvopay.com`) junto al resumen del plan, con aviso de modo de prueba y mensajes claros si el banco rechaza la tarjeta. Solo esa página permite en la CSP el script y el iframe de ONVO y sus estilos en línea; el resto del sitio sigue estricto. Nueva variable `ONVO_PUBLIC_KEY`.

### Corregido
- **Impresión del ticket**: salía en hoja carta estirada porque `@page { size: 80mm auto }` no es CSS válido. Ahora la hoja tiene el ancho del rollo (80 o 58 mm) y el largo del ticket, en una sola página; en 58 mm los montos ya no se parten en dos líneas.
- El service worker pide a la red los archivos sin versión (`?v=`), para no mostrar un estilo o script viejo después de una actualización.
- **La pasarela de pago pasa de Tilopay a ONVO Pay**: la ventana crea una sesión de cobro en ONVO (monto en centavos calculado en el servidor, correo del cliente y número de orden) y lleva a su formulario seguro. Al volver, o al llegar el webhook firmado (`/contratar/webhook/onvo`, HMAC con `ONVO_WEBHOOK_SECRET`), el resultado se confirma consultando la sesión y el cobro en ONVO; un pago confirmado gana aunque antes se hubiera cancelado. Actualización 005 (`sesion_pasarela`). Variables `ONVO_SECRET_KEY`, `ONVO_WEBHOOK_SECRET` y `ONVO_SIMULAR` en lugar de las de Tilopay.
- **Aplicación instalable (PWA)**: el sistema se instala en celulares, tablets y computadoras con el nombre del restaurante (`/manifest.webmanifest`, íconos en `public/img/pwa/`). El ingreso ofrece «Instalar la aplicación» (o explica cómo hacerlo en iPhone). El service worker (`public/sw.js`) guarda solo archivos estáticos y la pantalla «Sin conexión»; las pantallas con pedidos, cuentas o existencias siempre se piden al servidor. Requiere HTTPS (o `localhost`).
- **Comprobante por correo al cliente** al confirmarse el pago: personalizado con su nombre, restaurante, plan, desglose con IVA, orden, tarjeta, próximo cobro y pasos siguientes, con «responder a» ventas y el enlace «Ver mi plan».
- **Verificación del correo antes de cobrar**: el dominio tiene que poder recibir correo (registros MX o A/AAAA en el DNS; «MX nulo» se rechaza). Si se parece a uno común («gmial.com»), se sugiere la corrección y se pide confirmarlo una vez. Se vuelve a verificar antes de enviar el comprobante.
- **«Mi plan»**: quien ya pagó queda reconocido en ese dispositivo (cookie cifrada con el número de orden) o con el enlace firmado del comprobante (90 días). En «/» ve su plan, vigencia, quién pagó y cómo pedir ayuda; la página de planes solo aparece si la pide («Ver planes y precios»). «Dejar de reconocer este dispositivo» para equipos compartidos.
- **Ventana de pago con tarjeta (Tilopay)** en la página comercial: elige plan, mensual o anual y usuarios extra; muestra el desglose con IVA y el total; pide los datos del restaurante y lleva al formulario seguro de Tilopay. El monto se calcula en el servidor (`App\Support\Cotizacion`), la orden se guarda en `CONTRATACION` (actualización 004) y el resultado se confirma consultando a Tilopay, nunca con los parámetros del retorno; un monto aprobado distinto no se da por pagado. Página `/contratar` sin JavaScript, páginas de resultado (pagado, rechazado, en revisión), aviso a ventas por correo y pasarela simulada solo para desarrollo (`TILOPAY_SIMULAR`). Variables `TILOPAY_API_USER`, `TILOPAY_API_PASSWORD`, `TILOPAY_KEY`; la CSP permite enviar el formulario a Tilopay.
- **Nuevo estilo de la página comercial**: el estándar de las páginas de precios SaaS (blanco, aireado, un solo verde de acción), en lugar de la «baldosa hidráulica». Pantallas completas reales del sistema (salón en el héroe; caja, menú, inventario y reportes en pestañas), en lugar de recortes.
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
