# Audit-Log (DB-018)

Nur anfügbares Protokoll (Konzept 17.5). Tabelle `audit_events`, Modell `App\Audit\AuditEvent`, einziger Schreibpfad `App\Audit\AuditLogger`.

## Protokollieren
```php
app(AuditLogger::class)->record(AuditEventType::ExportCreated, $subjectOrNull, ['rows' => 120]);
```
Benutzer, Mandant, Organisation, IP und User-Agent werden automatisch ergänzt. Felder, deren Name `password`, `token`, `secret`, `remember` oder `authorization` enthält, werden als `[redacted]` gespeichert (`config/audit.php`).

Für Modelle: Trait `App\Audit\LogsChanges` protokolliert Anlegen, Ändern (alte/neue Werte) und Löschen; versteckte Felder (`$hidden`) und `$auditExclude` bleiben draußen.

## Bereits protokolliert
Anmeldung, fehlgeschlagene Anmeldung (unbekannte Adressen ohne Adresse), Sperre, Abmeldung, Passwort zurückgesetzt/geändert, Einladung, Rollen anlegen/ändern/löschen/zuweisen/entziehen. Die Ereignisarten für Support-Zugriff, Dokumentendownload, Export, Statusänderung und Sperre/Freigabe sind angelegt; die jeweiligen Module rufen `record()` bei ihrer Einführung auf (Pflicht im Issue des Moduls).

## Unveränderlich
- Modell und Builder werfen bei update/delete/upsert/increment (`LogicException`).
- Einziger Löschpfad: `php artisan audit:purge` (täglich 03:30) entfernt Einträge nach `AUDIT_RETENTION_DAYS` (Standard 3650 Tage) und protokolliert das selbst.
- Der Test `AuditLogTest` verhindert weitere Pfade in `app/`.

## Sichtbarkeit
`AuditScope`: Mandantenkontext sieht nur den eigenen Mandanten, Kundenbenutzer zusätzlich nur ihre Organisationen. Plattformeinträge (ohne Mandant) nur im Systemkontext. Ohne Kontext nichts.

## Datenbankrechte (Betrieb)
Die Anwendung soll Audit-Einträge auch auf Datenbankebene nicht ändern können. Empfehlung für MariaDB: zwei Benutzer.
```sql
-- Anwendung (Normalbetrieb): darf anfügen und lesen, nicht ändern oder löschen
GRANT SELECT, INSERT ON devicebook.audit_events TO 'devicebook_app'@'%';
-- Alle anderen Tabellen wie üblich: SELECT, INSERT, UPDATE, DELETE
-- Aufbewahrung (nur für audit:purge, z. B. eigener Cronjob mit separater .env):
GRANT SELECT, INSERT, DELETE ON devicebook.audit_events TO 'devicebook_purge'@'localhost';
```
Hinweis: Migrationen laufen mit einem dritten Benutzer mit Strukturrechten. Der Planer führt `audit:purge` mit den Rechten der Anwendung aus; dann entweder dem Anwendungsbenutzer DELETE auf `audit_events` geben (Schutz nur auf Anwendungsebene) oder den Befehl mit dem Purge-Benutzer starten. Entscheidung gehört zum Serveraufbau (DB-001).

## Ansicht und API (DB-020)
- `GET /api/v1/audit-events` (Berechtigung `audit.view`): Filter `actor` (Teil der Adresse), `event`, `from`, `to`, `subject_type`, `subject_id`, Paginierung (`per_page` bis 100), Antwort enthält `event_types` mit übersetzten Bezeichnungen.
- `GET /api/v1/audit-events/export`: CSV (UTF-8 mit Kennung, Trennzeichen `;`, höchstens 50 000 Zeilen, Formelzeichen am Zellanfang werden entschärft). Der Export wird selbst als `export.created` protokolliert.
- **Wer sieht was:** Mandantenadministrator den ganzen Mandanten. Benutzer mit zugewiesenen Kunden sehen Einträge zu ihren Organisationen und Einträge von Benutzern, die ausschließlich in diesen Organisationen arbeiten; Benutzer, die auch für andere Kunden zuständig sind, bleiben unsichtbar.
- Frontend: Seite `/protokoll` (`pages/audit/AuditPage.vue`) mit Filtern, Tabelle, Blättern und CSV-Export über denselben Filter.
