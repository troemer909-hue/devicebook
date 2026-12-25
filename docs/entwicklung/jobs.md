# Hintergrundjobs (DB-021)

## Jobs schreiben
Jobs erben von `App\Jobs\TenantJob`:
- Der Mandantenkontext wird beim Erzeugen des Jobs erfasst und beim Ausführen wiederhergestellt; danach ist der Kontext wieder leer. Ohne Kontext scheitert jeder Datenzugriff (`MissingTenantContext`).
- `handle()` muss **idempotent** sein (Wiederholung nach Fehler oder Zeitüberschreitung). `idempotencyKey()` (Standard: Klasse + Mandant) verhindert zusätzlich den gleichzeitigen Lauf desselben Schlüssels.
- Aufgaben über alle Mandanten: `MeinJob::dispatchForEachTenant()` sendet je aktivem Mandanten einen eigenen Job mit dessen Kontext.
- Wiederholung: `JOBS_TRIES` Versuche (Standard 4), Wartezeiten 30 s, 2 min, 10 min (`config/jobs.php`). Danach landet der Job in `failed_jobs`.

## Betrieb
- Queue: Datenbank (`QUEUE_CONNECTION=database`).
- **Scheduler per Cron** (jede Minute): `* * * * * cd /pfad/zur/app && php artisan schedule:run >> /dev/null 2>&1`
- **Worker**, eine der beiden Varianten:
  - Dauerprozess unter Supervisor/systemd: `php artisan queue:work --sleep=3 --max-time=3600` (nach `max-time` startet der Prozess neu).
  - Ohne Dauerprozess (einfaches Hosting): zusätzlicher Cron-Eintrag jede Minute `php artisan queue:work --stop-when-empty --max-time=55`.
- Nach jedem Deployment: `php artisan queue:restart`.

## Überwachung
- `php artisan jobs:health` – Exitcode 0 = in Ordnung, 1 = Alarm bei Rückstau (`JOBS_HEALTH_MAX_PENDING`), zu altem wartenden Job (`JOBS_HEALTH_MAX_AGE_MINUTES`, deutet auf einen stehenden Worker) oder fehlgeschlagenen Jobs (`JOBS_HEALTH_MAX_FAILED`). Für Monitoring (z. B. Nagios, Uptime-Kuma als Push-Check) geeignet. Der Scheduler ruft ihn alle 5 Minuten mit `--log` auf; der Alarm steht dann im Log.
- `php artisan jobs:failed` – fehlgeschlagene Jobs mit Klasse, Mandant, Zeit und Fehler (ohne Nutzdaten).
- Wiederholen: `php artisan queue:retry <UUID|all>`; verwerfen: `php artisan queue:forget <UUID>`. Fehlgeschlagene Jobs werden nach `JOBS_PRUNE_FAILED_HOURS` (30 Tage) entfernt.
- Die Warteschlangen-Tabellen sind mandantenlos. Der Zugriff liegt in `App\Tenancy\QueueInspector`, damit die Architekturregel gegen Rohabfragen ohne Ausnahme gilt.

## Offen
Eine Administratoransicht für fehlgeschlagene Jobs gehört zur Plattformverwaltung und ist nicht Teil dieses Issues (Konsolenbefehl genügt laut Umfang).
