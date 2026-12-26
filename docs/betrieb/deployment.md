# Deployment auf devicebook.eastcon-aesthetic.de (DB-002)

**Läuft der Server mit Plesk, gilt stattdessen `deployment-plesk.md` (provision.sh dort nicht ausführen).**

Aufbau: Releases in `/var/www/devicebook/releases/<Zeitstempel>`, aktive Version über den Symlink `current`, gemeinsame Daten in `shared/` (`.env`, `storage/` mit Dokumenten, Sitzungen, Protokollen). Ein Deployment baut ein neues Release, migriert, schaltet um und prüft; bei fehlgeschlagener Prüfung wird automatisch zurückgeschaltet. **Bisher nicht auf einem echten Server erprobt** (Server steht noch nicht), bitte beim ersten Lauf Schritt für Schritt prüfen.

## A. Einmalige Einrichtung (Betriebsverantwortlicher, als root)
1. **Server** bei Strato (VPS/Root-Server, Deutschland, Ubuntu 24.04, siehe `server.md`). **DNS:** A-Eintrag `devicebook.eastcon-aesthetic.de` auf die Server-IP (AAAA falls IPv6).
2. **Grundeinrichtung:** `scripts/server/provision.sh` auf den Server kopieren und ausführen:
   ```bash
   sudo bash provision.sh --domain devicebook.eastcon-aesthetic.de --deploy-user deploy
   ```
3. **Zusätzlich installieren** (nicht im Skript): Composer und Node.js **22** (Vite 8 braucht ≥ 20.19):
   ```bash
   sudo apt-get install -y composer
   curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt-get install -y nodejs
   ```
4. **SSH-Schlüssel** des Deploy-Benutzers hinterlegen (`/home/deploy/.ssh/authorized_keys`). Dem Deploy-Benutzer genau diese zwei Befehle ohne Passwort erlauben (`sudo visudo -f /etc/sudoers.d/devicebook`):
   ```
   deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm, /usr/bin/systemctl restart devicebook-worker
   ```
5. **TLS:** `sudo certbot --nginx -d devicebook.eastcon-aesthetic.de` (erneuert sich automatisch). Danach in `.env`: `MONITOR_TLS_HOST=devicebook.eastcon-aesthetic.de`.
6. **Datenbank** (Passwort selbst erzeugen, nicht ins Repository):
   ```sql
   CREATE DATABASE devicebook CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'devicebook'@'localhost' IDENTIFIED BY '<starkes Passwort>';
   GRANT ALL ON devicebook.* TO 'devicebook'@'localhost';
   ```
7. **`.env`** als Deploy-Benutzer unter `/var/www/devicebook/shared/.env` anlegen (Rechte 600), ausgehend von `.env.example`. Mindestens:
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://devicebook.eastcon-aesthetic.de
   APP_KEY=            # einmalig: php artisan key:generate --show (nach erstem Release) und eintragen
   DB_CONNECTION=mariadb
   DB_HOST=127.0.0.1
   DB_DATABASE=devicebook
   DB_USERNAME=devicebook
   DB_PASSWORD=<Passwort>
   SESSION_DRIVER=database
   SESSION_SECURE_COOKIE=true
   SANCTUM_STATEFUL_DOMAINS=devicebook.eastcon-aesthetic.de
   QUEUE_CONNECTION=database
   CACHE_STORE=file
   MAIL_*=             # Strato-SMTP, siehe e-mail.md; MAIL_FROM_ADDRESS auf eine Adresse der Domain
   MONITOR_ALERT_EMAIL=<Betriebsadresse>
   ```
   KI-Übersetzung bleibt aus (`AI_TRANSLATION_ENABLED=false`), bis DB-110 entschieden ist. Zugangsdaten gehören **nur** hierhin.
8. **Sicherung:** Cron für `scripts/server/backup.sh` einrichten (`wiederherstellung.md`), Passphrase-Datei ausserhalb des Repositories.

## B. Deployment (jedes Mal, als Benutzer `deploy` auf dem Server)
```bash
# Skript einmalig bereitstellen, danach aus dem aktuellen Release: /var/www/devicebook/current/scripts/server/deploy.sh
./deploy.sh v1.0.0        # ein Tag oder Commit; ohne Angabe: main
```
Das Skript: Quellcode klonen → `composer install --no-dev` → `npm ci && npm run build` → `storage` und `.env` verknüpfen → Wartungsmodus → `migrate --force` → `permissions:sync` → Caches → Symlink umschalten, PHP-FPM neu laden, Worker neu starten → Prüfung von `/up`. Schlägt die Prüfung fehl, schaltet es automatisch zurück. Alte Releases werden bis auf 5 gelöscht.

**Erstes Deployment:** Es gibt noch keinen `APP_KEY`. Reihenfolge: `shared/.env` ohne `APP_KEY` anlegen, `./deploy.sh` läuft bis zur Migration und bricht wegen des fehlenden Schlüssels ab. Einfacher: Schlüssel vorab lokal erzeugen (`php artisan key:generate --show`) und in `shared/.env` eintragen.

## C. Nach dem ersten Deployment
```bash
cd /var/www/devicebook/current
php artisan platform:create-admin "Name" "admin@eastcon-aesthetic.de"        # Einladung per E-Mail
php artisan tenant:create "Eastcon" "Name Admin" admin@eastcon-aesthetic.de --slug=eastcon
php artisan monitor:check
```
Danach Smoke-Test (Anmeldung mit zweitem Faktor, Gerät anlegen, PDF), externen Erreichbarkeitsdienst auf `https://devicebook.eastcon-aesthetic.de/up` einrichten.

## D. Zurückschalten
- Automatisch bei fehlgeschlagener Prüfung nach dem Umschalten.
- Von Hand: `./deploy.sh --rollback` schaltet auf das vorige Release zurück. **Die Datenbank wird nicht zurückgebaut.** Enthielt das Deployment Migrationen, die das alte Release nicht versteht, muss die Datenbank aus der Sicherung vor dem Deployment wiederhergestellt werden (`wiederherstellung.md`) – deshalb vor jedem Deployment mit Migrationen eine frische Sicherung ziehen.

## E. Bekannte Grenzen
- Keine Pipeline (GitHub Actions) für automatisches Ausrollen; Deployment ist ein manueller Aufruf. Die Workflow-Datei konnte mit dem Projektzugang nicht angelegt werden.
- Das Skript baut auf dem Server (benötigt Node und Composer dort); Alternative wäre ein in der CI gebautes Paket.
- Der Wartungsmodus gilt während Migration und Umschalten; kurze Unterbrechung ist normal.
