# Mandantentrennung in der Entwicklung

Grundlage: [ADR 0002](../adr/0002-mandantentrennung.md). Code: `app/Tenancy/`.

## Neue Tabelle anbinden
1. Migration: `uuid('tenant_id')` mit Index, bei Kundendaten zusätzlich `uuid('organization_id')`. Eindeutigkeiten immer als `(tenant_id, …)`.
2. Modell: `use BelongsToTenant;` und, wenn es `organization_id` gibt, `use BelongsToOrganization;`.
3. Test: mindestens ein Isolationstest (Mandant B sieht keine Daten von Mandant A; bei Kundendaten zusätzlich Kunde B/Kunde A).

Der Architekturtest `tests/Architecture/TenancyRulesTest.php` schlägt fehl, wenn ein Modell mit `tenant_id` die Basisschicht nicht nutzt.

## Kontext
- Anfragen: Der Kontext wird nach der Anmeldung gesetzt (Issue „Benutzer, Anmeldung und Sitzungen“): `app(TenantContext::class)->set($tenantId, $organizationIds)`; `null` für `organizationIds` = alle Kunden des Mandanten.
- Ohne Kontext wirft jede Abfrage `MissingTenantContext`. Das ist gewollt.
- Hintergrundjobs: `use TenantAwareJob;`, beim Absenden `->captureTenant()` aufrufen.
- Systemkontext (Seeder, Konsolenbefehle, Plattformverwaltung): `runAsSystem('Grund', fn () => …)`. Jeder Eintritt wird protokolliert. Nicht für Anfragen von Benutzern verwenden.

## Verboten außerhalb von `app/Tenancy/`
`withoutGlobalScope(s)`, `DB::table`, `DB::select`, `DB::statement`, `DB::raw`, `DB::unprepared` – der Architekturtest prüft das. Berichte und Exporte laufen über Modelle.

## Massenoperationen
`insert()` setzt `tenant_id` selbst und lehnt fremde Werte ab. `upsert()` ist gesperrt. `update()` darf `tenant_id` nicht enthalten.

## Nicht durch Scopes abgedeckt
Cache-Schlüssel, Dateipfade (`tenants/{id}/…`), Suchindizes und Logs müssen die Mandanten-ID selbst enthalten.

## Tests
`Tests\Concerns\InteractsWithTenancy`: `actingInTenant($tenant, $organizationIds)` und `actingAsSystem()` für den Datenaufbau.
