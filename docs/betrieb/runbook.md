# Betriebs-Runbook (DB-105)

Prüfung: `php artisan monitor:check` (Exitcode 0 = ok, 1 = Alarm). Alle 5 Minuten läuft `monitor:check --alert` im Scheduler: Alarm ins Anwendungsprotokoll (`monitor.alarm`) und, falls `MONITOR_ALERT_EMAIL` gesetzt ist, per E-Mail (derselbe Alarm höchstens einmal je `MONITOR_ALERT_REPEAT_MINUTES`). Zusätzlich liefert `/up` (Laravel) und `/api/v1/health` den Lebenszustand für externe Überwachung (z. B. Strato-Monitoring oder ein externer Ping-Dienst). Ein Alarm ist nur so zuverlässig wie der Scheduler selbst – deshalb den Cron-Eintrag **extern** gegenprüfen (siehe „Scheduler“).

| Prüfung | Alarm, wenn | Erste Maßnahme |
| --- | --- | --- |
| database | Abfrage schlägt fehl | DB-Zugang/Dienst prüfen (`.env`), Strato-Status; Anwendung bleibt bis dahin unbenutzbar |
| disk | weniger als `MONITOR_DISK_MIN_FREE_PERCENT` (15 %) frei | Große Verzeichnisse prüfen (`storage/logs`, `storage/app`, Exporte), Logs rotieren, alte Exporte entfernen (`exports:purge` falls vorhanden), ggf. Speicher erweitern |
| queue | Rückstau, ältester Job zu alt (Worker gestoppt) oder zu viele fehlgeschlagene Jobs (`config/jobs.php`) | `php artisan queue:restart`, Worker-Prozess/Supervisor prüfen, fehlgeschlagene Jobs ansehen (`queue:failed`), nach Ursache `queue:retry` |
| scheduler | Herzschlag fehlt oder älter als `MONITOR_HEARTBEAT_MAX_MINUTES` | Cron-Eintrag `* * * * * php artisan schedule:run` prüfen |
| certificate | läuft in weniger als `MONITOR_TLS_WARN_DAYS` (21) Tagen ab oder nicht abrufbar (nur mit `MONITOR_TLS_HOST`) | Zertifikat bei Strato erneuern/verlängern, danach Webserver neu laden |
| errors | mehr als `MONITOR_ERRORS_PER_HOUR` ERROR-Einträge in der letzten Stunde | `storage/logs/laravel.log` ansehen (letzte Fehler), jüngstes Deployment zurückrollen falls ursächlich |

## Wenn etwas ausfällt
1. Alarm lesen (`php artisan monitor:check`), Auswirkung einordnen (Anmeldung? Mails? Berichte?).
2. Maßnahme aus der Tabelle; danach `monitor:check` erneut.
3. Bei Datenverlust oder Verdacht auf Datenschutzvorfall: Betreiberprozess für Meldungen (DB-110) einleiten – das ist keine technische Entscheidung.
4. Nach Behebung kurz festhalten: Zeitpunkt, Ursache, Maßnahme.

## Sicherung und Wiederherstellung
Siehe `docs/betrieb/wiederherstellung.md` (DB-106). Wiederherstellungstest vor Go-Live Pflicht.

## Grenzen
- Fehlerrate zählt nur ERROR-Zeilen der letzten Stunde aus dem Ende von `laravel.log` (letzte 2 MB); bei Protokoll-Rotation auf mehrere Dateien bitte Grenze/Quelle anpassen.
- Es gibt keinen eigenen Monitoring-Server; externe Erreichbarkeit (von außen) muss der Betreiber mit einem externen Dienst abdecken.
- Der E-Mail-Alarm nutzt denselben Mailweg wie die Anwendung; fällt dieser aus, bleibt nur das Protokoll.
