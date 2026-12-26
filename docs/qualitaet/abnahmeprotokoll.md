# Abnahmeprotokoll Version 1.0 (DB-113, Konzept Kapitel 19)

**Gesamtstand: Abnahme nicht möglich/nicht erteilt.** Funktional ist ein großer Teil automatisiert belegt (Backend 510 Tests, Frontend 251 Tests, alle in der CI grün). Nicht-funktionale Kriterien und Fachfreigaben sind offen. Dieses Protokoll belegt je Kriterium den Stand; die Abnahme selbst erteilt der Produktverantwortliche.

Legende: ✔ belegt (automatisiert) · ◐ teilweise belegt · ✖ offen. Nachweisstand = Commit `5f7acad`, CI grün.

## Funktional
| Nr. | Kriterium (Kurzform) | Stand | Beleg / Lücke |
| --- | --- | --- | --- |
| F1 | Zwei Mandanten getrennt, auch über IDs, Suche, Berichte, Exporte, Downloads | ✔ | `tests/Isolation` (Katalog über alle Endpunkte, Probe mit Fremdmandant), `tests/Architecture`; `docs/entwicklung/isolationstests.md` |
| F2 | Kundenbenutzer sehen nur eigenen Kunden; interne Notizen/Dokumente unsichtbar | ✔ | Isolationstests (Fremdkunde-Angreifer), Sichtbarkeitstests Dokumente/Service |
| F3 | Mitarbeiter nur zugewiesene Kunden; Prüferzugang endet zum Ablauf und bei Widerruf | ✔ | `TemporaryAccessTest`, Isolationstests mit zugewiesenem Umfang |
| F4 | Übergabe-Assistent (Historie, Archivkopie, neuer QR, Kunde kann nicht auslösen); Wechsel der Serviceorganisation per Export/Import | ◐ | Übergabe: `tests/Feature` Übergabe (✔). **Wechsel zu anderer Serviceorganisation per Export/Import: nicht als Ablauf getestet** |
| F5 | Neuer Gerätetyp ohne Codeänderung; neue Typversion lässt Bestand unverändert | ✔ | Gerätetyp-/Versionstests |
| F6 | ALVI-Modell und branchenfremdes Referenzgerät erfassbar | ◐ | Technisch (Katalog, Felder); ALVI-Fachinhalt fehlt (DB-108) |
| F7 | Import mit Probelauf/Fehlerbericht, Identifikation, Standort, Dokumente | ✔ | Import-, Dokumententests |
| F8 | QR öffnet Geräteakte nach Anmeldung und Prüfung; sonst keine Daten | ✔ | QR-Auflösungstests |
| F9 | Wartung/Prüfung mit freigegebenen versionierten Vorlagen, PDF | ◐ | Technisch ✔; **freigegebene Fachvorlagen fehlen (DB-108)** |
| F10 | Fristberechnung, Erinnerungen, Überfälligkeit, Termin getrennt; Fristen- und Betriebsstatus getrennt | ✔ | Fristen-/Statustests, Architekturtest zum Betriebsstatus |
| F11 | Servicefall von Anfrage bis Abschlussbericht, nur erlaubte Übergänge | ◐ | Ablauf ✔; **Servicebericht-PDF/Anhangs-UI unvollständig** |
| F12 | Garantien, Komponentengarantien, Ablaufhinweise, keine Doppelversendung | ✔ | Garantie- und Benachrichtigungstests |
| F13 | Geräte- und Dokumentendaten exportierbar | ✔ | Export-/Berichtscenter-Tests |
| F14 | Dokumente versioniert; Änderungen und Zugriffe (inkl. Support) im Audit-Log | ✔ | Audit-/Dokumenten-/Support-Tests |
| F15 | ALVI-Vorlagen fachlich freigegeben und dokumentiert | ✖ | `freigabeprozess-alvi.md`, benötigt Fachperson |
| F16 | Alle Systemtexte in de/en/ru/tr, Sonderzeichen in Anzeige/Suche/Sortierung/PDF, Sprache wählbar | ◐ | Schlüsselgleichheit erzwungen (`locales.test.ts`, Backend-Sprachtests), Sprachwahl ✔; **Sonderzeichen in Suche/Sortierung/PDF nicht gesondert nachgewiesen** |
| F17 | KI-Übersetzung nur auf Anforderung, gekennzeichnet, ohne Dateien, je Mandant abschaltbar | ✔ | Übersetzungstests; Aktivierung offen (DB-110) |
| F18 | Bizzify nur für Eastcon-Mandant, Wiederholung; DeviceBook läuft ohne | ◐ | Tests ✔; **Schnittstellenvertrag angenommen, nicht gegen echte API geprüft** |

## Nicht-funktional
| Nr. | Kriterium | Stand | Beleg / Lücke |
| --- | --- | --- | --- |
| N1 | Performance 50.000 Geräte, 20 gleichzeitige Benutzer, Median < 500 ms | ◐ | `performance.md`: 50.000 Geräte, Median ≤ 116 ms, **ohne Gleichzeitigkeit, nicht auf Zielsystem** |
| N2 | PWA, Desktop, Berechtigungen auf definierten Zielgeräten/Browsern (Testmatrix) | ✖ | Nur Chromium; keine Testmatrix, keine Lighthouse-Messung |
| N3 | Barrierefreiheit WCAG 2.1 AA (Stichprobe) | ◐ | `barrierefreiheit.md`: automatisiert, keine manuelle Prüfung, Kontrast nur auf öffentlichen Seiten |
| N4 | Restore-Test erfolgreich, RPO/RTO festgelegt | ✖ | Skripte und Prüfbefehl vorhanden; Test auf Zielsystem offen; Zielwerte nur Vorschlag |
| N5 | Penetrationstest ohne offene kritische/hohe Befunde | ✖ | Nur Vorbereitung (`pentest-vorbereitung.md`) |
| N6 | Datenschutz: Verzeichnis, Löschkonzept, AVV | ✖ | Technische Grundlagen vorhanden; Dokumente offen (`datenschutz-status.md`) |
| N7 | Pilot durch Pilotkunde und Techniker abgenommen | ✖ | `pilotbetrieb.md`: nicht begonnen |

## Zusammenfassung
Belegt: 11 von 18 funktionalen Kriterien vollständig, 6 teilweise, 1 offen; von 7 nicht-funktionalen sind 0 vollständig belegt (2 teilweise, 5 offen). Die Zählung folgt der Tabelle und ist bewusst streng.

## Abnahme
| Rolle | Name | Datum | Entscheidung (Abnahme / mit Auflagen / abgelehnt) | Unterschrift |
| --- | --- | --- | --- | --- |
| Produktverantwortlicher | | | | |
| Betriebsverantwortlicher | | | | |
