# Geräteübergabe (DB-061)

Ablauf nach Konzept 5.2, nur für die Serviceorganisation (`devices.handover`: Mandantenadmin, Serviceleitung).

- `GET /api/v1/devices/{id}/handover`: Vorschau mit Kategorien (Voreinstellung, Pflicht, Anzahl der Datensätze) und offenen Vorgängen.
- `POST /api/v1/devices/{id}/handover`: `target_organization_id`, `handover_date`, `reason` (`sale|move|other`), `site_id` (Pflicht, gehört zum Zielkunden), optional `room_id`, `department_id`, `categories` (Kategorie => bool), `open_items` (`block` Standard | `transfer`), `note`. Antwort 201 mit dem neuen QR-Token im Klartext (`qr_token`, nur jetzt verfügbar).
- `GET /api/v1/device-handovers[?device_id=]`, `GET /api/v1/device-handovers/{id}`: Archivkopien. Der Vorbesitzer sieht seine Archivkopie samt zurückbehaltenen Dokumenten (Download über die üblichen Dokumentrouten); den Übernehmer sieht nur die Serviceorganisation.

Kategorien (Voreinstellung in Klammern): Stammdaten/technische Werte/Statusverlauf (immer), Komponenten (ja; sonst Verknüpfungen beenden, Komponenten bleiben beim Vorbesitzer), Herstellerdokumente und Konformitätsnachweise (ja), Berichte und Nachweise zu Wartung/Prüfung/Service (ja), Kaufmännisches: Kaufdatum, Rechnungen, Lieferscheine (nein), Personenbezogenes (nein, noch ohne Daten).

Alles geschieht in einer Transaktion: Zuordnung neu (Historie des Vorbesitzers bleibt), alte QR-Token stillgelegt und neuer ausgestellt, Audit-Eintrag `device.handed_over`. Offene Vorgänge (Registrierung über `config/handover.php` → `blockers`) blockieren die Übergabe oder werden mit `open_items=transfer` übergeben. Außer Betrieb genommene Geräte werden nicht übergeben. Die Verantwortlichen werden mit dem Standort des Zielkunden neu geregelt; ein eigenes Verantwortlichen-Feld am Gerät gibt es noch nicht.
