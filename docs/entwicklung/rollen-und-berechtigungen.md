# Rollen und Berechtigungen (DB-015)

## Modell
- **Berechtigung** = `modul.aktion` (z. B. `users.manage`). Der Katalog entsteht im Code aus **Modul-Manifesten** und wird mit `php artisan permissions:sync` (auch im `DatabaseSeeder`) in die Tabelle `permissions` gespiegelt.
- **Standardrollen** (Konzept 16) stehen im Enum `SystemRole`, in der Tabelle `roles` mit `tenant_id = null`, `is_system = true`. Sie sind für alle Mandanten sichtbar und schreibgeschützt; ihre Rechte folgen exakt den Manifesten.
- **Mandanteneigene Rollen** (`tenant_id` gesetzt) setzen sich aus Berechtigungsbausteinen zusammen. Verwaltung über `App\Actions\Roles\RoleManager`.
- Zuweisung über `user_roles`. Personen in mehreren Mandanten haben je Mandant ein eigenes Benutzerkonto mit eigener Rolle.
- Abfrage: `$user->can('users.manage')` bzw. `$user->hasPermission(...)`; jede Berechtigung ist als Gate registriert.

## Neue Berechtigung registrieren
1. Klasse mit `App\Authorization\ModuleManifest` anlegen (Modulname, Aktionen, Standardvergabe je Rolle).
2. In `config/modules.php` unter `manifests` eintragen.
3. Übersetzungen in `lang/{de,en,ru,tr}/permissions.php` (Schlüssel `modul_aktion`) ergänzen; der Test `LangFilesTest`/`RolesAndPermissionsTest` erzwingt das.
4. `php artisan permissions:sync` (nach dem Deployment).

## Sicherheitsregeln
- Keine Rechteausweitung: vergeben oder zuweisen kann man nur, was man selbst besitzt.
- Plattformrechte (`platform.*`) nur für Plattformadministratoren; diese haben keine Mandantenrechte. Plattformrollen sind nicht an Mandantenbenutzer vergebbar, eigene Rollen können keine Plattformrechte enthalten.
- Der letzte Mandantenadministrator kann nicht entfernt werden; Rollen in Benutzung sind nicht löschbar.
- Eigene Rollen sind mandantengetrennt (`BelongsToTenantOrGlobal`). Ein Eintrag in `docs/entwicklung/mandantentrennung.md` ist nicht nötig, die Architekturprüfung kennt den Trait.

## Offen (folgende Issues)
Die Prüfung von Mandant, Kundenorganisation, Sichtbarkeit und Objektbezug (Policy-Schicht) folgt in DB-016; HTTP-Endpunkte zur Rollenverwaltung kommen mit der Administrationsoberfläche.
