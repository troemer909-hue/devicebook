# Alpha 3 – Geräteakte (Stand)

Meilenstein „Alpha 3“ (#47–#63) ist umgesetzt: Geräte (Modell, API, Liste, Geräteakte), Komponenten, Betriebsstatus und Sperre, QR-Token und Etiketten-PDF, QR-Scan, Dokumentenzentrum mit Virenscan und Quarantäne, Dokumente in der Geräteakte, CSV-Import und -Export (Backend und Oberfläche), Übergabe-Assistent (Backend und Oberfläche), Installation und Einweisung (Backend).

## Geprüft
Backend 402 Tests (inkl. Isolations- und Architekturtests, SQLite und MariaDB in der CI), Frontend 179 Tests, Typecheck, Build, Pint; alle CI-Jobs grün.

## Bekannte Lücken
- Der Tab „Installation“ der Geräteakte zeigt noch einen Platzhalter; #63 umfasst nur das Backend.
- Offene Vorgänge als Übergabe-Sperre und ein Verantwortlichen-Feld am Gerät folgen mit Service/Wartung.
- `UiSelect` zeigt keine Fehlermeldung (betrifft Organisation/Typ im Import-Assistenten).
- Kein Test im echten Browser; ClamAV-Verfügbarkeit bei Strato offen.
