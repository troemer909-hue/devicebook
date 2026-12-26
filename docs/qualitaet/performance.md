# Leistungsmessung Geräteliste (DB-103)

## Aufbau
- Test: `tests/Performance/DeviceListPerformanceTest.php` (läuft nur mit `PERF_DEVICES=<Anzahl>`, gehört nicht zur normalen Suite).
- Daten: 50.000 Geräte (synthetisch, ohne Kundendaten) bei einem Mandanten mit 20 Kundenorganisationen, Massen-Einfügung in 1.000er-Blöcken; Betriebsstatus gemischt, jedes 17. Gerät „unvollständig“.
- Umgebung: MariaDB 10.11 lokal im Entwicklungscontainer, vollständiger HTTP-Stapel des Tests (Anmeldung, Mandantenkontext, Richtlinien, Ressourcen). Je Abfrage 15 Läufe, Median und 95. Perzentil. Kein Strato-Server, kein Netzwerk, kein Cache-Treiber-Tuning.

```bash
PERF_DEVICES=50000 DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=<port> DB_DATABASE=<testdb> DB_USERNAME=<user> DB_PASSWORD=<pw> php artisan test tests/Performance
```

## Ergebnis (50.000 Geräte)
| Abfrage | Median | p95 |
| --- | --- | --- |
| Liste, Seite 1 | 86 ms | 89 ms |
| Filter Betriebsstatus | 33 ms | 34 ms |
| Filter Kunde + Status, sortiert nach Name | 9 ms | 9 ms |
| Textsuche Seriennummer | 116 ms | 123 ms |
| Filter unvollständig | 74 ms | 83 ms |
| Seite 100 | 116 ms | 121 ms |

Zielwert „Geräteliste mit Filter im Median unter 500 ms“: **erreicht** in dieser Umgebung (der Test bricht ab, wenn ein Median 500 ms überschreitet). Ein Engpass wurde nicht gefunden, daher keine Änderung am Code.

## Grenzen der Aussage (ehrlich)
- **20 gleichzeitige Benutzer wurden nicht gemessen.** Die Anfragen laufen nacheinander in einem Prozess. Für Gleichzeitigkeit braucht es ein Lastwerkzeug (z. B. k6) gegen eine echte Instanz auf dem Zielserver; das ist nach Bereitstellung bei Strato nachzuholen.
- Dashboard-Kennzahlen (DB-077) und Berichte mit 50.000 Geräten sind nicht gemessen; Fristenfilter (`deadline_status`) braucht Fristendaten, die hier nicht erzeugt wurden.
- Werte vom Entwicklungscontainer sind nicht auf das Strato-Hosting übertragbar; dort wiederholen.
- Die Textsuche nutzt `LIKE '%…%'` (ohne Volltextindex) und ist die langsamste Abfrage; bei deutlich größeren Beständen wäre ein Volltextindex zu prüfen.
