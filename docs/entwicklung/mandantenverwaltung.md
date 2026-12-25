# Mandantenverwaltung durch die Plattformverwaltung (DB-024)

## Grundsatz
Die Plattformverwaltung (Benutzer mit `is_platform_admin`, Rolle `system_admin`, `tenant_id = null`) sieht und ändert **nur Verwaltungsdaten**: Stammdaten, Status, Lizenz, Betriebsart. Sie hat keine Mandantenrechte (`PermissionRegistry::isPlatformKey`) und keinen Mandantenkontext. Jeder Zugriff auf Mandantendaten (Benutzer, Kunden, Geräte, Protokoll) scheitert mit 403; ein fehlender Kontext in Code-Pfaden wird als 403 beantwortet und im Log vermerkt. Ausnahme ist allein der zeitlich begrenzte, freigegebene Support-Zugriff (DB-026).

## Endpunkte (alle `can:platform.manage_tenants`)
| Methode und Pfad | Zweck |
| --- | --- |
| `GET /api/v1/platform/tenants` | Mandantenliste (ohne Benutzer-/Kundendaten) |
| `POST /api/v1/platform/tenants` | Mandant anlegen, optional Lizenz, ersten Mandantenadministrator einladen |
| `GET/PATCH /api/v1/platform/tenants/{tenant}` | ansehen; Name und Standardsprache ändern (die Kennung bleibt stabil) |
| `POST .../suspend`, `POST .../activate` | sperren (beendet alle Sitzungen) / entsperren |
| `PUT .../license`, `POST .../license/renew` | Lizenz zuweisen / Ablaufdatum verlängern (`null` = unbefristet) |
| `POST .../admins` | weiteren Mandantenadministrator einladen |

## Was die Anlage erzeugt
- Mandant mit eindeutiger Kennung (aus dem Namen; bei Doppelung mit Zufallsanhang), Land derzeit nur `DE`.
- **Standardeinstellungen** aus `config/tenant.php` in `tenant_settings`. Die fachlichen Werte sind Platzhalter bis zur Festlegung durch die Fachmodule.
- **Standardrollen**: sie sind global (`roles.tenant_id = null`) und stehen dem Mandanten sofort zur Verfügung; der erste Benutzer erhält `tenant_admin`.
- Betriebsart `own_operation`: genau eine Organisation „Eigener Betrieb“.
- Lizenz (wenn `plan` angegeben) und Einladung des ersten Administrators in der Sprache des Mandanten (Zugriff auf alle Kunden).
- Audit-Einträge (`tenant.created`, `license.assigned`, `role.assigned`, `user.invited`) mit Mandantenbezug, damit der Mandant sie in seinem Protokoll sieht.

## Sperren
Ein gesperrter Mandant: Anmeldung scheitert, bestehende Sitzungen werden gelöscht, und jede weitere Anfrage mit alter Sitzung antwortet 403 (`SetTenantContext`). Entsperren stellt den Zugang wieder her.

## Konsole
```
php artisan platform:create-admin "Name" mail@domain.example      # erster Plattformadministrator (Einladung per Mail)
php artisan tenant:create "Muster Service" "Erika Muster" erika@muster.example --plan=voll --locale=de [--mode=own_operation] [--expires=2027-12-31]
php artisan tenant:status <slug> suspend|activate
php artisan license:assign <slug> <plan> [--expires=YYYY-MM-DD] [--module=name ...]
```
Die Konsole schreibt Audit-Einträge ohne Benutzerbezug.

## Isolationsnachweis
Katalogtyp `platform`: `IsolationSuiteTest::test_plattformrouten_weisen_mandantenbenutzer_ab` ruft jede Plattformroute mit Mandantenadministratoren (eigener und fremder Mandant) und einem Kundenadministrator auf; alle müssen abgewiesen werden und dürfen den Mandantennamen nicht verraten. `TenantAdministrationTest` zeigt das Verhalten für Plattformadministratoren.
