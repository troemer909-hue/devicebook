# Gerätetypen mit Typversionen (DB-036)

- `device_types` (global oder mandanteneigen, Kategorie, Name, Beschreibung), `device_type_versions` (Nummer, Status, Quelle, Hinweise, freigebende Person und Datum) und `field_groups` (je Version, mit Reihenfolge). Felder (DB-037) und Fristenregeln (DB-042) hängen später an der Version.
- **Statusmodell** `ReleaseStatus`: Entwurf → freigegeben → zurückgezogen (ein Entwurf kann auch direkt zurückgezogen werden). Ein neuer Typ beginnt mit Version 1 als Entwurf.
- **Unveränderlichkeit:** Nur ein Entwurf ist änderbar (Quelle, Hinweise, Gruppen). Nach der Freigabe lehnt die API jede Änderung mit 422 ab; zusätzlich verhindert das Modell (`DeviceTypeVersion`) Änderungen außer dem Statuswechsel. Änderungen entstehen als **neue Version**: `POST /catalog/device-types/{id}/versions` legt einen Entwurf an, der die Gruppen der letzten freigegebenen Version übernimmt. Je Typ gibt es höchstens einen Entwurf; Versionsnummern werden nie wiederverwendet.
- **Kopie:** `POST /catalog/device-types/{id}/copy` leitet einen mandanteneigenen Typ ab (Version 1 als Entwurf aus der letzten freigegebenen Version, mit Quelle). Globale Typen und ihre Versionen sind für Mandanten nur lesbar.
- API unter `/api/v1/catalog/device-types`, `/catalog/device-type-versions/{id}` (Anzeigen, Ändern, Löschen eines Entwurfs, `approve`, `withdraw`, `groups`) und `/catalog/field-groups/{id}`. Die Sperre „Typ in Gebrauch“ ergänzt das Gerätemodul (DB-047).
- Isolation: Typ `tenant`; Fixtures `deviceType`, `version`, `group`.
