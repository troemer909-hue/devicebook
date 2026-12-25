# Policy-Schicht (DB-016)

Jeder Zugriff auf ein Objekt läuft durch eine Policy, die von `App\Policies\BasePolicy` erbt (Konzept 22.4). Die Basis prüft in dieser Reihenfolge:

1. **Berechtigung** der Rolle für Modul und Aktion (`users.view`, `users.manage` …). `view`/`viewAny` → `*.view`, alles andere → `*.manage`.
2. **Mandant**: `tenant_id` des Objekts = Mandant des Benutzers (Plattformadministratoren nie).
3. **Kundenorganisation**: bei Benutzern mit zugewiesenen Kunden muss `organization_id` zu den Zuweisungen gehören.
4. **Sichtbarkeit**: interne Objekte nur mit `content.view_internal`.
5. **Objektbezug** (Standort, Zuweisung): Hook `objectRelation()`, Standard erlaubt.

Zusätzlich filtern die Global Scopes beim Laden (`TenantScope`, `OrganizationScope`, `VisibilityScope`), die Policy ist die zweite Verteidigungslinie für direkt geladene Objekte.

## Neues Modul anbinden
```php
class DevicePolicy extends BasePolicy
{
    protected function module(): string { return 'devices'; }
    // optional: objectRelation() für Standort-/Zuweisungsbezug
}
// AppServiceProvider::boot()
Gate::policy(Device::class, DevicePolicy::class);

// Modell
use BelongsToTenant, BelongsToOrganization, HasVisibility; // Spalte visibility: 'internal' | 'customer_visible'

// Controller (dünn)
$this->authorize('view', $device);          // Objekt
$this->authorize('viewAny', Device::class); // Liste
```

## Routen
Jede Route unter `/api/` trägt eine Zugriffsregel: `can:modul.aktion`, `access:authenticated` oder `access:public`. Sonst schlägt `tests/Architecture/PolicyCoverageTest.php` fehl. Mandantenmodelle ohne Policy auf Basis von `BasePolicy` lassen den Test ebenfalls fehlschlagen (Ausnahmen nur in der Liste `OHNE_POLICY` mit Begründung).

## Sichtbarkeit
Neue Inhalte sind standardmäßig `internal`. Ohne angemeldeten Benutzer (außerhalb des Systemkontexts) sind nur Inhalte „für Kunde sichtbar“ lesbar. Die Berechtigung `content.view_internal` haben Mandantenadministrator, Serviceleiter und Techniker.

## Hinweis zu den Tests
`tests/Architecture` ist jetzt eine eigene Test-Suite in `phpunit.xml`. Bis DB-016 wurde das Verzeichnis nicht ausgeführt, die Architekturregeln aus DB-012 liefen also nicht. Sie bestehen.
