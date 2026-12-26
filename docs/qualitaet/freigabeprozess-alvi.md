# ALVI-Katalog: Fachfreigabe (DB-108) – Prozess und Stand

**Stand: nicht erledigt.** Es existiert kein fachlich freigegebener ALVI-Inhalt im Repository, und die Abnahmekriterien können erst mit einer fachkundigen Person erfüllt werden. Inhalte (ALVI-Texte, Prüfintervalle, Vorlagen) dürfen nur aus freigegebenen Quellen kommen (Projektregel 9).

## Vorgesehener Ablauf
1. Fachkundige Person (Name, Qualifikation) und Quelle (Norm/Hersteller/Behörde, Fassung, Datum) je Paket festlegen.
2. Paket als Katalogpaket vorbereiten (`docs/entwicklung/katalogpakete.md`): Inhalte mit Quellenangabe.
3. Freigabe dokumentieren: **Person, Datum, Quelle** am Paket vermerken.
4. Erst danach finaler Import (`catalog:import-pack`); Entwurfsvorlagen werden zurückgezogen.
5. Fortlaufend: Änderungen an einer Vorlage erzeugen eine neue Fassung mit neuer Freigabe.

## Technische Absicherung (vorhanden)
Katalogobjekte und Checklistenfassungen haben einen Freigabestatus; nur freigegebene Fassungen werden für Wartung und Prüfung verwendet (siehe `checklisten.md`, `geraetetypen.md`). Ein zusätzlicher Nachweis „alle produktiv genutzten Vorlagen tragen einen Freigabevermerk mit Person, Datum, Quelle“ ist als Prüfung noch nicht automatisiert und bleibt offene Aufgabe.

## Freigabeliste (auszufüllen)
| Paket / Vorlage | Quelle (Fassung) | Freigebende Person | Datum | Importiert am |
| --- | --- | --- | --- | --- |
