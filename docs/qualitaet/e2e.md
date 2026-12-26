# Ende-zu-Ende-Tests (DB-102)

`bash e2e/run.sh` startet eine Wegwerf-Instanz (SQLite, erfundener Mandant, echte Mandanten-Erstellung über `tenant:create`) und fährt Chromium durch die gebaute Oberfläche (Aufbau: `e2e/README.md`).

## Abgedeckt (19 Abläufe, alle grün)
Datei `kernablaeufe.spec.cjs`:
1. Falsches Passwort wird abgewiesen.
2. Anmeldung mit **Einrichtung des zweiten Faktors** über die Oberfläche (TOTP aus dem angezeigten Geheimnis berechnet), Wiederherstellungscodes, Startseite.
3. Navigation Kunden, Geräte, Service, Garantien, Berichte, Einstellungen ohne Konsolenfehler.
4. Kunde über die Oberfläche anlegen und in der Liste sehen.
5. Mobile Breite (390 px): kein horizontales Scrollen auf der Startseite.

Datei `stammdaten-und-service.spec.cjs` (verkettet, auf der Sitzung der ersten Anmeldung):
6. Kunde anlegen. 7. Standort für diesen Kunden anlegen. 8. Gerät (freigegebener Gerätetyp) anlegen, Geräteakte öffnet, Suche findet es über die Seriennummer und findet bei Unsinn nichts. 9. Gerät sperren (Betriebsstatus), Freigabe-Schaltfläche erscheint. 10. Serviceanfrage zum Gerät anlegen, in Liste und Detail sehen. 11. Das Änderungsprotokoll zeigt die Ereignisse.

Datei `wartung.spec.cjs`: 12. Einrichtung per API (Inbetriebnahme, Wartungsplan mit freigegebener Zeitregel und Checkliste; die Vorgaben legt `run.sh` an). 13. **Wartung über die Oberfläche durchführen**: Kalender → Aufgabe → Checkliste → Zusammenfassung → Abschluss. 14. Danach existiert genau eine neue offene Aufgabe, die erledigte lässt sich nicht erneut abschließen.

Datei `y-mandantentrennung.spec.cjs` (zweiter Mandant mit eigenem Administrator und eigenem zweiten Faktor): 15. Gerät von A ermitteln. 16. Mandant B meldet sich an und sieht in Geräten, Kunden und Service nichts von A. 17. Direkter Aufruf der Geräteadresse und der API-ID von A sowie die Suche nach A's Seriennummer liefern nichts. 18. Das Änderungsprotokoll von B nennt keine Objekte von A.

Datei `zz-abmelden.spec.cjs`: 19. Abmelden; geschützte Seite leitet zur Anmeldung um (läuft zuletzt, weil es die gemeinsame Sitzung beendet).

Jeder Test schlägt bei Konsolenfehlern fehl und gibt bei Fehlern URL und fehlgeschlagene HTTP-Antworten aus; Screenshot unter `e2e/artifacts/` (nicht im Repository). Spuren/Videos sind aus. Der Testlauf setzt `RATE_LIMIT_API=5000`, weil viele Seitenaufrufe in kurzer Zeit sonst die normale Grenze (120/min je Benutzer) auslösen (HTTP 429); die Grenze selbst ist unverändert.

## Nicht abgedeckt (ehrlich)
Weitere Kernabläufe des Konzepts (PDF der Wartung – dafür gibt es in der Oberfläche noch keinen Auslöser –, Prüfung mit Befunden, Serviceanfrage bis Abschluss, Garantiefall, Gerätübergabe, Berichtsexport, Import, Portal als Kundenbenutzer, Trennung zwischen zwei Kunden desselben Mandanten) sind **noch nicht** als Browser-Test umgesetzt; sie sind durch Backend-Funktionstests und Oberflächen-Komponententests (Vitest) abgedeckt, nicht jedoch durch die Verkettung im echten Browser. Das Ausführen in der CI fehlt, weil die Workflow-Datei mit dem verwendeten Zugang nicht geändert werden kann: Schritt `npm run build`, dann `bash e2e/run.sh` (Chromium vorinstalliert oder `npx playwright install chromium`).

Beim Aufbau fiel auf: Ein über `Tenant::factory()` angelegter Mandant ohne Provisionierung zeigt in der Kundenliste angelegte Kunden nicht an (fehlender Betriebsmodus); mit dem echten Anlegeweg (`tenant:create`) funktioniert es. Das ist ein Testdaten-, kein Produktfehler, wird hier aber festgehalten.
