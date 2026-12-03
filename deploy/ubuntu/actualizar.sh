#!/usr/bin/env bash
# =============================================================================
# Instala una versión nueva del sistema en un servidor preparado con
# instalar-servidor.sh. Respalda antes de tocar la base y deja el sistema en
# mantenimiento solo mientras dura la actualización.
#
# Uso:  sudo bash /var/www/restaurante/deploy/ubuntu/actualizar.sh [rama]
# =============================================================================
set -Eeuo pipefail

DIR="/var/www/restaurante"
RAMA="${1:-main}"

[ "$(id -u)" -eq 0 ] || { echo "Ejecute como root (sudo)."; exit 1; }
cd "$DIR"
PHPV="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"

en_mantenimiento=0
salir() {
    if [ "$en_mantenimiento" -eq 1 ]; then
        echo "La actualización falló: el sistema sigue en mantenimiento. Revise el error y luego:"
        echo "  sudo -u www-data php $DIR/artisan up"
    fi
}
trap salir EXIT

echo "==> Respaldo previo"
sudo -u www-data php artisan restaurante:respaldar

echo "==> Modo mantenimiento"
sudo -u www-data php artisan down --retry=60
en_mantenimiento=1

echo "==> Código nuevo ($RAMA)"
git fetch -q origin "$RAMA"
git reset -q --hard "origin/$RAMA"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "==> Base de datos"
php artisan restaurante:actualizar --no-interaction
# Cada restaurante contratado tiene su propia base: también hay que actualizarla
# (sin multiempresa, este comando solo vuelve a revisar la base principal)
php artisan empresas:ejecutar restaurante:actualizar --no-interaction
# Cada restaurante entra a MySQL con su propio usuario, que solo ve su base (crea los que falten)
php artisan empresas:usuarios-bd --no-interaction

echo "==> Permisos y cachés"
chown -R root:www-data "$DIR"
for d in storage bootstrap/cache public/img; do chown -R www-data:www-data "$DIR/$d"; done
chown root:www-data .env && chmod 640 .env
sudo -u www-data php artisan config:cache >/dev/null
sudo -u www-data php artisan route:cache >/dev/null
sudo -u www-data php artisan view:cache >/dev/null
systemctl reload "php$PHPV-fpm"

sudo -u www-data php artisan up
en_mantenimiento=0
echo "Actualización completa: $(git log --oneline -1)"
