# Anmeldung und Sitzungen (DB-013)

Cookiebasierte Sanctum-SPA-Authentifizierung, Sitzungen in der Datenbank. Es gibt keine API-Token.

## Ablauf der SPA
1. `GET /sanctum/csrf-cookie` (setzt `XSRF-TOKEN`; Header `X-XSRF-TOKEN` bei allen Schreibzugriffen mitsenden).
2. `POST /api/v1/auth/login` `{email, password}` → 200 mit Benutzer, bei **jedem** Fehlschlag 422 mit derselben Meldung.
3. `GET /api/v1/me`, `POST /api/v1/auth/logout`.
4. `POST /api/v1/auth/password/forgot`, `/password/reset`, `/password/change`.

## Sicherheitsregeln
- Keine Benutzeraufzählung: gleiche Antwort für unbekannte Adresse, falsches Passwort, Sperre, nicht aktives Konto und gesperrten Mandanten; Scheinprüfung des Passworts bei unbekannten Adressen.
- Sperre: nach `LOGIN_MAX_ATTEMPTS` Fehlversuchen für `LOGIN_LOCKOUT_MINUTES`; Ratenbegrenzung 10/Minute je Adresse und IP.
- Passwort: mindestens 12 Zeichen, Groß- und Kleinbuchstaben, Ziffer (`config/security.php`).
- Zurücksetzen oder Ändern beendet die anderen Sitzungen.
- Sitzung läuft nach `SESSION_LIFETIME` Minuten Leerlauf ab. In Produktion `SESSION_SECURE_COOKIE=true`.

## Mandantenkontext
Die Middleware `tenant.context` setzt den Kontext aus dem Benutzer: Mandant, und die Organisationen (`organization_scope = all` → alle, sonst die zugewiesenen). Plattformadministratoren haben keinen Mandanten und damit keinen Zugriff auf mandantengebundene Daten. Der Benutzer-Provider `tenant-eloquent` lädt Benutzer ohne Mandantenfilter (nur für die Anmeldung).

## Einladung
`InviteUser` legt den Benutzer im aktuellen Mandanten mit Status `invited` an und sendet einen Link. Die Annahme läuft über `POST /api/v1/auth/password/reset` und aktiviert das Konto. Ein HTTP-Endpunkt zum Einladen folgt mit der Rollenprüfung (Issue „Rollen und Berechtigungen“).

## Tests
Die Auth-Tests laufen mit dem Datenbank-Sitzungstreiber. Der Test-Client sendet Cookies bei JSON-Anfragen nur mit `withCredentials()`.
