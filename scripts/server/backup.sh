#!/usr/bin/env bash
# Sicherung von DeviceBook (DB-003/DB-106): Datenbank-Dump + Dateiablage, verschlüsselt, mit Prüfsumme.
# Zugangsdaten kommen ausschliesslich aus der .env der Anwendung bzw. aus der Umgebung; nichts davon steht in diesem Skript.
# Aufruf: scripts/server/backup.sh [Zielverzeichnis]   (z. B. per Cron nachts)
# Pflicht-Umgebung: BACKUP_PASSPHRASE_FILE (Datei mit der Passphrase, Rechte 600, ausserhalb des Repositories)
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
TARGET="${1:-${BACKUP_DIR:-$APP_DIR/storage/backups}}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

env_get() { grep -E "^$1=" "$APP_DIR/.env" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

: "${BACKUP_PASSPHRASE_FILE:?BACKUP_PASSPHRASE_FILE nicht gesetzt}"
[ -r "$BACKUP_PASSPHRASE_FILE" ] || { echo "Passphrase-Datei nicht lesbar" >&2; exit 2; }
mkdir -p "$TARGET"

DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_NAME="$(env_get DB_DATABASE)"
DB_USER="$(env_get DB_USERNAME)"; DB_PASS="$(env_get DB_PASSWORD)"

# 1. Datenbank (konsistenter Schnappschuss, Passwort nicht über die Kommandozeile)
MYSQL_PWD="$DB_PASS" mysqldump --single-transaction --routines --default-character-set=utf8mb4 \
  -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USER" "$DB_NAME" > "$WORK/database.sql"

# 2. Dateiablage (Dokumente, Berichte, Exporte)
tar -C "$APP_DIR/storage/app" -czf "$WORK/files.tar.gz" .

# 3. Paket schnüren, verschlüsseln, Prüfsumme
tar -C "$WORK" -cf "$WORK/payload.tar" database.sql files.tar.gz
OUT="$TARGET/devicebook-$STAMP.tar.enc"
openssl enc -aes-256-cbc -pbkdf2 -salt -pass "file:$BACKUP_PASSPHRASE_FILE" -in "$WORK/payload.tar" -out "$OUT"
( cd "$TARGET" && sha256sum "$(basename "$OUT")" > "$(basename "$OUT").sha256" )
echo "Sicherung: $OUT"

# 4. Aufbewahrung der Sicherungen (Tage, Standard 30; die Frist legt der Betreiber fest, siehe DB-110)
find "$TARGET" -name 'devicebook-*.tar.enc*' -mtime +"${BACKUP_KEEP_DAYS:-30}" -delete
