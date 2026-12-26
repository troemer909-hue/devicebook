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
HOST_NAME="${DEVICEBOOK_HOST:-devicebook.eastcon-aesthetic.de}"
HEALTH_URL="${DEVICEBOOK_HEALTH_URL:-https://$HOST_NAME/up}"
# PHP-Programm für die Kommandozeile (bei Plesk z. B. /opt/plesk/php/8.3/bin/php) und Composer
PHP="${DEVICEBOOK_PHP:-php}"
# Composer immer mit demselben PHP wie die Anwendung ausführen. Plesk liefert "composer" als Shell-Wrapper (mit anderem PHP) – dann die phar-Datei direkt nehmen.
if [ -n "${DEVICEBOOK_COMPOSER:-}" ]; then
  COMPOSER="$DEVICEBOOK_COMPOSER"
elif [ -f /opt/psa/var/modules/composer/composer.phar ]; then
  COMPOSER="$PHP /opt/psa/var/modules/composer/composer.phar"
else
  COMPOSER_PATH="$(command -v composer || true)"
  if [ -n "$COMPOSER_PATH" ] && head -c 2 "$COMPOSER_PATH" | grep -q '^#!'; then COMPOSER="$COMPOSER_PATH"; else COMPOSER="$PHP $COMPOSER_PATH"; fi
fi
# Dienste nach dem Umschalten neu laden; leer lassen, wenn der Deploy-Benutzer das nicht darf (dann genügt queue:restart)
RELOAD_CMD="${DEVICEBOOK_RELOAD_CMD-sudo systemctl reload php8.3-fpm}"
WORKER_CMD="${DEVICEBOOK_WORKER_CMD-sudo systemctl restart devicebook-worker}"

current_target() { [ -e "$BASE/current" ] && readlink -f "$BASE/current" || true; }
healthy() { curl -fsSL -m 15 "$HEALTH_URL" >/dev/null; }
reload_services() {
  [ -z "$RELOAD_CMD" ] || $RELOAD_CMD
  [ -z "$WORKER_CMD" ] || $WORKER_CMD
  "$PHP" "$BASE/current/artisan" queue:restart || true   # laufende Worker beenden sich nach dem aktuellen Job und starten neu
}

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
$COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader
[ -f "$REL/vendor/autoload.php" ] || { echo "Composer hat vendor/ nicht angelegt – Abbruch." >&2; exit 1; }
npm ci --no-audit --no-fund
npm run build
rm -rf node_modules

echo "== Gemeinsame Daten verknüpfen"
rm -rf "$REL/storage"
ln -sfn "$BASE/shared/storage" "$REL/storage"
ln -sfn "$BASE/shared/.env" "$REL/.env"
mkdir -p "$BASE/shared/storage"/{app,framework/cache,framework/sessions,framework/views,logs}

echo "== Wartungsmodus, Migration, Caches"
[ -n "$PREVIOUS" ] && "$PHP" "$PREVIOUS/artisan" down --retry=30 || true
"$PHP" artisan migrate --force
"$PHP" artisan permissions:sync
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

echo "== Umschalten"
if [ -e "$BASE/current" ] && [ ! -L "$BASE/current" ]; then echo "$BASE/current ist ein echtes Verzeichnis, kein Symlink (z. B. von Plesk angelegt). Bitte entfernen und neu starten." >&2; exit 1; fi
ln -sfn "$REL" "$BASE/current"
reload_services
[ -n "$PREVIOUS" ] && "$PHP" artisan up || true

echo "== Prüfung"
sleep 3
if healthy; then
  echo "Release $STAMP ($COMMIT) ist aktiv."
  "$PHP" artisan monitor:check || echo "Hinweis: monitor:check meldet Alarme (beim ersten Deployment normal, bis Cron und Worker laufen)."
else
  echo "Prüfung fehlgeschlagen – schalte zurück." >&2
  if [ -n "$PREVIOUS" ]; then
    ln -sfn "$PREVIOUS" "$BASE/current"; reload_services; "$PHP" "$PREVIOUS/artisan" up || true
    echo "Zurückgeschaltet auf $PREVIOUS. Fehlerursache: $BASE/shared/storage/logs" >&2
  fi
  exit 1
fi

echo "== Alte Releases entfernen (behalte $KEEP)"
ls -1dt "$BASE"/releases/*/ | tail -n +"$((KEEP + 1))" | xargs -r rm -rf
