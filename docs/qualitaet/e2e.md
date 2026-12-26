# Ende-zu-Ende-Tests (DB-102)

`bash e2e/run.sh` startet eine Wegwerf-Instanz (SQLite, erfundener Mandant, echte Mandanten-Erstellung über `tenant:create`) und fährt Chromium durch die gebaute Oberfläche (Aufbau: `e2e/README.md`).

## Abgedeckt (6 Abläufe, alle grün)
1. Falsches Passwort wird abgewiesen.
2. Anmeldung mit **Einrichtung des zweiten Faktors** über die Oberfläche (TOTP aus dem angezeigten Geheimnis berechnet), Wiederherstellungscodes, Startseite.
3. Navigation Kunden, Geräte, Service, Garantien, Berichte, Einstellungen ohne Konsolenfehler.
4. Kunde über die Oberfläche anlegen und in der Liste sehen.
5. Mobile Breite (390 px): kein horizontales Scrollen auf der Startseite.
6. Abmelden; geschützte Seite leitet zur Anmeldung um.

Jeder Test schlägt bei Konsolenfehlern fehl; bei einem Fehler wird ein Screenshot unter `e2e/artifacts/` abgelegt (nicht im Repository). Spuren/Videos sind aus.

## Nicht abgedeckt (ehrlich)
Die Kernabläufe des Konzepts (Gerät anlegen mit Katalog, Wartung durchführen, Serviceanfrage bis Abschluss, Garantiefall, Gerätübergabe, Berichtsexport, Portal) sind **noch nicht** als Browser-Test umgesetzt; sie sind durch Backend-Funktionstests und Oberflächen-Komponententests (Vitest) abgedeckt, nicht jedoch durch die Verkettung im echten Browser. Das Ausführen in der CI fehlt, weil die Workflow-Datei mit dem verwendeten Zugang nicht geändert werden kann: Schritt `npm run build`, dann `bash e2e/run.sh` (Chromium vorinstalliert oder `npx playwright install chromium`).

Beim Aufbau fiel auf: Ein über `Tenant::factory()` angelegter Mandant ohne Provisionierung zeigt in der Kundenliste angelegte Kunden nicht an (fehlender Betriebsmodus); mit dem echten Anlegeweg (`tenant:create`) funktioniert es. Das ist ein Testdaten-, kein Produktfehler, wird hier aber festgehalten.
