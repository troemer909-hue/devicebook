# End-to-End-Tests (DB-102)

Browser-Tests gegen die gebaute App mit einer Wegwerf-SQLite-Datenbank und **erfundenen** Testdaten. Voraussetzung: `npm run build`, PHP, Playwright mit Chromium (`require('playwright')`).

```bash
bash e2e/run.sh          # baut nichts, legt DB an, startet den Server, führt e2e/specs/*.spec.cjs aus, räumt auf
```

- Anmeldung inkl. Einrichtung des zweiten Faktors läuft wirklich durch die Oberfläche; der TOTP-Code wird aus dem angezeigten Geheimnis berechnet (`e2e/support/totp.cjs`).
- Spuren/Videos werden nur bei Fehlern als Screenshot unter `e2e/artifacts/` abgelegt (nicht im Repository).
- Nicht in der CI-Pipeline eingebunden (Workflow-Datei konnte mit dem verwendeten Zugang nicht geändert werden); siehe `docs/qualitaet/e2e.md`.
