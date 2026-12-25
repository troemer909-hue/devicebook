# Support-Zugriff (DB-026, Konzept 5.3)

Die Plattformverwaltung hat **keinen** Zugriff auf Mandantendaten. Ausnahme ist ein vom Mandanten freigegebener, zeitlich begrenzter **Lesezugriff**.

## Ablauf
1. `POST /api/v1/platform/tenants/{tenant}/support-access` (Recht `platform.request_support`): Grund, optional Ticket, Dauer (15 Minuten bis zur Höchstdauer des Mandanten, Einstellung `support.max_duration_minutes`, Standard 480). Pro Plattformadministrator und Mandant gibt es höchstens eine offene Anfrage/Freigabe. Die Mandantenadministratoren (Recht `support.grant`) erhalten eine E-Mail in ihrer Sprache (`SupportAccessRequested`).
2. Mandant: `GET /api/v1/support-access`, `POST .../{grant}/approve` (optional kürzere `duration_minutes`), `.../deny`, `.../revoke` (Recht `support.grant`). Die Frist beginnt mit der Freigabe. Widerruf wirkt sofort und beendet laufenden Zugriff.
3. Plattformadministrator, der die Anfrage gestellt hat: `POST /api/v1/platform/support-access/enter` (`tenant_id`, `grant_id`); `POST .../leave` beendet den Zugriff. Der Zustand liegt serverseitig (`users.active_support_grant_id`), nicht im Cookie.

## Was im Support-Zugriff gilt
- `SetTenantContext` setzt den Mandantenkontext (alle Kunden) nur, solange die Freigabe gilt: freigegeben, nicht abgelaufen, nicht widerrufen, Mandant aktiv, Zugriff durch den Anfragenden. Sonst endet der Zugriff und die Anfrage läuft als reine Plattformanfrage weiter.
- Rechte: die eigenen Plattformrechte plus **nur** lesende Mandantenrechte (`*.view` aktiver Module); nie `*.manage`, `support.grant`, `content.view_internal`. Policies prüfen den freigegebenen Mandanten über `User::effectiveTenantId()`.
- Schreibende Anfragen (alles außer GET/HEAD, ausgenommen `leave`) werden mit 403 abgewiesen.
- Jede Anfrage im Support-Zugriff steht als `support.used` (Methode, Pfad, `blocked`, nie Inhalte) im Protokoll des Mandanten; ebenso `support.requested/approved/denied/revoked/expired/entered/left`. Der Mandant sieht sie in seinem Protokoll (`audit.view`).
- Ablauf: wirksam bei jeder Anfrage (aktuelle Zeit zählt), zusätzlich minütlich `support:expire`, das Statuswechsel und Protokolleintrag nachholt und unbeantwortete Anfragen nach `SUPPORT_REQUEST_TTL_DAYS` (7) schließt.
- `GET /api/v1/me` liefert `support_access` (`grant_id`, `until`, `reason`, `tenant`) für die Hinweisleiste der Oberfläche.

## Nachweise
`SupportAccessTest` (Ablauf, kein Zugriff ohne Freigabe, nur der Anfragende, Auto-Ablauf, Widerruf, Mandantensperre, Eingabeprüfung, Mandantentrennung); Isolationskatalog: Plattformrouten (`platform`), Mandantenrouten (`probe` mit Fixture `grant`).
