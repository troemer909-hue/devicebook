# Sicherung und Wiederherstellung (DB-003 / DB-106)

## Verfahren
- **Sicherung:** `scripts/server/backup.sh` (Cron nachts): `mysqldump --single-transaction` + Dateiablage (`storage/app`) → ein Paket, mit AES-256 verschlüsselt (`BACKUP_PASSPHRASE_FILE`, Datei ausserhalb des Repositories, Rechte 600) und mit SHA-256-Prüfsumme. Zugangsdaten stammen aus `.env`. Die Aufbewahrung der Sicherungen (`BACKUP_KEEP_DAYS`, Standard 30) ist ein Platzhalter und mit dem Datenschutzbeauftragten festzulegen (DB-110).
- **Wiederherstellung (Test):** `scripts/server/restore.sh <sicherung.tar.enc> <Test-Datenbank> <leeres Verzeichnis>` – prüft Prüfsumme, entschlüsselt, spielt in eine **Testdatenbank** ein (bricht ab, wenn das die produktive wäre oder das Verzeichnis nicht leer ist) und gibt die Dauer (RTO-Messwert) und das Alter der Sicherung (RPO-Beitrag) aus.
- **Prüfung:** `php artisan restore:verify --connection=<Testverbindung> --files=<Verzeichnis>` – alle Migrationen eingespielt, Zeilen je Tabelle, jede Dokumentversion hat ihre Datei. Exitcode 1 bei Lücken.

## Zielwerte (Vorschlag, vom Betreiber zu bestätigen)
| Größe | Ziel |
| --- | --- |
| RPO (maximaler Datenverlust) | 24 Stunden (nächtliche Sicherung) |
| RTO (Zeit bis zur Wiederherstellung) | 4 Stunden |

## Protokoll der Durchführung (bei jedem Test ausfüllen)
| Feld | Eintrag |
| --- | --- |
| Datum / durchgeführt von | |
| Sicherung (Datei, Alter in h) | |
| Dauer laut `restore.sh` (s) | |
| `restore:verify`: Tabellen / Zeilen / fehlende Dateien / fehlende Migrationen | |
| Stichprobe in der Anwendung (Anmeldung, ein Gerät, ein Dokument öffnen) | |
| Ergebnis: Ziele erreicht? Abweichung und Begründung | |

## Stand (ehrlich)
- Skripte und Prüfbefehl sind umgesetzt; der Prüfbefehl ist automatisiert getestet. **Ein Wiederherstellungstest auf dem echten Server hat noch nicht stattgefunden**, weil Server, Datenbank und Sicherungsziel (Strato, DB-001/DB-003) noch nicht bereitstehen; `backup.sh`/`restore.sh` sind nur syntaktisch geprüft. Die Abnahmekriterien von DB-106 (erfolgreiche Wiederherstellung, gemessene RPO/RTO) sind damit **nicht erfüllt**, bis der Test dort durchgeführt und oben protokolliert ist.
- Sicherungsziel ausserhalb des Servers (anderer Standort in Deutschland) muss der Betreiber festlegen; gelöschte Daten bleiben bis zum Ablauf der Sicherungsaufbewahrung in Sicherungen (siehe `aufbewahrung-und-loeschung.md`).
