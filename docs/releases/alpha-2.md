# Alpha 2 – Kataloge und Designer (Stand)

Meilenstein „Alpha 2“ (#33–#46) ist umgesetzt: Standorte, Hersteller/Marken/Kategorien, Gerätetypen mit Typversionen, Felddefinitionen und Designer, dynamisches Gerätefeld-Formular, Modelle/Varianten/Revisionen/Herstellerdokumente, Gerätekatalog, Fristenregeln und reine Fristberechnung, Typmigration, Eingabesprache je Inhalt, Katalogpaket-Importformat (ALVI-Entwurfsdaten).

## Geprüft
Backend 402 Tests (inkl. Isolations- und Architekturtests, SQLite und MariaDB in der CI), Frontend 179 Tests, Typecheck, Build, Pint. Alle drei CI-Jobs grün.

## Bewusst nicht Teil von Alpha 2
- Keine Prüfung im echten Browser; Oberflächen sind nur per Komponententest abgesichert.
- Keine echten ALVI- oder Prüffristdaten: Fachinhalte brauchen eine Fachperson (#79, #108). Fristen und Sollwerte nennen immer ihre Quelle.
- Gelieferte Vorarbeit aus späteren Meilensteinen: Dokumentenzentrum, QR/Etiketten, Import/Export, Übergabe, Installation/Einweisung, Checklisten-Backend (#46–#64).

## Offene Entscheidungen
ADR 0001–0003 freigeben; Spike-Verzeichnis `docs/adr/0002-spike` löschen; Aufbewahrungsfrist Einweisungen (Platzhalter 5 Jahre); Strato/Domain (#1–#3), ClamAV-Verfügbarkeit.
