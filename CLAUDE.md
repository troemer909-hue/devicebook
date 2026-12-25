# Eastcon DeviceBook – Projektregeln für Entwicklung

Mandantenfähige SaaS-Plattform zur Geräteverwaltung (digitale Geräteakte, Wartung, Prüfung, Service, Garantie).
**Maßgebliche Spezifikation:** `docs/konzept/Eastcon_DeviceBook_V1.0_Entwicklungskonzept.md` (Kapitel-Verweise in den Issues beziehen sich darauf). Offene Fragen stehen in Kapitel 21.

## Stack
- Backend: Laravel (PHP 8.3+), MySQL/MariaDB in Produktion (Strato, Deutschland), SQLite für Tests/lokal.
- Frontend: Vue 3 + TypeScript + Vite, Pinia, vue-router, vue-i18n, Tailwind CSS v4 mit Design-Tokens (`resources/css/tokens.css`), Hell/Dunkel über `.dark` am `<html>`.
- API: REST unter `/api/v1`, Sanctum-Authentifizierung (cookiebasierte SPA-Sitzung, ab Issue DB-013). Die Web-App ist eine reine SPA gegen diese API.

## Befehle
```bash
composer install && npm install && cp .env.example .env && php artisan key:generate
php artisan test            # PHPUnit
vendor/bin/pint --test      # Code-Stil (ohne --test: korrigiert)
npm run typecheck           # vue-tsc
npm run test                # Vitest (inkl. Sprachprüfung)
npm run build               # Typprüfung + Produktionsbuild
```

## Verbindliche Regeln
1. **Mandantentrennung zuerst.** Zwei Ebenen: Mandant (`tenant_id`, harte Grenze) und Kundenorganisation (`organization_id`) innerhalb eines Mandanten. Jede neue mandanten-/kundenbezogene Tabelle trägt die passenden Spalten, jede Abfrage läuft über die gemeinsame Basisschicht/Policy (siehe Konzept 22.4). Zu jedem Endpunkt gehört ein Isolationsnachweis (`tests/Isolation/IsolationCatalog.php`, `docs/entwicklung/isolationstests.md`).
2. **Keine Fachlogik im Controller.** Jede API-Route trägt `can:…` oder `access:public|authenticated`; Policies erben von `BasePolicy` (`docs/entwicklung/policy-schicht.md`). Controller dünn, Logik in Services/Actions, Validierung in Form Requests, Zugriff über Policies.
3. **Änderungen nur mit Tests.** Neue Funktion = neue Tests. Ein Pull Request ist erst fertig, wenn `php artisan test`, `vendor/bin/pint --test`, `npm run typecheck`, `npm run test` und `npm run build` grün sind.
4. **Sprachen:** Alle Systemtexte in Deutsch (Quelle), Englisch, Russisch und Türkisch im selben Arbeitsschritt (`resources/js/locales/*.json`, Laravel `lang/`). Keine festen Texte im Code. Der Test `locales.test.ts` erzwingt identische Schlüssel. Es gilt das Fachglossar `docs/glossar.md` (de/en/ru/tr).
5. **Eingegebene Inhalte** werden in der Eingabesprache gespeichert (Spalte für die Sprache); KI-Übersetzung nur auf Anforderung, nie automatisch (Konzept 17.4.1).
6. **Daten sparsam, nie Geheimnisse im Repository.** Zugangsdaten (Strato, Anthropic, Bizzify) nur über `.env` bzw. Umgebung. Keine echten Kundendaten in Tests oder Seeds.
7. **Fristenstatus und Betriebsstatus sind getrennte Felder** (Konzept 7.4). Ein geplanter Termin verlängert keine Frist (6.3).
8. **Abgeschlossene Berichte werden nie überschrieben**, nur durch neue Fassungen ersetzt (Konzept 9).
9. **Kein pauschaler Rechtskonformitäts-Anspruch** in Texten oder Funktionen (Konzept 11). Fachinhalte (ALVI, Prüfintervalle) nur aus freigegebenen Quellen.
10. **Bezeichner im Code englisch**, Dokumentation und Oberflächentexte deutsch bzw. mehrsprachig.

## Arbeitsweise
- Entwicklungsbranch: `claude/hopeful-einstein-8vwle6`. Kein Push auf `main`; Zusammenführung durch den Produktverantwortlichen.
- Kleine, thematisch abgeschlossene Commits; ein Issue = ein Branch/PR, soweit möglich.
- Entscheidungen von Gewicht als kurze ADR in `docs/adr/`.
