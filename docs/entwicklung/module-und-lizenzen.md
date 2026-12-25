# Modulverwaltung und Lizenzen (DB-022, DB-023)

## Modul-Manifest
Ein Modul ist eine Klasse, die `App\Authorization\ModuleManifest` (Berechtigungen, Standardrollen) bzw. `App\Modules\ModuleDefinition` (zusätzlich Version, Abhängigkeiten, Ereignisse, „nur für Serviceorganisationen“) implementiert und in `config/modules.php` unter `manifests` eingetragen wird. Kernmodule stehen als Array unter `core` und sind immer aktiv.

Das `ModuleRegistry` prüft beim Start: unbekannte Abhängigkeiten, **Zyklen** (Fehlermeldung mit Pfad), doppelte Namen, Kernmodule dürfen nicht von optionalen abhängen.

## Wirksamkeit eines Moduls je Mandant
Ein optionales Modul ist wirksam, wenn **alle** zutreffen:
1. in `tenant_modules` aktiviert (durch einen Benutzer mit `settings.manage`),
2. die Lizenz deckt es ab und ist gültig (`starts_at` erreicht, `expires_at` nicht überschritten),
3. die Betriebsart erlaubt es (Service-Module nicht im Eigenbetrieb),
4. alle Abhängigkeiten sind wirksam.

Folgen eines nicht wirksamen Moduls:
- Routen mit `module:<name>` antworten **404**.
- Seine Berechtigungen entfallen aus `permissionKeys()` und damit aus `/me` → die Navigation (rechtegesteuert) zeigt sie nicht, `can:`-Prüfungen scheitern.
- `/me` liefert `modules` (wirksame Modulnamen) und `tenant.operating_mode`.

Neue Modulroute: `->middleware(['auth:sanctum', 'tenant.context', 'access:authenticated', 'module:devices', 'can:devices.view'])`.

## Aktivierung
`GET /api/v1/modules` (`settings.view`), `POST /api/v1/modules/enable|disable` mit `{ "module": "name" }` (`settings.manage`). Aktivieren prüft Lizenz, Betriebsart und Abhängigkeiten (Fehlermeldung nennt die fehlenden Module); Deaktivieren scheitert, solange ein wirksames Modul davon abhängt. Beides wird im Audit-Log festgehalten (`module.enabled`, `module.disabled`).
Läuft die Lizenz ab, bleibt die Aktivierung gespeichert, das Modul ist aber nicht wirksam; mit der Verlängerung ist es **ohne erneute Aktivierung** wieder da. Es gibt keine Karenzzeit.

## Lizenzen
- Tabellen `licenses` (eine je Mandant: Paket, Beginn, Ende oder unbefristet) und `license_features` (freigeschaltete Module).
- Pakete in `config/licenses.php` (`basis` ohne optionale Module, `voll` mit allen). Der Zuschnitt der Pakete ist offen (Konzept 21.5).
- Vergabe und Verlängerung durch die Plattformverwaltung über `LicenseManager` (`assign`, `renew`; Audit `license.assigned`, `license.renewed` im Mandantenprotokoll). Endpunkte und Konsolenbefehle folgen mit der Mandantenverwaltung (DB-024).
- **Eigenbetrieb** (`tenants.operating_mode = own_operation`): Module mit `isServiceOnly()` sind nicht verfügbar; das Frontend blendet Kundenfunktionen aus.

## Tests
`InteractsWithModules::useModules([...])` registriert Test-Manifeste (`tests/Support/Modules`) zur Laufzeit. Nach Änderungen an Lizenz/Betriebsart in langlebigen Prozessen: `ModuleManager::forget($tenantId)` (die Modelle `Tenant` und `LicenseManager` tun das selbst).
