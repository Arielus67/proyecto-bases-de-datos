#!/usr/bin/env bash
# =============================================================================
# Deja la página comercial lista para Google en un servidor ya instalado con
# instalar-servidor.sh (y actualizado con actualizar.sh). Es seguro repetirlo.
#
#   1. .env: SEO_URL_CANONICA y, si se dan, GOOGLE_ANALYTICS_ID y
#      GOOGLE_SITE_VERIFICATION.
#   2. Nginx: compresión gzip y caché del navegador (si el sitio aún no las tiene).
#   3. www: certificado que cubre www.DOMINIO y redirección 301 al dominio sin www
#      (solo si el registro DNS de www ya apunta a este servidor).
#   4. Caché de Laravel y una revisión final de robots.txt, sitemap.xml y la canónica.
#
# Uso (como root):
#   sudo bash /var/www/restaurante/deploy/ubuntu/publicar-seo.sh --dominio arqentasystem.tech \
#        --correo admin@ejemplo.cr [--ga4 G-XXXXXXXXXX] [--verificacion CODIGO] [--sin-www]
#
# Opciones:
#   --dominio D        Dominio canónico, sin www (obligatorio)
#   --correo C         Correo para Let's Encrypt (obligatorio si se configura www)
#   --ga4 ID           ID de Google Analytics 4 (G-…) o de Google Tag Manager (GTM-…). Sin él no hay analítica ni aviso de cookies
#   --verificacion V   Código de la etiqueta HTML de Search Console (solo el valor de content="…")
#   --sin-www          No tocar www (ni certificado ni redirección)
# =============================================================================
set -Eeuo pipefail

DIR="/var/www/restaurante"
SITIO="/etc/nginx/sites-available/restaurante"
SITIO_WWW="/etc/nginx/sites-available/restaurante-www"
DOMINIO="" CORREO="" GA4="" VERIFICACION="" WWW=1 WWW_LISTO=0

paso() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
aviso() { printf '\033[1;33m[aviso]\033[0m %s\n' "$*"; }
falla() { printf '\033[1;31m[error]\033[0m %s\n' "$*" >&2; exit 1; }
trap 'falla "Se detuvo en la línea $LINENO. Corrija el problema y vuelva a ejecutarlo (es seguro repetirlo)."' ERR

while [ $# -gt 0 ]; do
    case "$1" in
        --dominio) DOMINIO="$2"; shift 2 ;;
        --correo) CORREO="$2"; shift 2 ;;
        --ga4) GA4="$2"; shift 2 ;;
        --verificacion) VERIFICACION="$2"; shift 2 ;;
        --sin-www) WWW=0; shift ;;
        -h|--help) sed -n '2,24p' "$0"; exit 0 ;;
        *) falla "Opción desconocida: $1 (use --help)" ;;
    esac
done

# ----------------------------------------------------------------------------- Comprobaciones
[ "$(id -u)" -eq 0 ] || falla "Ejecute el script como root (sudo bash $0 ...)."
[ -n "$DOMINIO" ] || falla "Falta --dominio (use --help)."
DOMINIO="${DOMINIO#www.}"
[[ "$DOMINIO" =~ ^[A-Za-z0-9.-]+\.[A-Za-z]{2,}$ ]] || falla "El dominio no es válido: $DOMINIO"
[ -z "$GA4" ] || [[ "$GA4" =~ ^(G|GTM)-[A-Z0-9]{4,20}$ ]] || falla "El ID debe ser de Google Analytics (G-XXXXXXXXXX) o de Tag Manager (GTM-XXXXXXX)."
[ -z "$VERIFICACION" ] || [[ "$VERIFICACION" =~ ^[A-Za-z0-9_-]{10,100}$ ]] || falla "El código de verificación no es válido: copie solo el valor de content=\"…\"."
if [ "$WWW" -eq 1 ]; then
    [[ "$CORREO" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]] || falla "Falta --correo (o es inválido) para el certificado de www. Use --sin-www para omitir www."
fi
[ -f "$DIR/.env" ] || falla "No existe $DIR/.env: instale primero con instalar-servidor.sh."
[ -f "$SITIO" ] || falla "No existe $SITIO: instale primero con instalar-servidor.sh."
# Un dominio mal escrito dejaría canónicas y sitemap apuntando a un sitio que no existe
getent ahosts "$DOMINIO" >/dev/null || falla "$DOMINIO no existe en el DNS. ¿Está bien escrito? No se cambió nada."
cd "$DIR"

# ----------------------------------------------------------------------------- .env
paso "Configurando el .env"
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
poner SEO_URL_CANONICA "https://$DOMINIO"
poner PAGINA_COMERCIAL "true"
[ -z "$GA4" ] || poner GOOGLE_ANALYTICS_ID "$GA4"
[ -z "$VERIFICACION" ] || poner GOOGLE_SITE_VERIFICATION "$VERIFICACION"
echo "  SEO_URL_CANONICA=https://$DOMINIO${GA4:+, GOOGLE_ANALYTICS_ID}${VERIFICACION:+, GOOGLE_SITE_VERIFICATION}"

# ----------------------------------------------------------------------------- Nginx: gzip y caché
paso "Compresión y caché del navegador en Nginx"
cp -p "$SITIO" "$SITIO.antes-seo"
if grep -q "gzip_types" "$SITIO"; then
    echo "  Ya estaban configuradas."
else
    BLOQUE="$(mktemp)"
    cat > "$BLOQUE" <<'NGINX'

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
        try_files $uri =404;
    }

    # Imágenes y fuentes: 30 días. CSS y JS: 1 hora y luego se revalida
    location ~* \.(?:jpg|jpeg|png|webp|avif|gif|ico|svg|woff2?|ttf)$ {
        expires 30d;
        access_log off;
        try_files $uri =404;
    }
    location ~* \.(?:css|js)$ {
        expires 1h;
        try_files $uri =404;
    }
NGINX
    # Se inserta después de la línea de robots.txt (dentro de cada bloque server del sitio)
    awk -v bloque="$BLOQUE" '
        { print }
        /location = \/robots\.txt/ { while ((getline linea < bloque) > 0) print linea; close(bloque) }
    ' "$SITIO.antes-seo" > "$SITIO"
    rm -f "$BLOQUE"
    grep -q "gzip_types" "$SITIO" || { cp -p "$SITIO.antes-seo" "$SITIO"; falla "No encontré dónde agregar la compresión en $SITIO (falta la línea de robots.txt)."; }
fi
if ! nginx -t 2>/dev/null; then
    cp -p "$SITIO.antes-seo" "$SITIO"
    nginx -t || true
    falla "La configuración nueva de Nginx no es válida; se restauró la anterior ($SITIO.antes-seo)."
fi
systemctl reload nginx
echo "  Listo (copia anterior: $SITIO.antes-seo)."

# ----------------------------------------------------------------------------- www → dominio sin www
if [ "$WWW" -eq 1 ]; then
    paso "Redirección de www.$DOMINIO a $DOMINIO"
    IP_PUBLICA="$(curl -fsS -4 --max-time 10 https://api.ipify.org || true)"
    IP_WWW="$(getent ahostsv4 "www.$DOMINIO" | awk 'NR==1{print $1}' || true)"
    YA="$(curl -sS --max-time 15 -o /dev/null -w '%{http_code} %{redirect_url}' "https://www.$DOMINIO/" 2>/dev/null || true)"
    if [[ "$YA" == "301 https://$DOMINIO/"* ]] && [ ! -f /etc/nginx/sites-enabled/restaurante-www ]; then
        echo "  www.$DOMINIO ya redirige a https://$DOMINIO (configurado fuera de este script); no se toca."
    elif [ -z "$IP_WWW" ]; then
        aviso "www.$DOMINIO no tiene registro DNS. Cree un registro A (o CNAME a $DOMINIO) y vuelva a ejecutar este script."
    elif [ -n "$IP_PUBLICA" ] && [ "$IP_WWW" != "$IP_PUBLICA" ]; then
        aviso "www.$DOMINIO apunta a $IP_WWW, pero este servidor es $IP_PUBLICA. Corrija el DNS y vuelva a ejecutar este script."
    else
        # Certificado con los dos nombres; certbot solo lo pide (no toca la configuración de Nginx)
        certbot certonly --nginx --cert-name "$DOMINIO" -d "$DOMINIO" -d "www.$DOMINIO" \
            --expand --non-interactive --agree-tos -m "$CORREO" --keep-until-expiring
        cat > "$SITIO_WWW" <<NGINX
# www.$DOMINIO → https://$DOMINIO (una sola versión del sitio para Google). Lo crea publicar-seo.sh.
server {
    listen 80;
    listen [::]:80;
    server_name www.$DOMINIO;
    location /.well-known/acme-challenge/ { root $DIR/public; }
    location / { return 301 https://$DOMINIO\$request_uri; }
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name www.$DOMINIO;
    server_tokens off;
    ssl_certificate /etc/letsencrypt/live/$DOMINIO/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/$DOMINIO/privkey.pem;
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;
    return 301 https://$DOMINIO\$request_uri;
}
NGINX
        ln -sf "$SITIO_WWW" /etc/nginx/sites-enabled/restaurante-www
        if ! nginx -t 2>/dev/null; then
            rm -f /etc/nginx/sites-enabled/restaurante-www
            nginx -t || true
            falla "La redirección de www no es válida; se quitó. Revise $SITIO_WWW."
        fi
        systemctl reload nginx
        WWW_LISTO=1
        echo "  Listo: www.$DOMINIO redirige a https://$DOMINIO."
    fi
fi

# ----------------------------------------------------------------------------- Laravel
paso "Actualizando la caché de Laravel"
sudo -u www-data php artisan config:cache --no-interaction >/dev/null
sudo -u www-data php artisan route:cache --no-interaction >/dev/null
sudo -u www-data php artisan view:cache --no-interaction >/dev/null

# ----------------------------------------------------------------------------- Revisión
paso "Revisión"
ERRORES=0
revisar() { if eval "$2"; then echo "  [OK]    $1"; else echo "  [FALLA] $1"; ERRORES=$((ERRORES + 1)); fi; }
URL="https://$DOMINIO"
INICIO="$(curl -fsS --max-time 15 "$URL/" || true)"
revisar "La página inicial responde" '[ -n "$INICIO" ]'
revisar "Canónica https://$DOMINIO/" 'grep -q "<link rel=\"canonical\" href=\"$URL/\">" <<< "$INICIO"'
revisar "robots.txt anuncia el sitemap" 'curl -fsS --max-time 15 "$URL/robots.txt" | grep -q "Sitemap: $URL/sitemap.xml"'
revisar "sitemap.xml responde con URL del dominio" 'curl -fsS --max-time 15 "$URL/sitemap.xml" | grep -q "<loc>$URL/</loc>"'
revisar "Compresión gzip activa" 'curl -fsS --max-time 15 -H "Accept-Encoding: gzip" -o /dev/null -D - "$URL/css/paginas/inicio.css" | grep -qi "content-encoding: gzip"'
revisar "El inicio de sesión no se indexa" 'curl -fsS --max-time 15 -o /dev/null -D - "$URL/login" | grep -qi "x-robots-tag: noindex"'
[ -z "$VERIFICACION" ] || revisar "Etiqueta de Search Console" 'grep -q "google-site-verification" <<< "$INICIO"'
[ -z "$GA4" ] || revisar "Google Analytics configurado" 'grep -q "analitica-ga4" <<< "$INICIO"'
if [ "$WWW_LISTO" -eq 1 ]; then
    revisar "www redirige al dominio sin www" 'curl -sS --max-time 15 -o /dev/null -w "%{http_code} %{redirect_url}" "https://www.$DOMINIO/blog" | grep -q "^301 $URL/blog"'
fi

echo
if [ "$ERRORES" -eq 0 ]; then
    echo "Todo listo. Siguiente paso: en Search Console, envíe $URL/sitemap.xml (instrucciones en docs/SEO_INFORME.md)."
else
    aviso "$ERRORES revisión(es) fallaron. Revise los mensajes de arriba."
    exit 1
fi
