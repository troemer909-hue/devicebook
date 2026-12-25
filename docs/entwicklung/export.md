# CSV-Export von Gerätelisten (DB-060)

- `GET /api/v1/exports/columns` liefert die wählbaren Spalten: feste Spalten und die dynamischen Felder (`field:<schlüssel>`), die der Benutzer sehen darf. Ohne `content.view_internal` fehlen interne Felder.
- `POST /api/v1/exports/devices` (`columns`, `filters` wie in der Geräteliste) legt einen Export an (202) und startet den Job `GenerateDeviceExport`. Der Job läuft mit den Rechten der anfordernden Person: nur sichtbare Geräte (`visibleTo`), nur sichtbare Felder.
- `GET /api/v1/exports/{id}` zeigt Status, `GET /api/v1/exports/{id}/download` liefert die CSV (UTF-8 mit BOM, Trennzeichen `;`, Formelinjektion entschärft). Die Datei liegt privat und ist `EXPORT_RETENTION_HOURS` (Standard 24) abrufbar, danach 410; `exports:purge` löscht sie stündlich.
- Berechtigung `devices.export` (Mandantenadmin, Serviceleitung, Kundenadmin, Standortverantwortliche). Abruf nur für die erstellende Person und Rollen mit `devices.release`.
- Audit: `export.created` (Zeilen, Spalten) und `export.downloaded`. Grenze: `EXPORT_MAX_ROWS` (Standard 50000).
- Sicherheitsnachbesserung: Auch `DeviceResource` (Werte) und die Feldsuche/-filter berücksichtigen nun die Feldsichtbarkeit (`VisibleFieldKeys`).
