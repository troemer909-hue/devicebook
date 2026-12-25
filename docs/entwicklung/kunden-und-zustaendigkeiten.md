# Kundenorganisationen und Zuständigkeiten (DB-025)

## Endpunkte
| Methode und Pfad | Recht | Zweck |
| --- | --- | --- |
| `GET /api/v1/organizations`, `GET .../{organization}` | `organizations.view` | nur Kunden, auf die der Benutzer Zugriff hat; andere antworten 404 |
| `POST /api/v1/organizations` | `organizations.manage` | Kunden anlegen (im Eigenbetrieb nicht möglich) |
| `PATCH`, `DELETE .../{organization}` | `organizations.manage` | ändern, löschen (soft); „Eigener Betrieb“ ist nicht löschbar; Zuordnungen werden entzogen |
| `POST .../{organization}/admins` | `users.manage` | Kundenadministrator einladen: nur diesem Kunden zugeordnet, Rolle `customer_admin`, Einladung in der Sprache des Kunden |
| `GET .../{organization}/responsibles` | `users.view` | Benutzer, die für den Kunden zuständig sind (zugewiesen oder mit Zugriff auf alle Kunden), soweit der Abfragende sie sehen darf |
| `PUT /api/v1/users/{user}/organizations` | `users.manage` | Zuständigkeit setzen: `{scope: all\|assigned, organization_ids: []}` |

## Regeln
- Wer nicht auf alle Kunden zugreifen darf, kann `all` nicht vergeben und nur Kunden zuweisen, die er selbst sieht (sonst 422).
- Benutzer, die für andere oder alle Kunden arbeiten, kann ein Kundenadministrator nicht verwalten (`UserPolicy`).
- Änderungen an Kunden und Zuständigkeiten stehen im Änderungsprotokoll (`model.*`, `user.responsibility_changed`).
- Die Standortzuordnung folgt mit den Standorten (DB-033).

## Nachweise
Alle neuen Pfadrouten sind im Isolationskatalog als `probe` geführt; `IsolationFixtures::payload()` liefert gültige Anfragekörper, damit die Gegenprobe des Eigentümers erfolgreich ist. Fachliche Tests: `OrganizationManagementTest`.
