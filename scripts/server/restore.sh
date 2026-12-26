#!/usr/bin/env bash
# Wiederherstellung aus einer Sicherung (DB-106). Für den Test IMMER in eine leere Testdatenbank und ein leeres Verzeichnis,
# niemals über die Produktion. Aufruf:
#   scripts/server/restore.sh <sicherung.tar.enc> <ziel-datenbank> <ziel-verzeichnis-dateien>
# Pflicht-Umgebung: BACKUP_PASSPHRASE_FILE; DB-Zugang wie bei backup.sh aus .env (Benutzer braucht Rechte auf die Ziel-Datenbank).
# Das Skript misst die Dauer (RTO) und gibt das Alter der Sicherung aus (Beitrag zum RPO).
set -euo pipefail

BACKUP="${1:?Sicherungsdatei fehlt}"; TARGET_DB="${2:?Ziel-Datenbank fehlt}"; TARGET_FILES="${3:?Ziel-Verzeichnis fehlt}"
APP_DIR="${APP_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
: "${BACKUP_PASSPHRASE_FILE:?BACKUP_PASSPHRASE_FILE nicht gesetzt}"
env_get() { grep -E "^$1=" "$APP_DIR/.env" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_USER="$(env_get DB_USERNAME)"; DB_PASS="$(env_get DB_PASSWORD)"
[ "$TARGET_DB" != "$(env_get DB_DATABASE)" ] || { echo "Ziel-Datenbank ist die produktive Datenbank – Abbruch." >&2; exit 2; }
[ -z "$(ls -A "$TARGET_FILES" 2>/dev/null)" ] || { echo "Ziel-Verzeichnis ist nicht leer – Abbruch." >&2; exit 2; }

START=$(date +%s)
( cd "$(dirname "$BACKUP")" && sha256sum -c "$(basename "$BACKUP").sha256" )   # Unversehrtheit

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
openssl enc -d -aes-256-cbc -pbkdf2 -pass "file:$BACKUP_PASSPHRASE_FILE" -in "$BACKUP" -out "$WORK/payload.tar"
tar -C "$WORK" -xf "$WORK/payload.tar"

MYSQL_PWD="$DB_PASS" mysql -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USER" -e "CREATE DATABASE IF NOT EXISTS \`$TARGET_DB\` CHARACTER SET utf8mb4"
MYSQL_PWD="$DB_PASS" mysql -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USER" "$TARGET_DB" < "$WORK/database.sql"
mkdir -p "$TARGET_FILES"; tar -C "$TARGET_FILES" -xzf "$WORK/files.tar.gz"

END=$(date +%s)
AGE_H=$(( ( START - $(stat -c %Y "$BACKUP") ) / 3600 ))
echo "Wiederherstellung abgeschlossen. Dauer (RTO-Messwert): $((END - START)) s; Alter der Sicherung: ${AGE_H} h (RPO-Beitrag)."
echo "Weiter: php artisan restore:verify --connection=<Test-Verbindung> --files=$TARGET_FILES"
