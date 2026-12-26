# Versionierte Checklisten (DB-064)

Backend; Durchführung (DB-065) und Oberfläche folgen.

- Tabellen `checklists` (je Gerätetyp, optional je Modell; Art maintenance|inspection|calibration|other), `checklist_versions`, `checklist_items`. Mandantengebunden; Rechte wie der Katalog (`catalog.view` / `catalog.manage`).
- Punkttypen: `yes_no`, `text`, `measurement`, `photo`. Ein **Messwert** braucht Einheit, Sollwert (Nennwert und/oder Bereich min/max) und eine **Sollwertquelle** (Art manufacturer|standard|internal plus Angabe). Ohne Quelle ist er nicht speicherbar. Die Quellen trägt die Fachperson ein; das System liefert keine Sollwerte.
- Ablauf wie bei Fristenregeln: Version 1 entsteht als Entwurf, Punkte werden als vollständige Liste ersetzt (`PUT …/items`), Freigabe (`approve`, hält Freigebenden und Zeitpunkt fest) macht Version und Punkte unveränderlich – auch auf Modellebene (`LogicException`). Änderungen entstehen über `POST /catalog/checklists/{id}/versions` (kopiert die Punkte, höchstens ein Entwurf). Zurückziehen sperrt die Version für neue Durchführungen (`usable=false`), die Historie bleibt.
- Durchführungen referenzieren genau eine freigegebene Version (`ChecklistVersion::isUsable`); Fremdschlüssel sind `restrict`, damit eine bereits durchgeführte Checkliste nicht gelöscht werden kann.
- Endpunkte: `GET|POST /catalog/checklists`, `GET|PATCH|DELETE /catalog/checklists/{id}`, `POST …/versions`, `GET|PATCH|DELETE /catalog/checklist-versions/{id}`, `PUT …/items`, `POST …/approve|withdraw`.
