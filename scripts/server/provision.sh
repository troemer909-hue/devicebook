#!/usr/bin/env bash
# Richtet einen frischen Ubuntu/Debian-Server für DeviceBook ein. Idempotent, ohne Geheimnisse.
# ACHTUNG: nur für einen leeren Server ohne Verwaltungsoberfläche. Auf einem Plesk-Server NICHT ausführen (siehe docs/betrieb/deployment-plesk.md).
set -euo pipefail

DOMAIN=""; DEPLOY_USER="deploy"
while [ $# -gt 0 ]; do
  case "$1" in
    --domain) DOMAIN="$2"; shift 2;;
    --deploy-user) DEPLOY_USER="$2"; shift 2;;
    *) echo "Unbekannte Option: $1" >&2; exit 2;;
  esac
done
[ -n "$DOMAIN" ] || { echo "Aufruf: provision.sh --domain <host> [--deploy-user <name>]" >&2; exit 2; }
[ "$(id -u)" -eq 0 ] || { echo "Als root ausführen." >&2; exit 1; }

export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y nginx mariadb-server fail2ban ufw unattended-upgrades certbot python3-certbot-nginx \
  git unzip curl supervisor \
  php8.3-fpm php8.3-cli php8.3-curl php8.3-gd php8.3-intl php8.3-mbstring php8.3-mysql php8.3-xml php8.3-zip

# Deploy-Benutzer (Anmeldung nur per SSH-Schlüssel, Schlüssel manuell hinterlegen)
id "$DEPLOY_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos "" "$DEPLOY_USER"
mkdir -p "/var/www/devicebook/releases" "/var/www/devicebook/shared"
chown -R "$DEPLOY_USER":www-data /var/www/devicebook

# SSH härten
sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/; s/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
systemctl reload ssh || systemctl reload sshd

# Firewall
ufw allow OpenSSH; ufw allow 'Nginx Full'; ufw --force enable

# nginx
cat > /etc/nginx/sites-available/devicebook <<NGINX
server {
    listen 80;
    server_name ${DOMAIN};
    root /var/www/devicebook/current/public;
    index index.php;
    client_max_body_size 50M;
    add_header X-Content-Type-Options nosniff always;
    location / { try_files \$uri /index.php?\$query_string; }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
NGINX
ln -sf /etc/nginx/sites-available/devicebook /etc/nginx/sites-enabled/devicebook
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

# Queue-Worker (startet nach Neustart automatisch)
cat > /etc/systemd/system/devicebook-worker.service <<UNIT
[Unit]
Description=DeviceBook Queue Worker
After=network.target mariadb.service

[Service]
User=${DEPLOY_USER}
Group=www-data
Restart=always
ExecStart=/usr/bin/php /var/www/devicebook/current/artisan queue:work --sleep=3 --tries=3 --max-time=3600

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable devicebook-worker.service

# Scheduler
echo "* * * * * ${DEPLOY_USER} cd /var/www/devicebook/current && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/devicebook

# Sicherheitsupdates
dpkg-reconfigure -f noninteractive unattended-upgrades

echo "Fertig. Nächste Schritte: TLS mit 'certbot --nginx -d ${DOMAIN}', Datenbank und .env anlegen, Deployment (DB-002)."
