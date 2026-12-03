#!/usr/bin/env bash
# =============================================================================
# Instalador del sistema de restaurante en un servidor Ubuntu Server 26.04 o 24.04 LTS
#
# Deja el servidor listo y asegurado de punta a punta:
#   PHP (8.6 si está disponible, si no 8.5) + PHP-FPM, MySQL 8.4 solo en
#   127.0.0.1, Nginx con la raíz en public/, HTTPS con Let's Encrypt, firewall
#   (solo 22/80/443), fail2ban, actualizaciones de seguridad automáticas,
#   tarea programada (respaldos y depuración), permisos mínimos y la base
#   instalada con contraseñas aleatorias.
#
# Uso (como root, en un servidor recién creado):
#   curl -fsSLO https://raw.githubusercontent.com/Arielus67/proyecto-bases-de-datos/main/deploy/ubuntu/instalar-servidor.sh
#   sudo bash instalar-servidor.sh --dominio caja.mirestaurante.cr --correo admin@mirestaurante.cr \
#        --empresa "Mi Restaurante" --nombre Ana --apellido Mora
#
# Opciones:
#   --dominio D      Dominio que ya apunta (registro A) a la IP de este servidor   (obligatorio)
#   --correo C       Correo del administrador del sistema y para Let's Encrypt     (obligatorio)
#   --empresa E      Nombre comercial del restaurante                              (obligatorio)
#   --nombre N       Nombre del administrador     (por defecto: Administrador)
#   --apellido A     Apellido del administrador   (por defecto: General)
#   --ssh-ip IP      Solo esta IP podrá entrar por SSH (recomendado: su IP fija)
#   --rama R         Rama de git a instalar (por defecto: main)
#   --repo URL       Repositorio (por defecto: el de GitHub del proyecto)
#   --sin-https      No pide certificado (solo para pruebas con la IP, sin dominio)
#
# La contraseña del administrador se pide en pantalla (o en la variable de
# entorno INSTALAR_CONTRASENA); nunca va en la línea de comandos.
# =============================================================================
set -Eeuo pipefail

REPO="https://github.com/Arielus67/proyecto-bases-de-datos.git"
RAMA="main"
DIR="/var/www/restaurante"
RESPALDOS="/var/backups/restaurante"
CREDENCIALES="/root/restaurante-credenciales.txt"
DOMINIO="" CORREO="" EMPRESA="" NOMBRE="Administrador" APELLIDO="General" SSH_IP="" HTTPS=1

paso() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
aviso() { printf '\033[1;33m[aviso]\033[0m %s\n' "$*"; }
falla() { printf '\033[1;31m[error]\033[0m %s\n' "$*" >&2; exit 1; }
trap 'falla "Se detuvo en la línea $LINENO. Corrija el problema y vuelva a ejecutar el script (es seguro repetirlo)."' ERR

while [ $# -gt 0 ]; do
    case "$1" in
        --dominio) DOMINIO="$2"; shift 2 ;;
        --correo) CORREO="$2"; shift 2 ;;
        --empresa) EMPRESA="$2"; shift 2 ;;
        --nombre) NOMBRE="$2"; shift 2 ;;
        --apellido) APELLIDO="$2"; shift 2 ;;
        --ssh-ip) SSH_IP="$2"; shift 2 ;;
        --rama) RAMA="$2"; shift 2 ;;
        --repo) REPO="$2"; shift 2 ;;
        --sin-https) HTTPS=0; shift ;;
        -h|--help) sed -n '2,32p' "$0"; exit 0 ;;
        *) falla "Opción desconocida: $1 (use --help)" ;;
    esac
done

# ----------------------------------------------------------------------------- Comprobaciones
[ "$(id -u)" -eq 0 ] || falla "Ejecute el script como root (sudo bash $0 ...)."
[ -n "$DOMINIO" ] && [ -n "$CORREO" ] && [ -n "$EMPRESA" ] || falla "Faltan --dominio, --correo o --empresa (use --help)."
[[ "$DOMINIO" =~ ^[A-Za-z0-9.-]+$ ]] || falla "El dominio no es válido: $DOMINIO"
[[ "$CORREO" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]] || falla "El correo no es válido: $CORREO"
. /etc/os-release
if [ "${ID:-}" != "ubuntu" ] || { [ "${VERSION_ID:-}" != "26.04" ] && [ "${VERSION_ID:-}" != "24.04" ]; }; then
    aviso "Hecho para Ubuntu 26.04 o 24.04 LTS; este servidor es ${PRETTY_NAME:-desconocido}."
    read -r -p "¿Continuar de todos modos? [s/N] " r; [[ "$r" =~ ^[sS]$ ]] || exit 1
fi

CONTRASENA="${INSTALAR_CONTRASENA:-}"
if [ -z "$CONTRASENA" ]; then
    read -r -s -p "Contraseña del administrador del sistema (12+ caracteres, mayúsculas, minúsculas y números): " CONTRASENA; echo
    read -r -s -p "Repita la contraseña: " REPETIDA; echo
    [ "$CONTRASENA" = "$REPETIDA" ] || falla "Las contraseñas no coinciden."
fi
[ ${#CONTRASENA} -ge 12 ] && [[ "$CONTRASENA" =~ [A-Z] ]] && [[ "$CONTRASENA" =~ [a-z] ]] && [[ "$CONTRASENA" =~ [0-9] ]] \
    || falla "La contraseña debe tener 12+ caracteres con mayúsculas, minúsculas y números."

# En una subshell sin pipefail: head cierra la tubería al terminar y tr sale por SIGPIPE (141),
# que con pipefail haría fallar el script aunque la clave se generó bien.
aleatoria() ( set +o pipefail; tr -dc 'A-Za-z0-9' < /dev/urandom | head -c "${1:-32}" )

if [ "$HTTPS" -eq 1 ]; then
    IP_PUBLICA="$(curl -fsS -4 --max-time 10 https://api.ipify.org || true)"
    IP_DOMINIO="$(getent ahostsv4 "$DOMINIO" | awk 'NR==1{print $1}' || true)"
    if [ -n "$IP_PUBLICA" ] && [ "$IP_PUBLICA" != "$IP_DOMINIO" ]; then
        aviso "$DOMINIO apunta a '${IP_DOMINIO:-nada}', pero este servidor es $IP_PUBLICA. El certificado HTTPS fallará hasta que el DNS apunte aquí."
        read -r -p "¿Continuar? [s/N] " r; [[ "$r" =~ ^[sS]$ ]] || exit 1
    fi
fi

export DEBIAN_FRONTEND=noninteractive

# ----------------------------------------------------------------------------- Paquetes base
paso "Actualizando el sistema e instalando paquetes base"
apt-get update -q
apt-get -y -q upgrade
apt-get -y -q install ca-certificates curl gnupg git unzip software-properties-common ufw fail2ban \
    unattended-upgrades nginx certbot python3-certbot-nginx

# ----------------------------------------------------------------------------- PHP
paso "Instalando PHP"
add-apt-repository -y ppa:ondrej/php >/dev/null 2>&1 || aviso "No se pudo agregar el repositorio de PHP de Ondřej Surý; se usa el PHP de Ubuntu."
apt-get update -q
PHPV=""
for v in 8.6 8.5; do
    if apt-cache show "php$v-fpm" >/dev/null 2>&1; then PHPV="$v"; break; fi
done
[ -n "$PHPV" ] || falla "No hay PHP 8.5 ni 8.6 disponible en los repositorios."
apt-get -y -q install "php$PHPV-fpm" "php$PHPV-cli" "php$PHPV-mysql" "php$PHPV-mbstring" "php$PHPV-gd" \
    "php$PHPV-intl" "php$PHPV-zip" "php$PHPV-curl" "php$PHPV-xml" "php$PHPV-bcmath"
echo "    PHP $PHPV instalado"

cat > "/etc/php/$PHPV/fpm/conf.d/99-restaurante.ini" <<EOF
; Ajustes de producción del sistema de restaurante
expose_php = Off
display_errors = Off
log_errors = On
memory_limit = 256M
upload_max_filesize = 20M
post_max_size = 25M
max_execution_time = 120
date.timezone = America/Costa_Rica
opcache.enable = 1
opcache.memory_consumption = 128
opcache.max_accelerated_files = 20000
EOF
cp "/etc/php/$PHPV/fpm/conf.d/99-restaurante.ini" "/etc/php/$PHPV/cli/conf.d/99-restaurante.ini"
sed -i 's/^display_errors = Off/display_errors = On/' "/etc/php/$PHPV/cli/conf.d/99-restaurante.ini"
systemctl restart "php$PHPV-fpm"

# ----------------------------------------------------------------------------- Composer
if ! command -v composer >/dev/null 2>&1; then
    paso "Instalando Composer (con verificación de firma)"
    FIRMA="$(curl -fsS https://composer.github.io/installer.sig)"
    curl -fsS -o /tmp/composer-setup.php https://getcomposer.org/installer
    [ "$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")" = "$FIRMA" ] || falla "La firma del instalador de Composer no coincide."
    php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi

# ----------------------------------------------------------------------------- MySQL
paso "Instalando y asegurando MySQL"
# Ubuntu 24.04 trae MySQL 8.0 (sin soporte desde abril de 2026): si el sistema no ofrece 8.4,
# se usa el repositorio oficial de MySQL (8.4 LTS), verificado con su llave de firma.
CANDIDATA="$(apt-cache policy mysql-server | awk '/Candidate:/{print $2}')"
if ! command -v mysqld >/dev/null 2>&1 && ! dpkg --compare-versions "${CANDIDATA%%-*}" ge 8.4 2>/dev/null; then
    aviso "Este Ubuntu ofrece MySQL ${CANDIDATA:-ninguno}; se instala MySQL 8.4 LTS desde repo.mysql.com."
    curl -fsSL https://repo.mysql.com/RPM-GPG-KEY-mysql-2023 | gpg --dearmor --yes -o /usr/share/keyrings/mysql.gpg
    echo "deb [signed-by=/usr/share/keyrings/mysql.gpg] http://repo.mysql.com/apt/ubuntu ${VERSION_CODENAME} mysql-8.4-lts" \
        > /etc/apt/sources.list.d/mysql.list
    apt-get update -q
fi
# Sin contraseña para root: queda con auth_socket (solo «sudo mysql» desde este servidor)
echo "mysql-community-server mysql-community-server/root-pass password" | debconf-set-selections
echo "mysql-community-server mysql-community-server/re-root-pass password" | debconf-set-selections
apt-get -y -q install mysql-server mysql-client
VERSION_MYSQL="$(mysql --version | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' | head -1)"
dpkg --compare-versions "$VERSION_MYSQL" ge 8.4 || falla "Se necesita MySQL 8.4 o superior; hay $VERSION_MYSQL."

cat > /etc/mysql/mysql.conf.d/zz-restaurante.cnf <<'EOF'
# Sistema de restaurante: MySQL solo escucha en este equipo
[mysqld]
bind-address = 127.0.0.1
mysqlx-bind-address = 127.0.0.1
local_infile = 0
EOF
systemctl restart mysql

# root sigue con auth_socket (solo «sudo mysql» desde este servidor). El sistema usa
# restaurante_admin (instalación y respaldos) y restaurante_app (la aplicación).
mysql <<'SQL'
DELETE FROM mysql.user WHERE User = '';
DROP DATABASE IF EXISTS test;
DELETE FROM mysql.db WHERE Db = 'test' OR Db = 'test\\_%';
FLUSH PRIVILEGES;
SQL

if [ -f "$DIR/.env" ] && grep -q '^DB_BACKUP_USERNAME=restaurante_admin' "$DIR/.env"; then
    CLAVE_ADMIN_BD="$(grep '^DB_BACKUP_PASSWORD=' "$DIR/.env" | cut -d= -f2- | tr -d '"')"
else
    CLAVE_ADMIN_BD="$(aleatoria 32)"
fi
mysql <<SQL
CREATE USER IF NOT EXISTS 'restaurante_admin'@'localhost' IDENTIFIED BY '$CLAVE_ADMIN_BD';
ALTER USER 'restaurante_admin'@'localhost' IDENTIFIED BY '$CLAVE_ADMIN_BD';
GRANT ALL PRIVILEGES ON *.* TO 'restaurante_admin'@'localhost' WITH GRANT OPTION;
FLUSH PRIVILEGES;
SQL

# ----------------------------------------------------------------------------- Código
paso "Descargando el sistema ($RAMA)"
if [ -d "$DIR/.git" ]; then
    git -C "$DIR" fetch -q origin "$RAMA"
    git -C "$DIR" checkout -q "$RAMA"
    git -C "$DIR" reset -q --hard "origin/$RAMA"
else
    git clone -q --branch "$RAMA" "$REPO" "$DIR"
fi
git config --global --add safe.directory "$DIR"
cd "$DIR"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress

# ----------------------------------------------------------------------------- .env
paso "Configurando el entorno (.env)"
ENV_NUEVO=0
if [ ! -f .env ]; then cp .env.production.example .env; ENV_NUEVO=1; fi

poner() { # poner CLAVE valor  (reemplaza o agrega la línea, entre comillas)
    php -r '
        [$f, $k, $v] = [$argv[1], $argv[2], $argv[3]];
        $c = file_get_contents($f);
        $linea = $k . "=\"" . addcslashes($v, "\"\\$") . "\"";
        $patron = "/^" . preg_quote($k, "/") . "=.*$/m";
        $c = preg_match($patron, $c)
            ? preg_replace_callback($patron, fn () => $linea, $c, 1)
            : rtrim($c) . PHP_EOL . $linea . PHP_EOL;
        file_put_contents($f, $c);' .env "$1" "$2"
}

ESQUEMA=$([ "$HTTPS" -eq 1 ] && echo https || echo http)
poner APP_NAME "$EMPRESA"
poner APP_URL "$ESQUEMA://$DOMINIO"
poner FORZAR_HTTPS "$([ "$HTTPS" -eq 1 ] && echo true || echo false)"
poner SESSION_SECURE_COOKIE "$([ "$HTTPS" -eq 1 ] && echo true || echo false)"
poner DB_BACKUP_USERNAME restaurante_admin
poner DB_BACKUP_PASSWORD "$CLAVE_ADMIN_BD"
poner DB_BACKUP_PATH "$RESPALDOS/"
poner MYSQL_BIN_PATH /usr/bin
poner MAIL_FROM_ADDRESS "no-responder@$DOMINIO"
poner SEGURIDAD_2FA_OBLIGATORIA administradores
if [ "$ENV_NUEVO" -eq 1 ] || ! grep -qE '^DB_BACKUP_FRASE=.+' .env; then
    poner DB_BACKUP_FRASE "$(aleatoria 48)"
fi
grep -qE '^APP_KEY=.+' .env || php artisan key:generate --force --no-interaction

mkdir -p "$RESPALDOS"
chown www-data:www-data "$RESPALDOS"
chmod 750 "$RESPALDOS"

# ----------------------------------------------------------------------------- Base de datos
paso "Instalando la base de datos"
if mysql -N -e "SHOW DATABASES LIKE 'RestauranteDB'" | grep -q .; then
    echo "    La base ya existe: se aplican solo las actualizaciones pendientes"
    php artisan restaurante:actualizar --no-interaction
else
    INSTALAR_CONTRASENA="$CONTRASENA" php artisan restaurante:instalar --empresa="$EMPRESA" --correo="$CORREO" \
        --nombre="$NOMBRE" --apellido="$APELLIDO" --no-interaction
fi
unset CONTRASENA REPETIDA INSTALAR_CONTRASENA

# ----------------------------------------------------------------------------- Permisos
paso "Aplicando permisos mínimos"
chown -R root:www-data "$DIR"
find "$DIR" -path "$DIR/vendor" -prune -o -type d -exec chmod 750 {} +
find "$DIR" -path "$DIR/vendor" -prune -o -type f -exec chmod 640 {} +
chmod -R u=rwX,g=rX,o= "$DIR/vendor"
chmod 750 "$DIR/artisan"
# Lo único que el servidor web puede escribir: almacenamiento, caché y fotos/logos subidos
for d in storage bootstrap/cache public/img; do
    chown -R www-data:www-data "$DIR/$d"
    chmod -R u=rwX,g=rX,o= "$DIR/$d"
done
chown root:www-data "$DIR/.env"
chmod 640 "$DIR/.env"

sudo -u www-data php artisan config:cache --no-interaction >/dev/null
sudo -u www-data php artisan route:cache --no-interaction >/dev/null
sudo -u www-data php artisan view:cache --no-interaction >/dev/null

# ----------------------------------------------------------------------------- Nginx
paso "Configurando Nginx"
cat > /etc/nginx/sites-available/restaurante <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMINIO;

    root $DIR/public;
    index index.php;
    charset utf-8;
    server_tokens off;
    client_max_body_size 25M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; try_files \$uri /index.php?\$query_string; }

    # Compresión de texto (HTML, CSS, JS, SVG, XML del sitemap): menos bytes, carga más rápida
    gzip on;
    gzip_vary on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_proxied any;
    gzip_types text/plain text/css text/xml application/xml application/javascript application/json image/svg+xml font/ttf;

    # El service worker nunca se guarda en caché (si no, las actualizaciones tardan en llegar)
    location = /sw.js {
        add_header Cache-Control "no-cache";
        try_files \$uri =404;
    }

    # Imágenes y fuentes cambian poco: 30 días. CSS y JS: 1 hora y luego se revalida
    # (no todas las vistas del panel versionan sus archivos con ?v=).
    location ~* \.(?:jpg|jpeg|png|webp|avif|gif|ico|svg|woff2?|ttf)\$ {
        expires 30d;
        access_log off;
        try_files \$uri =404;
    }
    location ~* \.(?:css|js)\$ {
        expires 1h;
        try_files \$uri =404;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php$PHPV-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
    }

    # Archivos ocultos (.env, .git…) nunca se sirven
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
ln -sf /etc/nginx/sites-available/restaurante /etc/nginx/sites-enabled/restaurante
rm -f /etc/nginx/sites-enabled/default
sed -i 's/^\s*#\s*server_tokens off;/\tserver_tokens off;/' /etc/nginx/nginx.conf
nginx -t
systemctl reload nginx

# ----------------------------------------------------------------------------- Firewall
paso "Configurando el firewall (solo SSH, HTTP y HTTPS)"
ufw default deny incoming >/dev/null
ufw default allow outgoing >/dev/null
if [ -n "$SSH_IP" ]; then
    ufw allow from "$SSH_IP" to any port 22 proto tcp >/dev/null
else
    ufw limit OpenSSH >/dev/null
    aviso "SSH queda abierto a cualquier IP (con límite de intentos). Use --ssh-ip para restringirlo."
fi
ufw allow 'Nginx Full' >/dev/null
ufw --force enable >/dev/null
systemctl enable --now fail2ban >/dev/null

# ----------------------------------------------------------------------------- HTTPS
if [ "$HTTPS" -eq 1 ]; then
    paso "Solicitando el certificado HTTPS (Let's Encrypt)"
    certbot --nginx -d "$DOMINIO" --non-interactive --agree-tos -m "$CORREO" --redirect
    systemctl enable --now certbot.timer >/dev/null 2>&1 || true
fi

# ----------------------------------------------------------------------------- Tareas y actualizaciones
paso "Programando tareas y actualizaciones de seguridad"
cat > /etc/cron.d/restaurante <<EOF
# Respaldos automáticos y depuración diaria del sistema de restaurante
* * * * * www-data cd $DIR && php artisan schedule:run >> /dev/null 2>&1
EOF
chmod 644 /etc/cron.d/restaurante

cat > /etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF

# ----------------------------------------------------------------------------- Comprobaciones finales
paso "Comprobando la instalación"
URL="$ESQUEMA://$DOMINIO"
[ "$HTTPS" -eq 1 ] || URL="http://127.0.0.1"
CABECERA_HOST=$([ "$HTTPS" -eq 1 ] && echo "" || echo "-H Host:$DOMINIO")
codigo() { curl -s -o /dev/null -w '%{http_code}' $CABECERA_HOST "$URL$1"; }
ERRORES=0
revisar() { if eval "$2"; then echo "  [OK]    $1"; else echo "  [FALLA] $1"; ERRORES=$((ERRORES + 1)); fi; }
revisar "La página de inicio de sesión responde 200"   '[ "$(codigo /login)" = 200 ]'
revisar ".env no se puede descargar"                 '[ "$(codigo /.env)" != 200 ]'
revisar ".git no se puede descargar"                 '[ "$(codigo /.git/config)" != 200 ]'
revisar "MySQL solo escucha en 127.0.0.1"            '! ss -ltn | grep -E ":3306\s" | grep -vq "127.0.0.1"'
revisar "Respaldo de prueba como www-data"           'sudo -u www-data php artisan restaurante:respaldar >/dev/null 2>&1'
revisar "Firewall activo"                            'ufw status | grep -q "Status: active"'
revisar "Sin vulnerabilidades conocidas (composer)"  'COMPOSER_ALLOW_SUPERUSER=1 composer audit --no-interaction >/dev/null 2>&1'

umask 077
cat > "$CREDENCIALES" <<EOF
Sistema de restaurante — datos de acceso del servidor ($(date '+%Y-%m-%d %H:%M'))
Guárdelos en un gestor de contraseñas y luego BORRE este archivo: rm $CREDENCIALES

Sitio:                 $ESQUEMA://$DOMINIO
Administrador:         $CORREO  (la contraseña que usted escribió)
MySQL administración:  restaurante_admin / $CLAVE_ADMIN_BD
MySQL aplicación:      restaurante_app (contraseña aleatoria en $DIR/.env)
MySQL root:            sin contraseña; solo «sudo mysql» desde este servidor
Frase de respaldos:    $(grep '^DB_BACKUP_FRASE=' "$DIR/.env" | cut -d= -f2- | tr -d '"')
APP_KEY:               $(grep '^APP_KEY=' "$DIR/.env" | cut -d= -f2- | tr -d '"')
  (sin APP_KEY no se pueden leer las sesiones, la 2FA ni las cédulas cifradas)
EOF

echo
if [ "$ERRORES" -eq 0 ]; then
    printf '\033[1;32mInstalación completa y verificada.\033[0m\n'
else
    printf '\033[1;33mInstalación terminada con %d comprobación(es) fallida(s): revise los mensajes de arriba.\033[0m\n' "$ERRORES"
fi
cat <<EOF

Siguiente:
  1. Copie a su gestor de contraseñas los datos de $CREDENCIALES y bórrelo.
  2. Entre a $ESQUEMA://$DOMINIO con $CORREO: el sistema le pedirá activar la
     verificación en dos pasos (Google o Microsoft Authenticator).
  3. Complete Control → Empresa y cree las cuentas del personal.
  4. Configure el correo SMTP en $DIR/.env (MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD)
     y ejecute:  sudo -u www-data php $DIR/artisan config:cache
  5. Copia de respaldos FUERA del servidor: configure DB_BACKUP_COPIA_EXTERNA
     (p. ej. un disco o almacenamiento montado) y exporte la llave:
     sudo -u www-data php $DIR/artisan restaurante:respaldar --llave
Para instalar versiones nuevas: sudo bash $DIR/deploy/ubuntu/actualizar.sh
EOF
