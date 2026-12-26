# Deployment auf einem Plesk-vServer (devicebook.eastcon-aesthetic.de)

**Wichtig:** `scripts/server/provision.sh` ist für einen *leeren* Server gedacht und würde auf Plesk Webserver, Firewall und SSH-Einstellungen überschreiben. **Auf dem Plesk-Server nicht ausführen.** Webserver, PHP, Datenbank, Zertifikate und Cron verwaltet Plesk. Allgemeines zum Ablauf: `deployment.md`. Bisher nicht auf diesem Server erprobt – beim ersten Mal bitte schrittweise vorgehen.

Ablageort (Beispiel): `/var/www/vhosts/eastcon-aesthetic.de/devicebook.eastcon-aesthetic.de/devicebook/` mit `releases/`, `shared/`, `current` (Symlink). Unten `$APP` genannt.

## 1. Domain in Plesk
1. **Websites & Domains → Domain hinzufügen** (Subdomain `devicebook` von `eastcon-aesthetic.de`, falls die Hauptdomain schon in Plesk liegt; sonst DNS-A-Eintrag auf die Server-IP setzen).
2. **PHP-Einstellungen** der Domain: PHP **8.3** (Handler *FPM, von Apache bedient* oder *FPM, nur von nginx*). Erweiterungen aktiv: `intl`, `gd`, `mbstring`, `pdo_mysql`, `xml`, `zip`, `fileinfo`, `curl`, `openssl`. `disable_functions` darf `proc_open`, `proc_get_status`, `exec`, `putenv` nicht enthalten (Laravel/Composer brauchen sie). `memory_limit` ≥ 256M, `upload_max_filesize`/`post_max_size` ≥ 50M.
3. **Hosting-Einstellungen → Stammverzeichnis (Document root):** `devicebook/current/public` (relativ zum Domainverzeichnis). Das Verzeichnis existiert erst nach dem ersten Deployment; bis dahin zeigt Plesk einen Fehler, das ist normal.
4. **SSL/TLS:** *Let's Encrypt* installieren, „Permanente SEO-sichere 301-Weiterleitung von HTTP auf HTTPS“ und HSTS aktivieren. Danach in der `.env`: `MONITOR_TLS_HOST=devicebook.eastcon-aesthetic.de`.
5. **Apache & nginx-Einstellungen:** Standardbetrieb (nginx vor Apache) funktioniert mit der mitgelieferten `public/.htaccess`. Bei „nur nginx“ unter *Zusätzliche nginx-Direktiven* eintragen: `client_max_body_size 50M; location / { try_files $uri $uri/ /index.php?$query_string; }`. Bei Apache-Betrieb dort `client_max_body_size 50M;` ergänzen.
6. **Datenbank:** *Datenbanken → Datenbank hinzufügen* (MariaDB, Name z. B. `devicebook`, eigener Benutzer mit starkem Passwort). Host in der `.env`: `localhost`.
7. **SSH:** Beim Abonnement-Benutzer *Zugriff auf die Server-Shell* auf `/bin/bash` stellen und einen SSH-Schlüssel hinterlegen. Deployment läuft als dieser Benutzer, **nicht** als root.

## 2. Vorbereitung auf dem Server (SSH als Abonnement-Benutzer)
```bash
ls /opt/plesk/php/                 # gibt es 8.3 ?  → PHP-Programm: /opt/plesk/php/8.3/bin/php
/opt/plesk/php/8.3/bin/php -v
node -v && npm -v                  # Node 20.19+ oder 22 nötig (Vite 8)
composer --version
APP=/var/www/vhosts/eastcon-aesthetic.de/devicebook.eastcon-aesthetic.de/devicebook   # Pfad ggf. anpassen (pwd im Domainverzeichnis)
mkdir -p $APP/releases $APP/shared
```
Ist Node älter als 20.19, in Plesk die Erweiterung *Node.js* nutzen oder Node 22 im Benutzerverzeichnis installieren (z. B. `nvm`).

`.env` unter `$APP/shared/.env` anlegen (Rechte 600), Vorlage `.env.example`, Pflichtwerte siehe `deployment.md` Abschnitt A.7. Plesk-Besonderheiten: `DB_HOST=localhost`; Mail wahlweise über ein Plesk-Postfach (`MAIL_HOST=localhost`, Port 587 oder 25, Zugangsdaten des Postfachs) oder Strato-SMTP; `APP_KEY` vorab erzeugen (`/opt/plesk/php/8.3/bin/php artisan key:generate --show` im ersten Release oder lokal).

## 3. Deployment-Skript bereitstellen und starten
Das Skript liegt im Repository (`scripts/server/deploy.sh`). Einmalig auf den Server holen:
```bash
curl -fsSL https://raw.githubusercontent.com/troemer909-hue/devicebook/<Branch-oder-main>/scripts/server/deploy.sh -o $APP/deploy.sh && chmod +x $APP/deploy.sh
```
Starten (auf Plesk **ohne** `sudo`-Befehle, mit dem Plesk-PHP):
```bash
export DEVICEBOOK_BASE=$APP
export DEVICEBOOK_PHP=/opt/plesk/php/8.3/bin/php
export DEVICEBOOK_RELOAD_CMD=""      # kein sudo für PHP-FPM; Opcache bemerkt Änderungen, siehe Hinweis
export DEVICEBOOK_WORKER_CMD=""      # Worker läuft per Cron (Abschnitt 4), queue:restart reicht
$APP/deploy.sh <Branch, Tag oder Commit>      # solange nichts nach main gemergt ist: claude/hopeful-einstein-8vwle6
```
Ergebnis: neues Release, Migration, Umschalten von `current`, Prüfung von `https://devicebook.eastcon-aesthetic.de/up`, bei Fehlschlag automatischer Rückschritt. *Hinweis Opcache:* Nach dem Umschalten kann PHP-FPM für kurze Zeit (realpath-Cache, meist 2 Minuten) noch das alte Release ausliefern. Wer das vermeiden will, startet in Plesk unter *PHP-Einstellungen* den Dienst kurz neu oder stellt `opcache.revalidate_freq=0`.

## 4. Scheduler und Warteschlange (Plesk-Aufgabenplaner, als Abonnement-Benutzer)
*Websites & Domains → Geplante Aufgaben → Aufgabe hinzufügen*, **Befehl ausführen**, jeweils *jede Minute* (`* * * * *`):
1. Scheduler: `/opt/plesk/php/8.3/bin/php $APP/current/artisan schedule:run >> /dev/null 2>&1`
2. Warteschlange: `/opt/plesk/php/8.3/bin/php $APP/current/artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1`

(`$APP` durch den echten Pfad ersetzen.) Die Warteschlangen-Aufgabe verarbeitet PDF-Erzeugung, Virenscan, Benachrichtigungen und Exporte; ohne sie bleiben diese Aufträge liegen. Alternativ, wenn root-Zugriff besteht, ein dauerhafter Dienst wie in `provision.sh` (`devicebook-worker.service`) – das ist die bessere Lösung für kurze Antwortzeiten der PDF-Schaltfläche (Cron-Takt: bis zu 1 Minute Wartezeit).

## 5. Nach dem ersten Deployment
```bash
cd $APP/current
/opt/plesk/php/8.3/bin/php artisan platform:create-admin "Name" "admin@eastcon-aesthetic.de"
/opt/plesk/php/8.3/bin/php artisan tenant:create "Eastcon" "Name Admin" admin@eastcon-aesthetic.de --slug=eastcon
/opt/plesk/php/8.3/bin/php artisan monitor:check
```
Die Einladungs-Mail setzt funktionierenden Mailversand voraus (zuerst `MAIL_*` prüfen). Smoke-Test: Anmeldung, zweiter Faktor, Kunde und Gerät anlegen, PDF-Schaltfläche. Externen Erreichbarkeitsdienst auf `/up` einrichten.

## 6. Sicherung auf Plesk
Plesk-Backup (*Backup-Manager*) sichert Dateien und Datenbank der Domain; das ersetzt **nicht** den Wiederherstellungstest (`wiederherstellung.md`). Alternativ `scripts/server/backup.sh` per Plesk-Aufgabenplaner nachts (braucht `mysqldump`, `openssl`, `BACKUP_PASSPHRASE_FILE`).

## 7. Zurückschalten
`DEVICEBOOK_BASE=$APP DEVICEBOOK_PHP=… $APP/deploy.sh --rollback` (Datenbank wird nicht zurückgebaut; vor Deployments mit Migrationen eine Sicherung ziehen).

## Typische Stolpersteine
| Symptom | Ursache / Abhilfe |
| --- | --- |
| 403/404 auf der Startseite | Stammverzeichnis nicht `devicebook/current/public`, oder bei „nur nginx“ fehlt `try_files` |
| `composer`/`artisan` meldet falsche PHP-Version | `DEVICEBOOK_PHP` auf `/opt/plesk/php/8.3/bin/php` gesetzt? |
| `proc_open` verboten | `disable_functions` der Domain bereinigen |
| Anmeldung „419“/Sitzung geht verloren | `APP_URL` https, `SESSION_SECURE_COOKIE=true`, `SANCTUM_STATEFUL_DOMAINS=devicebook.eastcon-aesthetic.de` |
| PDF bleibt „wird erzeugt“ | Warteschlangen-Aufgabe (Abschnitt 4) läuft nicht |
| Dateien lassen sich nicht schreiben | Besitzer von `shared/storage` ist der Abonnement-Benutzer? `chmod -R u+rwX shared/storage` |
