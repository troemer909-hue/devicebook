# Service Desk: Datenmodell und Statusautomat (DB-080)

Konzept Kapitel 12. Dieses Issue liefert Tabellen, Statusautomat und Kern-API; Nachrichten mit Anhängen (DB-081) und die Oberflächen (DB-082, DB-083) bauen darauf auf.

## Tabellen
`service_requests` (laufende Nummer je Mandant, Gerät, Priorität, Status, Zuständiger, Verweis auf den Ursprungsvorgang bei Wiedereröffnung), `service_status_changes` (Verlauf, nur anfügend), `service_messages` (Sichtbarkeit `customer` oder `internal`), `service_attachments` (Verweis auf das Dokumentenzentrum, Meldekennzeichen; Verhalten folgt mit DB-081), `work_orders` (dokumentierte Arbeiten), `service_counters` (Nummernvergabe je Mandant, damit sie nicht vom Kundenbereich des Benutzers abhängt). Alle mandanten- und kundengebunden.

## Statusautomat
Reine Tabelle in `App\Service\ServiceWorkflow` (ohne Framework). Statuswerte `new, query, in_progress, scheduled, in_work, awaiting_parts, review, completed, cancelled`. Akteursklassen: `customer` (Benutzer ohne `content.view_internal`), `tech` (Recht `service.work`), `leader` (Recht `service.manage`). Die Zeilen entsprechen Konzept 12.2; Ergänzungen, die dort offen waren:
- Kunden dürfen aus „neu“ und „Rückfrage“ stornieren und auf eine Rückfrage antworten (Übergang nach „in Bearbeitung“), sonst nichts.
- Der Service darf aus „Rückfrage“ stornieren; „Abschlussprüfung“ führt nur die Serviceleitung weiter.
- Stornierung und Rückgabe aus der Abschlussprüfung verlangen eine Begründung.
- Ein Tabellentest (`ServiceWorkflowTest`) prüft alle 9 × 9 × 3 Kombinationen.

## Vier-Augen-Prinzip
Mandanteneinstellung `service.four_eyes` (Standard an): Wer die Abschlussprüfung angestoßen hat, darf den Vorgang nicht selbst abschließen. Abschaltbar durch den Mandantenadministrator (Oberfläche für die Einstellung folgt).

## Wiedereröffnung
Abgeschlossene oder stornierte Vorgänge bleiben unverändert. Die Wiedereröffnung (Serviceleitung, Begründung Pflicht) legt einen neuen Vorgang mit Verweis (`reopened_from_id`) und Begründung an.

## API
`GET|POST /service-requests`, `GET /service-requests/{id}` (mit Verlauf, Nachrichten, Arbeiten), `POST …/transition`, `…/assign`, `…/reply`, `…/reopen`, `…/work-orders`. Rechte: `service.view|create|reply|manage|work`. Die Antwort nennt `allowed_transitions` für den anfragenden Benutzer, damit die Oberfläche nur erlaubte Übergänge zeigt. Interne Nachrichten und Arbeitsdokumentation sieht ein Kundenbenutzer nie; seine Antworten sind immer „für Kunden“.

## Offen
- Nachrichten-Endpunkte mit Anhängen, Virenscan und Meldefunktion (DB-081).
- Zuordnung von Wartungs-/Prüfprotokollen, Termin im Vorgang, Abschlussbericht.
- Einstellung `service.four_eyes` hat noch keine Oberfläche; Benachrichtigungen bei Statuswechsel fehlen.
- Keine SLA-Fristen (Konzept: nicht in 1.0).

## Nachrichten und Anhänge (DB-081)
- Nachrichten: `POST /service-requests/{id}/reply` (Sichtbarkeit `customer`|`internal`; Kundenbenutzer immer `customer`). Die Detailansicht liefert Kunden nur kundensichtbare Nachrichten.
- Anhänge: `POST /service-requests/{id}/attachments` (Multipart, optional `message_id`, `visibility`). Die Datei geht durch das Dokumentenzentrum (Inhaltsprüfung, Virenscan, Fassungen) am Gerät und wird zusätzlich mit dem Vorgang verknüpft. Ein Anhang ist so sichtbar wie seine Nachricht; interne Anhänge blendet der Sichtbarkeitsbereich für Kundenbenutzer aus. Abruf über den bestehenden Dokumenten-Download.
- Hinweis zu Patienten- und Behandlungsdaten: `attachment_notice` in der Detailantwort (vier Sprachen).
- Meldefunktion: `POST /service-attachments/{id}/report` (Begründung Pflicht) sperrt die Auslieferung sofort (Status „blocked“, HTTP 423); die Datei bleibt zur Klärung erhalten, das Ereignis steht im Audit-Log.
- Offen: keine Benachrichtigung der Serviceleitung bei einer Meldung; Aufheben der Sperre nach Klärung ist nicht vorgesehen (neue Datei hochladen).

## Abschlussbericht und verknüpfte Protokolle (DB-085)
- `POST /service-requests/{id}/linked-tasks` verknüpft eine abgeschlossene Wartung oder Prüfung desselben Geräts mit dem Vorgang (Recht `service.work`, nur solange der Vorgang offen ist). Die Detailantwort nennt `linked_tasks`.
- Protokolltyp `service_report` (über `POST /devices/{device}/reports`, wie die übrigen Protokolle): nur für **abgeschlossene** Vorgänge, deshalb unveränderlich. Inhalt: Kopfdaten, Anfrage, durchgeführte Arbeiten, verknüpfte Protokolle, Ergebnis, Hinweis ohne Rechtskonformitätsaussage; nie interne Nachrichten. In vier Sprachen, Sichtbarkeit immer „für Kunde“.
- Nach der Erzeugung erscheint der Bericht als Anhang im Vorgang und in der Geräteakte (Dokumentenzentrum), und der Betreiber erhält eine Nachricht im Vorgang (Rückmeldung). Gleiche Eingabe ergibt denselben Bericht; die Rückmeldung entsteht nur einmal je Dokument.
- Korrektur: Ein abgeschlossener Vorgang ändert sich nicht. Eine Korrektur läuft über die Wiedereröffnung als neuer Vorgang mit eigenem Bericht; Fassungen desselben Vorgangs entstehen nur bei anderer Sprache.
- Offen: Der Bericht enthält keine Fotos aus dem Vorgang; die Rückmeldung ist eine Nachricht im Vorgang, keine E-Mail (Benachrichtigungen folgen mit DB-088/089).

## Termine (DB-084)
- Tabelle `appointments` (UTC). Service schlägt vor (`POST /service-requests/{id}/appointments`, Recht `service.work`), Betreiber oder Service bestätigt (`POST /appointments/{id}/confirm`), Verschieben (`PATCH`, nur Service) setzt auf „vorgeschlagen“ zurück, Absagen mit Begründung (`…/cancel`, auch Kunde). Liste `GET /appointments?from&to&technician_id&status`; im Vorgang erscheinen die offenen Termine unter `appointments`.
- **Doppelbuchungen:** Die Antwort enthält `conflicts` (überschneidende, nicht abgesagte Termine desselben Technikers). Es wird gewarnt, nicht verhindert; Kunden sehen `conflicts` nie.
- **Benachrichtigung:** Jede Änderung löst das Ereignis `ServiceAppointmentChanged` aus (proposed, rescheduled, confirmed, cancelled) und steht im Audit-Log. Der Versand an Beteiligte folgt mit dem Notification Center (DB-088).
- Der Termin ändert den Status des Vorgangs nicht; „Termin geplant“ setzt der Service weiterhin selbst.
- Offen: iCal-Export (im Issue optional) ist nicht gebaut; Erinnerungen folgen mit DB-088.
