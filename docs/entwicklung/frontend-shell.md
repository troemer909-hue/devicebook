# Anmeldung und App-Shell im Frontend (DB-019)

- **API-Client** `resources/js/api/client.ts`: Sanctum-Cookie-Sitzung, CSRF (`/sanctum/csrf-cookie`, `X-XSRF-TOKEN`, einmalige Wiederholung bei 419), `Accept-Language` aus der UI-Sprache, `ApiError` mit Status.
- **Auth-Store** `stores/auth.ts`: `fetchMe`, `login` (liefert `ok` oder `mfa`), `verifyMfa`, `logout`, `can(permission)`. Die Sprache des Benutzers wird nach der Anmeldung übernommen.
- **Wächter** `router/guard.ts`: öffentliche Seiten (`meta.public`), nur für Gäste (`guestOnly`), Berechtigung (`meta.permission` → Seite „Kein Zugriff“), zweiter Faktor nur nach angefangener Anmeldung. Unbekannte Adressen führen ohne Anmeldung zur Anmeldeseite.
- **Navigation** `navigation.ts`: ein Eintrag je Modul mit Berechtigung. Fehlt die Berechtigung (auch bei nicht aktivem Modul), erscheint der Menüpunkt nicht. Neues Modul = Eintrag in `NAVIGATION` und Route mit `meta.permission`.
- **Shell** `layouts/AppShell.vue`: Menü, Sprachwahl, Hell/Dunkel, Abmelden, Kundenumschalter (nur mit `organizations.view` und mehr als einem Kunden; reine Ansichtsauswahl, der Server begrenzt den Zugriff), Hinweisleiste „Support-Zugriff aktiv“ (Feld `support_access` aus `/api/v1/me`, bis zum Support-Zugriff `null`).
- **Links aus E-Mails:** `/reset-password?token=…&email=…` (Zurücksetzen) und mit `&invitation=1` (Einladung annehmen).

## Zweiter Faktor (DB-014)
`POST /api/v1/auth/login` antwortet mit `{mfa_required: true}` (Code erforderlich → `/login/mfa`) oder `{mfa_setup_required: true}` (Rolle verlangt MFA, noch nicht eingerichtet → `/login/mfa-einrichtung`). Der Benutzer ist in beiden Fällen noch nicht angemeldet. Die Seite für die Einrichtung zeigt QR-Code und Schlüssel, bestätigt den Code und zeigt die Wiederherstellungscodes einmalig.

## Offen
- **Support-Zugriff:** `support_access` ist noch immer `null` (Konzept 5.3).
- Eine Seite zum freiwilligen Ein- und Ausschalten sowie Erneuern der Wiederherstellungscodes (API vorhanden) folgt mit dem Benutzerprofil.
