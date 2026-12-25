# Benutzerverwaltung und Profil (Backend zu DB-027/028)

| Methode und Pfad | Recht | Zweck |
| --- | --- | --- |
| `PATCH /api/v1/profile` | angemeldet | eigener Name und eigene Sprache (nichts sonst) |
| `GET /api/v1/users` | `users.view` | Benutzer, die der Abfragende laut Policy sehen darf (Mandant, Kundenzuordnung) |
| `GET /api/v1/users/roles` | `users.view` | vergebbare Rollen; `assignable=false`, wenn der Abfragende deren Rechte nicht selbst besitzt; nie Plattformrollen |
| `POST /api/v1/users` | `users.manage` | einladen mit Rolle und Zuständigkeit (alles oder nichts, Einladung in der gewählten Sprache) |
| `PUT /api/v1/users/{user}/role` | `users.manage` | Rolle setzen (ersetzt die bisherige); Rechteausweitung und letzter Mandantenadministrator geschützt |
| `POST /api/v1/users/{user}/disable` / `enable` | `users.manage` | sperren (beendet Sitzungen; nicht das eigene Konto, nicht den letzten aktiven Mandantenadministrator) / entsperren |
| `PUT /api/v1/users/{user}/organizations` | `users.manage` | Zuständigkeit (siehe Kunden und Zuständigkeiten) |

Gesperrte Benutzer können sich nicht anmelden, und bestehende Sitzungen werden mit 403 beantwortet (`SetTenantContext`). Die Liste filtert nach Policy im Speicher; bei sehr großen Mandanten wird sie später in die Abfrage verlagert. Tests: `UserManagementTest`; Isolationskatalog: `probe` für alle Pfadrouten.
