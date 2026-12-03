# Guía de despliegue en producción

Instalación de **un restaurante** en un servidor propio (Windows o Linux) con MySQL 8.4. Se asume que el servidor está en la red del local o detrás de HTTPS.

## 0. Instalación automática (recomendada): Ubuntu Server 26.04 LTS

`deploy/ubuntu/instalar-servidor.sh` deja el servidor listo y asegurado con un solo comando:

- **Software:** PHP 8.6 (o 8.5 si 8.6 no está en los repositorios) con PHP-FPM, MySQL 8.4 y Nginx con la raíz en `public/`.
- **HTTPS:** certificado de Let's Encrypt con renovación automática.
- **Red:**
  - firewall que solo deja pasar los puertos 22, 80 y 443;
  - fail2ban;
  - MySQL escuchando solo en `127.0.0.1`.
- **Cuentas de MySQL:** root solo con `sudo mysql`, y contraseñas aleatorias para `restaurante_admin` y `restaurante_app`.
- **Mantenimiento:**
  - permisos mínimos (el servidor web solo escribe en `storage/`, `bootstrap/cache/` y `public/img/`);
  - cron para respaldos y depuración;
  - actualizaciones de seguridad automáticas.
- **Comprobación final:**
  - `/.env` no se puede descargar;
  - MySQL no está expuesto a la red;
  - se genera un respaldo de prueba;
  - `composer audit` no da avisos.

Requisitos: un servidor con Ubuntu Server 26.04 LTS (2 GB de RAM como mínimo) y un dominio cuyo registro **A** ya apunte a la IP del servidor.

```bash
curl -fsSLO https://raw.githubusercontent.com/Arielus67/proyecto-bases-de-datos/main/deploy/ubuntu/instalar-servidor.sh
sudo bash instalar-servidor.sh --dominio caja.mirestaurante.cr --correo admin@mirestaurante.cr \
     --empresa "Mi Restaurante" --nombre Ana --apellido Mora --ssh-ip <su IP fija>
```

El script pide la contraseña del administrador y al final:

- deja los datos de acceso en `/root/restaurante-credenciales.txt` (pásalos a un gestor de contraseñas y borra el archivo);
- muestra los pasos que faltan: activar la 2FA, configurar el correo SMTP y definir una copia de respaldos fuera del servidor.

Puede volver a ejecutarse sin perder datos. Para instalar versiones nuevas: `sudo bash /var/www/restaurante/deploy/ubuntu/actualizar.sh`. Ese script respalda antes de empezar, usa el modo mantenimiento y aplica las actualizaciones de la base.

**Página comercial para Google** (solo la instalación de Arqenta, con `PAGINA_COMERCIAL=true`): `sudo bash /var/www/restaurante/deploy/ubuntu/publicar-seo.sh --dominio arqentasystem.tech --correo SU-CORREO [--ga4 G-…] [--verificacion CÓDIGO]`. Configura el dominio canónico, Analytics y Search Console, agrega compresión y caché a Nginx y redirige `www` al dominio sin `www`. Detalles en `docs/SEO_INFORME.md`.

**Equipo de desarrollo (Windows):** `deploy/windows/asegurar-equipo-local.ps1 -CambiarPhp`, ejecutado como administrador, deja MySQL escuchando solo en `127.0.0.1` y hace que el comando `php` use PHP 8.6.

Las secciones siguientes describen la instalación manual (por ejemplo, en Windows Server).

## 0b. En una PC con Windows publicada con un túnel de Cloudflare (sin servidor pagado)

El sistema corre en una PC del restaurante y Cloudflare le da una dirección pública con HTTPS sin abrir puertos del router.

1. **Cloudflare** (gratis): agregue su dominio y cambie los *nameservers* donde lo compró. En **Zero Trust → Networks → Tunnels** cree un túnel *Cloudflared*, instale el conector en la PC con el comando que muestra para Windows (queda como servicio) y agregue un **Public hostname**, por ejemplo `caja.sudominio.com` → **HTTP** `localhost:80`.
2. **Servidor web** (PowerShell **como administrador**, en la carpeta del proyecto):
   ```
   powershell -ExecutionPolicy Bypass -File deploy\windows\servidor-restaurante.ps1
   ```
   Instala el servicio **RestauranteWeb** (el Apache de XAMPP con su propia configuración, solo en `localhost:80`, sin tocar el `httpd.conf` de XAMPP) y la tarea **Restaurante - PHP**, que mantiene 6 procesos de PHP 8.6 atendiendo en paralelo. Detenga antes el Apache del panel de XAMPP si usa el puerto 80. Para quitarlo: `-Quitar`.
3. **`.env`** de producción: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://caja.sudominio.com`, `TRUSTED_PROXIES=127.0.0.1,::1`, `SESSION_SECURE_COOKIE=true`, `ONVO_SIMULAR=false`, `LOG_LEVEL=warning`. Luego `php artisan config:cache`, `php artisan route:cache` y `php artisan view:cache`.
4. **Tareas programadas**: `deploy\windows\programar-tareas.ps1` (respaldos, Hacienda, ONVO).
5. La PC debe quedar **encendida** y sin suspenderse (Configuración → Sistema → Energía → «Nunca»). Configure una copia de los respaldos **fuera de la PC**.

## 1. Requisitos

| Componente | Versión | Notas |
|---|---|---|
| PHP | **8.6** (mínimo 8.4; 8.2 y 8.3 ya no sirven) | Extensiones: `pdo_mysql`, `mbstring`, `openssl`, `gd` (fotos y logo), `intl`, `fileinfo` |
| MySQL | 8.4 LTS | `mysqldump` y `mysql` disponibles (ruta en `MYSQL_BIN_PATH`) |
| Servidor web | IIS, Apache o Nginx + PHP-FPM | La raíz del sitio debe ser la carpeta `public/` |
| Composer | 2.x | Solo para instalar dependencias |

## 2. Configuración del sistema

**MySQL** (`my.ini` / `my.cnf`):

```ini
[mysqld]
bind-address = 127.0.0.1      # solo conexiones locales; cambie solo si la app está en otro equipo
default-time-zone = '-06:00'
```

**PHP** (`php.ini`):

```ini
expose_php = Off
display_errors = Off
opcache.enable = 1
upload_max_filesize = 4M
post_max_size = 8M
```

## 3. Instalación

```bash
composer install --no-dev --optimize-autoloader
cp .env.production.example .env        # Windows: copy .env.production.example .env
```

Complete en `.env` como mínimo: `APP_URL`, `DB_BACKUP_USERNAME`/`DB_BACKUP_PASSWORD` (cuenta administradora de MySQL), `DB_BACKUP_PATH`, `DB_BACKUP_COPIA_EXTERNA`, `DB_BACKUP_FRASE` y los datos `MAIL_*`. Luego:

```bash
php artisan key:generate
php artisan restaurante:instalar --empresa="Nombre del restaurante" --correo=admin@restaurante.com
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

El instalador crea las bases, aplica las actualizaciones, genera una contraseña aleatoria para `restaurante_app` (la escribe en `.env`), crea el administrador y desactiva las cuentas de prueba.

> Guarde la APP_KEY y la contraseña de `restaurante_app` en un gestor de contraseñas. Nunca copie el `.env` de otra instalación.

## 4. HTTPS y proxy

- Con certificado en el propio servidor: `FORZAR_HTTPS=true` y `SESSION_SECURE_COOKIE=true`.
- Detrás de un proxy inverso o balanceador: además `TRUSTED_PROXIES=<IP del proxy>`.
- La aplicación envía HSTS automáticamente cuando la petición llega por HTTPS.

## 5. Tareas programadas

Ejecute `php artisan schedule:run` **cada minuto**:

- **Windows:** `powershell -ExecutionPolicy Bypass -File deploy\windows\programar-tareas.ps1 -Php C:\php\php.exe` (registra la tarea «Restaurante - tareas programadas» cada minuto, sin ventana). A mano: Programador de tareas → acción `C:\php\php.exe`, argumentos `artisan schedule:run`, iniciar en la carpeta del proyecto, repetir cada 1 minuto.
- **Linux:** `* * * * * cd /ruta/del/proyecto && php artisan schedule:run >> /dev/null 2>&1`

Comprobar: `php artisan schedule:list`.

Con la factura electrónica activa, `fe:procesar` (cada minuto) envía a Hacienda los comprobantes, consulta su respuesta y, al aceptarse, se los envía por correo al cliente (configure `MAIL_*`; con `MAIL_MAILER=log` el correo solo queda en el registro). Si `schedule:run` no corre, los tiquetes se emiten y firman pero **no llegan a Hacienda**.

## 5b. Cobrar los planes con tarjeta (ONVO Pay)

La página comercial (`/`) vende los planes y cobra con ONVO. Para cobrar de verdad:

1. **Active la cuenta de ONVO**: en [dashboard.onvopay.com](https://dashboard.onvopay.com) complete el registro del comercio (datos de la empresa y cuenta bancaria donde ONVO deposita). Hasta que ONVO la apruebe solo hay llaves de prueba.
2. **Llaves en vivo**: en ONVO cambie a *modo en vivo* → **Desarrolladores → Llaves de API** y copie al `.env` del servidor:
   ```
   ONVO_SECRET_KEY=onvo_live_secret_key_…
   ONVO_PUBLIC_KEY=onvo_live_publishable_key_…
   ONVO_SIMULAR=false
   ```
   Las dos llaves tienen que ser del mismo modo; si se mezclan una de prueba y una en vivo, el sistema no ofrece el pago.
3. **Webhook** (también en modo en vivo): **Desarrolladores → Webhooks → Agregar webhook**, URL `https://SU-DOMINIO/contratar/webhook/onvo`, eventos `payment_intent.succeeded`, `payment_intent.failed` y `payment_intent.canceled`. Copie el secreto `whsec_…` en `ONVO_WEBHOOK_SECRET`.
4. **Quién vende**: `SISTEMA_MARCA_RAZON_SOCIAL`, `SISTEMA_MARCA_CEDULA` y `SISTEMA_MARCA_CORREO` (recibe el aviso de cada venta). Aparecen en `/condiciones-de-contratacion`; revise ese texto con un abogado (`resources/views/legal/contratacion.blade.php`).
5. **Correo real** (`MAIL_*`): el cliente recibe el comprobante del pago por correo.
6. `php artisan config:cache` y luego **`php artisan onvo:verificar`**: revisa llaves, modo, webhook, HTTPS, correo y que ONVO acepte la llave. Debe terminar en «Listo para cobrar de verdad».
7. Haga una compra real con una tarjeta propia (el plan más barato), confirme que llega el comprobante y devuélvala desde el panel de ONVO.

Si el cliente cierra el navegador después de pagar y el webhook no llega, `onvo:conciliar` (cada 5 minutos, con `schedule:run`) consulta el cobro en ONVO y confirma la contratación. Los planes **no se renuevan solos**: cada periodo es un pago aparte que el cliente hace desde «Mi plan».

## 5c. Plataforma multiempresa (varios restaurantes en el mismo servidor)

Cada restaurante que contrata un plan recibe **su propia base de datos** (`RestauranteDB_e2`, `RestauranteDB_e3`…, con su esquema `_seguridad` y su llave de cédulas). Ninguna empresa ve datos de otra. La base **central** (`DB_CENTRAL_DATABASE`, por defecto `RestauranteCentral`) guarda las empresas, su plan y vencimiento, a qué empresa pertenece cada correo y las contrataciones.

1. Una sola vez, con `DB_BACKUP_USERNAME` (root) configurado:
   ```
   php artisan empresas:preparar
   ```
   Crea la base central, registra la base actual (`DB_DATABASE`) como **empresa 1** (plan Premium, sin vencimiento), pasa las contrataciones a la central y escribe `MULTIEMPRESA=true` en el `.env`.
2. Desde ahí, **cada pago aprobado crea la empresa** (base, catálogos iniciales y la cuenta de administrador con el correo del contacto). La página de resultado del pago y el correo traen el enlace **«Crear mi contraseña»** (vence en 7 días). Al entrar por primera vez, el administrador escribe el nombre de su empresa. Si la creación falla, `onvo:conciliar` la reintenta cada 5 minutos.
3. **El plan manda**: los módulos que el plan no incluye (`config/planes.php` → `restricciones`) desaparecen del menú y responden 403; los empleados activos no pueden pasar de los incluidos por rol más los usuarios extra. **Control → Mi plan** muestra la vigencia y el uso, y permite renovar o cambiar de plan con tarjeta.
4. **Vencimiento**: 7 días antes aparece un aviso; vencido, siguen 7 días de gracia (`MULTIEMPRESA_DIAS_GRACIA`) y después la empresa queda **solo para consulta** hasta renovar.
5. Las tareas programadas (respaldos, depuración, Hacienda) corren en cada empresa con `empresas:ejecutar`. Para actualizar el esquema de todas: `php artisan empresas:ejecutar restaurante:actualizar`. Los respaldos de cada empresa van en una subcarpeta `e<id>` de `DB_BACKUP_PATH`.
6. **Consola de la plataforma** (`/plataforma`): para el equipo que administra todos los restaurantes (superadministradores, separados por completo de las cuentas de los restaurantes). Cree su cuenta con `php artisan plataforma:operador correo@dominio.com --nombre="Su nombre"` (pide la contraseña oculta; `--desactivar` la bloquea, salvo que sea el último operador activo). **La primera vez que entra configura la verificación en dos pasos** (código QR para Google o Microsoft Authenticator); después la pide en cada acceso. Si alguien pierde el teléfono: `--reiniciar-dos-pasos`. La sesión se cierra tras `MULTIEMPRESA_MINUTOS_CONSOLA` minutos sin uso (30 por defecto). Secciones: **Panel** (indicadores, alertas y gráficas con datos reales), **Restaurantes** (búsqueda, filtros, CSV; activar, desactivar, suspender, bloquear por horas, cerrar sesiones, cambiar plan con aviso de consecuencias, eliminación lógica que conserva la base y los pagos, restaurar), **Usuarios** (todas las cuentas del personal; editar datos y rol, activar, bloquear, cerrar sesión, enlace de contraseña, eliminar si no tiene historial), **Sesiones**, **Planes**, **Contrataciones**, **Auditoría** (solo lectura, con antes y después; la base impide modificarla) y **Operadores**. Tras actualizar, ejecute `php artisan empresas:preparar` para agregar las columnas y tablas nuevas de la base central.
7. **Empresa de demostración** para mostrar el sistema: `php artisan restaurante:demo --correo=demo@su-dominio.com --nombre="Restaurante Demo"`. Crea una empresa aparte (plan Premium, sin vencimiento) con menú y CABYS reales, inventario con recetas, mesas, una cuenta por rol (`demo+mesero@…`, `demo+cocina@…`, `demo+caja@…`) y un año de operación (pedidos, cocina, facturas, pagos, turnos, clientes, alertas de stock y bitácora). La contraseña de esas cuentas se muestra una sola vez. Nunca toca la base principal ni la de un cliente: se niega si la empresa ya tiene productos o pedidos. No inventa comprobantes de Hacienda.
8. **Contratación sin pago en línea**: con `ONVO_ACTIVO=false` (por ejemplo, mientras ONVO aprueba la cuenta) la ventana de planes no ofrece la tarjeta y envía por WhatsApp (`SISTEMA_MARCA_WHATSAPP`) o correo el plan, la forma de pago, los usuarios extra y el total. La empresa se crea luego desde la consola (**Restaurantes → Crear**).

## 6. Primer día

1. Entre como administrador: el sistema le pedirá activar la **verificación en dos pasos** (escanee el QR con Google/Microsoft Authenticator y guarde los 8 códigos de respaldo impresos o en un gestor de contraseñas).
2. **Control → Empresa**: razón social, cédula jurídica, dirección, teléfono, logo, tasas de IVA y servicio, responsable de datos personales.
3. **Personal → Empleados**: cree las cuentas reales (contraseñas de 12+ caracteres).
4. **Menú**: productos, recetas e insumos; reemplace las fotos de ejemplo por fotos propias.
5. **Control → Facturación electrónica** (si el restaurante factura electrónicamente):
   - En **Empresa** complete cédula, razón social, código de actividad económica de 6 dígitos, provincia/cantón/distrito, dirección y correo.
   - En **Productos** agregue el código CABYS (13 dígitos) de cada producto. Con la emisión activa, la caja no cobra productos sin CABYS.
   - Cargue la llave criptográfica (.p12) y su PIN, y el usuario y la contraseña del API del ATV. Pruebe la conexión.
   - Empiece en **Pruebas (sandbox)**: haga un cobro y confirme en **Ventas → Comprobantes electrónicos** que quede «Aceptado». Después cambie a **Producción** con las credenciales de producción.
6. Genere un respaldo manual y verifique que llegó a la copia externa.
7. Revise `/privacidad` y `/terminos` con un abogado y ajústelos (`resources/views/legal/`).

## 7. Actualizar a una versión nueva

```bash
php artisan down
git pull                     # o copie los archivos nuevos
composer install --no-dev --optimize-autoloader
php artisan restaurante:respaldar
php artisan restaurante:actualizar
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

## 8. Lista de verificación

- [ ] `APP_ENV=production` y `APP_DEBUG=false`
- [ ] HTTPS activo y `SESSION_SECURE_COOKIE=true`
- [ ] La aplicación se conecta con `restaurante_app`, no con `root`
- [ ] `DB_IMPERSONAR_ROLES=true`
- [ ] MySQL escucha solo en `127.0.0.1` (o en la red interna)
- [ ] `schedule:run` corre cada minuto y hay un respaldo de hoy en la copia externa
- [ ] Si se venden planes: `php artisan onvo:verificar` termina en «Listo para cobrar de verdad»
- [ ] Llave de cifrado exportada (`php artisan restaurante:respaldar --llave`) y guardada aparte
- [ ] Cuentas de prueba desactivadas
- [ ] `APP_KEY` guardada aparte: si cambia, hay que volver a cargar la llave .p12 y la contraseña del ATV (están cifradas con ella)
- [ ] Con factura electrónica: ambiente en **Producción**, conexión probada y los comprobantes del día en «Aceptado»
- [ ] Datos de la empresa completos
- [ ] Textos legales revisados
- [ ] `SEGURIDAD_2FA_OBLIGATORIA=administradores` y todos los administradores con la 2FA activa
- [ ] La raíz del sitio es `public/` (comprobar que `https://…/.env` responde 404)
- [ ] Puerto 3306 cerrado en el firewall; solo 80/443 (y SSH/RDP restringido por IP)
- [ ] Contraseñas nuevas y únicas para `restaurante_app`, la cuenta de respaldos y el correo SMTP (nunca las del entorno de desarrollo)
- [ ] `composer audit` sin avisos

> **APP_KEY** cifra las sesiones, los secretos de la verificación en dos pasos y la llave de respaldos. Guárdela aparte: si se pierde o cambia, cada empleado debe volver a configurar su 2FA (un administrador la restablece desde **Empleados**).
