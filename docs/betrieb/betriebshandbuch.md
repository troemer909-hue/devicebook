# Betriebshandbuch (DB-111)

Für Betriebsverantwortliche. **Stand: nicht von einer betriebsverantwortlichen Person geprüft** (Abnahmekriterium von DB-111 offen). Server und Strato-Produkt stehen noch nicht fest (`server.md`); alle Abläufe sind bisher nicht auf einem echten Server erprobt.

## 1. Bestandteile
Webserver nginx, PHP-FPM, MariaDB, Queue-Worker (`devicebook-worker.service`), Scheduler (Cron jede Minute), Dateiablage `storage/app`. Einrichtung: `server.md` und `scripts/server/provision.sh`. Zugangsdaten nur in `.env` auf dem Server.

## 2. Update einspielen (Standardablauf)
1. Vor dem Update: aktuelle Sicherung vorhanden und jünger als 24 h (`wiederherstellung.md`); Wartungsfenster mit Kunden abgestimmt.
2. `php artisan down` (Wartungsmodus).
3. Neuen Stand holen (Release-Tag), `composer install --no-dev --optimize-autoloader`, Frontend-Build (`npm ci && npm run build`, oder fertigen Build einspielen).
4. `php artisan migrate --force`, `php artisan permissions:sync`, `php artisan config:cache route:cache` (nacheinander), `php artisan queue:restart`.
5. `php artisan up`; danach `php artisan monitor:check` und Stichprobe (Anmeldung, ein Gerät öffnen).
6. **Rollback:** Wartungsmodus, vorherigen Release-Stand einspielen, Datenbank nur bei fehlgeschlagener Migration aus der Sicherung zurückspielen (Datenverlust seit der Sicherung beachten), `queue:restart`, `up`.
Hinweis: Neue Oberflächenversionen werden Nutzern über den Aktualisierungshinweis der App angezeigt.

## 3. Sicherung und Wiederherstellung
Täglich nachts `scripts/server/backup.sh` (Cron), Ablage außerhalb des Servers; Wiederherstellungstest vor Go-Live und danach mindestens halbjährlich: `wiederherstellung.md`.

## 4. Überwachung
`monitor:check` alle 5 Minuten (Alarm per Protokoll/E-Mail), Maßnahmen je Alarm: `runbook.md`. Zusätzlich externen Erreichbarkeitsdienst auf `/up` einrichten.

## 5. Regelmäßige Aufgaben
| Takt | Aufgabe |
| --- | --- |
| täglich | Alarme/E-Mails prüfen; automatisch laufen: Fristenberechnung, Benachrichtigungen, `retention:run`, Bereinigungen (Exporte, Etiketten, Zeitzugänge) |
| wöchentlich | fehlgeschlagene Jobs ansehen (`php artisan jobs:failed`), freier Speicher, Sicherung stichprobenartig prüfen |
| monatlich | Sicherheitsupdates des Betriebssystems prüfen, Zertifikatslaufzeit, `php artisan security:check` |
| halbjährlich | Wiederherstellungstest, Benutzer- und Rollenübersicht mit Kunden abgleichen |

## 6. Notfälle
| Lage | Vorgehen |
| --- | --- |
| Anwendung nicht erreichbar | `/up` prüfen, nginx/PHP-FPM/MariaDB-Dienste, Speicherplatz, Zertifikat; `runbook.md` |
| Daten verloren/fehlerhaft | Betrieb stoppen (`php artisan down`), nicht überschreiben, Wiederherstellung in Testdatenbank (`restore.sh`), betroffene Daten vergleichen, dann mit Produktverantwortlichem entscheiden |
| Verdacht auf unbefugten Zugriff | betroffene Konten sperren, Sitzungen beenden, Zugangsdaten (`.env`, Datenbank) erneuern, Protokoll sichern (`php artisan` Audit-Auszug), **Meldeprozess nach Datenschutzkonzept auslösen (DB-110, Entscheidung des Betreibers)** |
| Worker steht | `systemctl restart devicebook-worker`, danach `queue:restart` und `monitor:check` |
| Support-Zugriff nötig | Kunde schaltet befristeten Support-Zugriff frei (`support-zugriff.md`); jeder Zugriff wird protokolliert |

## 7. Mandanten und Lizenzen
Neuer Mandant: `php artisan tenant:create …` (`mandantenverwaltung.md`); Lizenz/Plan: `php artisan license:assign` (`module-und-lizenzen.md`); Mandant sperren: `tenant:status`. Plattformadministration nur für wenige benannte Personen.

## 8. Daten und Fristen
Aufbewahrung und Löschung: `docs/entwicklung/aufbewahrung-und-loeschung.md`; Fristen sind Platzhalter bis zur Entscheidung des Datenschutzbeauftragten.
