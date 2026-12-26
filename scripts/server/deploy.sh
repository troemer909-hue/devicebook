#!/usr/bin/env bash
# Deployment von DeviceBook auf den Server (DB-002): neue Version in ein eigenes Release-Verzeichnis bauen,
# Migrationen ausführen, per Symlink umschalten, bei Fehlschlag automatisch zurück auf die vorige Version.
# Als Deploy-Benutzer auf dem Server ausführen. Enthält keine Zugangsdaten; die .env liegt in shared/.env.
#
#   scripts/server/deploy.sh <git-ref>        z. B. ein Tag (v1.0.0) oder ein Commit; Standard: main
#   scripts/server/deploy.sh --rollback       auf das vorherige Release zurückschalten (ohne Datenbank-Rückbau)
set -euo pipefail

BASE="${DEVICEBOOK_BASE:-/var/www/devicebook}"
REPO="${DEVICEBOOK_REPO:-https://github.com/troemer909-hue/devicebook.git}"
KEEP="${DEVICEBOOK_KEEP_RELEASES:-5}"
HEALTH_URL="${DEVICEBOOK_HEALTH_URL:-http://127.0.0.1/up}"
HOST_HEADER="${DEVICEBOOK_HOST:-devicebook.eastcon-aesthetic.de}"

current_target() { readlink -f "$BASE/current" 2>/dev/null || true; }
healthy() { curl -fsS -m 10 -H "Host: $HOST_HEADER" "$HEALTH_URL" >/dev/null; }
reload_services() { sudo systemctl reload php8.3-fpm; sudo systemctl restart devicebook-worker; }

if [ "${1:-}" = "--rollback" ]; then
  PREV="$(ls -1dt "$BASE"/releases/*/ | sed -n 2p | sed 's#/$##')"
  [ -n "$PREV" ] || { echo "Kein vorheriges Release vorhanden." >&2; exit 1; }
  ln -sfn "$PREV" "$BASE/current"; reload_services
  echo "Zurückgeschaltet auf $PREV (Datenbank unverändert; bei Migrationen siehe docs/betrieb/deployment.md)."
  exit 0
fi

REF="${1:-main}"
[ -f "$BASE/shared/.env" ] || { echo "Fehlt: $BASE/shared/.env (siehe docs/betrieb/deployment.md)" >&2; exit 2; }
STAMP="$(date -u +%Y%m%d%H%M%S)"
REL="$BASE/releases/$STAMP"
PREVIOUS="$(current_target)"

echo "== Quellcode holen ($REF)"
git clone --quiet "$REPO" "$REL"
git -C "$REL" checkout --quiet "$REF"
COMMIT="$(git -C "$REL" rev-parse --short HEAD)"
rm -rf "$REL/.git"

echo "== Abhängigkeiten und Oberfläche bauen"
cd "$REL"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci --no-audit --no-fund
npm run build
rm -rf node_modules

echo "== Gemeinsame Daten verknüpfen"
rm -rf "$REL/storage"
ln -sfn "$BASE/shared/storage" "$REL/storage"
ln -sfn "$BASE/shared/.env" "$REL/.env"
mkdir -p "$BASE/shared/storage"/{app,framework/cache,framework/sessions,framework/views,logs}

echo "== Wartungsmodus, Migration, Caches"
[ -n "$PREVIOUS" ] && php "$PREVIOUS/artisan" down --retry=30 || true
php artisan migrate --force
php artisan permissions:sync
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "== Umschalten"
ln -sfn "$REL" "$BASE/current"
reload_services
[ -n "$PREVIOUS" ] && php artisan up || true

echo "== Prüfung"
sleep 3
if healthy; then
  echo "Release $STAMP ($COMMIT) ist aktiv."
  php artisan monitor:check || echo "Hinweis: monitor:check meldet Alarme (beim ersten Deployment normal, bis Cron und Worker laufen)."
else
  echo "Prüfung fehlgeschlagen – schalte zurück." >&2
  if [ -n "$PREVIOUS" ]; then
    ln -sfn "$PREVIOUS" "$BASE/current"; reload_services; php "$PREVIOUS/artisan" up || true
    echo "Zurückgeschaltet auf $PREVIOUS. Fehlerursache: $BASE/shared/storage/logs" >&2
  fi
  exit 1
fi

echo "== Alte Releases entfernen (behalte $KEEP)"
ls -1dt "$BASE"/releases/*/ | tail -n +"$((KEEP + 1))" | xargs -r rm -rf
