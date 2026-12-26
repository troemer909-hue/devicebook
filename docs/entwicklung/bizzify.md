# Bizzify-Anbindung (DB-097/098, Konzept 17.3)

**Wichtiger Vorbehalt:** Die Bizzify-Schnittstelle ist noch nicht gegen die tatsächliche Bizzify-API geprüft (offene Frage 21.1). Die Anbindung folgt einem **angenommenen Vertrag**; Pfade stehen in `config/integrations.php` (Umgebung `BIZZIFY_PATH_*`), Felder im Adapter `HttpBizzifyClient`. Vor dem Produktivbetrieb ist er mit Bizzify abzugleichen und ggf. anzupassen. Alles andere (Gate, Protokoll, Wiederholung, Vorschläge, Outbox) ist unabhängig davon.

Angenommener Vertrag (Bearer-Token aus `BIZZIFY_TOKEN`, Basis `BIZZIFY_BASE_URL`):
- `GET /contacts?search=` → `{"data":[{"id","name"}]}`
- `GET /serial-numbers` → `{"data":[{"id","serial_number","product_name","contact_id","sold_on"}]}`
- `POST /service-feedback` mit `{contact_id, reference, serial_number, completed_on, work_minutes}` → `{"data":{"id"}}`

## Regeln
- **Nur Eastcon:** verfügbar ist die Anbindung ausschließlich für den Mandanten aus `BIZZIFY_TENANT_ID`; jeder andere Mandant erhält 404 (Test). Zusätzlich muss der Mandantenadministrator sie aktivieren (`PUT /integrations/bizzify`), und die Zugangsdaten müssen in der Umgebung stehen. Ohne all das ist DeviceBook vollständig funktionsfähig; Aufrufe bei Ausfall ergeben 503 mit klarer Meldung, nichts anderes ändert sich.
- **Kontaktabgleich (DB-097):** `POST /integrations/bizzify/matches {organization_id}` liefert Kontakte nach Namensähnlichkeit; `PUT|DELETE /integrations/bizzify/links` speichert/löst die Bizzify-Kontakt-ID als externe Referenz (`external_references`, je Kontakt nur eine Organisation). Recht `organizations.manage`.
- **Importvorschläge (DB-098):** `POST /integrations/bizzify/pull` (und stündlich der Befehl `integrations:bizzify --pull`) holt verkaufte Seriennummern als Vorschläge (je externer Kennung einmal). **Es wird nichts automatisch angelegt:** `…/suggestions/accept` erzeugt das Gerät erst mit den Angaben der bestätigenden Person (Organisation, Gerätetyp, Standort); Verkaufsdatum und Seriennummer kommen aus dem Vorschlag; `…/dismiss` verwirft. Recht `devices.import`.
- **Rückmeldung (DB-098):** Wird ein Vorgang abgeschlossen, merkt DeviceBook eine Rückmeldung vor (`integration_outbox`, einmal je Vorgang) mit ausschließlich Kontakt-ID, Vorgangsreferenz, Seriennummer, Datum und Arbeitsminuten, **keine** Namen, Titel, Texte oder Adressen. Versand durch `integrations:bizzify --outbox` (alle 10 Minuten) mit Wiederholung nach 5 Min., 30 Min., 3 Std., 12 Std.; nach dem Limit „fehlgeschlagen“ und sichtbar (`GET …/outbox`), manuell erneut (`POST …/outbox/retry`).
- **Protokoll:** `integration_log` (Vorgang, Ergebnis, Versuche, HTTP-Status, gekürzte Fehlerart; nie Inhalte oder Token). Client wiederholt bei Verbindungsfehlern, 429 und 5xx, nicht bei 4xx.
- Offen: Abgleich mit der echten API; Webhooks von Bizzify (nur Abruf); Zuordnung von Bizzify-Produkten zu Katalogmodellen (Gerätetyp wählt die bestätigende Person); keine Oberfläche (DB-100).
