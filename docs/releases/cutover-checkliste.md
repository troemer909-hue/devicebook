# Produktivsetzung (DB-112): Cutover-Checkliste, Rollback, Kommunikation

**Stand: nicht durchgeführt.** Voraussetzungen sind teils offen; die Abnahmekriterien („alle Release-Candidate-Issues geschlossen“, „Rollback getestet“) sind nicht erfüllt. Diese Liste ist die Arbeitsvorlage.

## A. Voraussetzungen (alle ☐ vor dem Termin)
- ☐ Strato-Produkt gebucht, Domain/DNS, TLS-Zertifikat (DB-001) – **offen**
- ☐ Server mit `provision.sh` eingerichtet, Ergebnis dokumentiert
- ☐ Deployment-Weg (DB-002) und Release-Tag festgelegt
- ☐ Sicherung läuft, **Wiederherstellungstest bestanden** und in `wiederherstellung.md` protokolliert (DB-106)
- ☐ Monitoring aktiv, Alarmweg getestet, externer Erreichbarkeitsdienst eingerichtet (DB-105)
- ☐ Penetrationstest ohne offene kritische/hohe Befunde (DB-107)
- ☐ Freigegebene ALVI-Vorlagen importiert (DB-108)
- ☐ Pilot abgenommen (DB-109)
- ☐ Datenschutzdokumente und Entscheidung zur KI-Übersetzung (DB-110); AVV mit Strato; falls KI aktiv: AVV Anthropic
- ☐ Lasttest auf dem Zielsystem (20 gleichzeitige Benutzer) (DB-103)
- ☐ Benutzerdokumentation liegt vor (DB-111), Betriebshandbuch geprüft

## B. Produktionsdaten und Zugänge
- ☐ `.env` auf dem Server erzeugt (Datenbank, Mail, Schlüssel; ggf. Anthropic/Bizzify) – **nie ins Repository**
- ☐ Erster Plattformadministrator: `platform:create-admin`; Mandant(en): `tenant:create`; zweiter Faktor eingerichtet
- ☐ E-Mail-Versand (SPF/DKIM/DMARC) getestet (`docs/betrieb/e-mail.md`)
- ☐ Datenübernahme der Pilotkunden: Probelauf, dann Echtlauf per Import; Fehlerbericht ausgewertet

## C. Zeitfenster und Ablauf
1. Termin mit Pilotkunden abstimmen (außerhalb der Nutzungszeit), Dauer und Ansprechperson nennen.
2. Sicherung der Zielumgebung (falls Daten vorhanden), Wartungsmodus.
3. Release einspielen (`betriebshandbuch.md` §2), Migrationen, Berechtigungssynchronisierung.
4. Smoke-Test: `monitor:check`, Anmeldung mit zweitem Faktor, Gerät öffnen, PDF erzeugen, Test-E-Mail, QR-Auflösung. (`bash e2e/run.sh` nur gegen eine Wegwerf-Instanz, nicht gegen Produktion.)
5. Freigabe durch Produktverantwortlichen („Go“), Wartungsmodus aus, Kunden informieren.

## D. Rollback-Plan
- **Auslöser:** Smoke-Test fehlgeschlagen, Datenfehler, Mandantenvermischung, Dauerfehler im Monitoring innerhalb der ersten 24 h.
- **Schritte:** Wartungsmodus → vorherigen Release-Stand → bei Datenproblem Datenbank und Dateien aus der Sicherung vor dem Cutover wiederherstellen (`restore.sh`) → Prüfung (`restore:verify`) → Kommunikation.
- **Test:** Rollback vorab auf Staging durchspielen und Dauer notieren: ☐ ______ min, Datum ______, durch ______ (**offen**).

## E. Kommunikation
Vorab (7 Tage, 1 Tag): Termin, Dauer, Auswirkungen, Ansprechperson. Danach: Abschlussmeldung, Hinweis auf Kurzanleitungen (`docs/handbuch`), Feedbackkanal. Bei Rollback: Mitteilung mit neuem Termin.
