# ADR 0002: Mandanten- und Organisationstrennung

Status: **vorgeschlagen** (Ergebnis des Spikes DB-006) · Bezug: Konzept 4.1, 22.4 · Datum: 2026-12-25

## Kontext
Mandant = Serviceorganisation (harte Grenze, `tenant_id`). Darunter Kundenorganisationen (`organization_id`). Servicemitarbeiter sehen alle oder zugewiesene Kunden, Kundenbenutzer nur ihre eigene Organisation. Ein Datenleck zwischen Mandanten oder Kunden ist der schwerste anzunehmende Fehler; die Trennung muss deshalb **zentral, standardmäßig aktiv und ohne Mitwirkung des einzelnen Entwicklers** funktionieren.

## Entscheidung
Gemeinsame Datenbank, gemeinsames Schema, Spalten `tenant_id` und (wo kundenbezogen) `organization_id`, durchgesetzt in einer gemeinsamen Basisschicht:

1. **`TenantContext`** (als *scoped* Singleton, wird pro Anfrage/Job zurückgesetzt) hält Mandant und erlaubte Organisationen (`null` = alle des Mandanten).
2. **Globale Scopes** `TenantScope` und `OrganizationScope` über die Traits `BelongsToTenant` und `BelongsToOrganization`. Sie wirken auch auf Beziehungen, Eager Loading, Aggregationen und Route-Model-Binding.
3. **Fail-closed:** Ohne Kontext wirft jede Abfrage `MissingTenantContext`. Es gibt keinen stillen „alles sichtbar“-Zustand.
4. **Schreibschutz:** Beim Anlegen wird `tenant_id` aus dem Kontext gesetzt; ein fremder Wert wird abgelehnt. `tenant_id` ist unveränderlich. Der eigene Query-Builder (`TenantAwareBuilder`) prüft auch `insert()`, `update()` und sperrt `upsert()`. Zuweisung in nicht erlaubte Organisationen wird abgelehnt.
5. **Systemkontext** nur über `runAsSystem($grund, …)`, wird protokolliert.
6. **Queue-Jobs** erfassen den Kontext beim Absenden (`captureTenant`) und stellen ihn per Job-Middleware wieder her; danach wird der Worker-Kontext zurückgesetzt. Ein Job ohne Kontext scheitert, statt Daten zu lesen.
7. **Architekturtest** in der CI: Außerhalb der Basisschicht sind `withoutGlobalScope(s)`, `DB::table`, `DB::select`, `DB::statement`, `DB::raw` verboten.
8. **Policies** (Konzept 22.4) bleiben als zweite Schicht für Rolle, Sichtbarkeitsstufe und Objektbezug; sie ersetzen den Filter nicht.

## Nachweis (Spike)
Der Prototyp (`docs/adr/0002-spike/`, als `.txt` abgelegt, damit er nicht Teil des Builds ist) wurde mit 13 Tests belegt, alle grün. Geprüft sind: kein Kontext, ID-Zugriff auf fremde Daten (404), Route-Model-Binding, Aggregationen, Beziehungen, zugewiesene Kunden, Anlegen mit fremder ID, Umhängen von `tenant_id`, Massen-Insert/-Update/-Upsert, Systemkontext, Queue-Kontext, Kontext-Reset zwischen Anfragen und der Architekturscan.

## Bekannte Grenzen
- **Rohabfragen und `withoutGlobalScopes` umgehen den Filter.** Der Spike belegt das ausdrücklich im Test. Schutz nur über den Architekturtest und Code-Review; Berichte und Exporte müssen über scoped Modelle laufen.
- **Nicht durch Scopes abgedeckt:** Cache-Schlüssel, Dateipfade, Suchindizes, Logs, E-Mail-Vorlagen. Regel: jeder Schlüssel/Pfad enthält `tenant_id`; Dateien liegen unter `tenants/{id}/…`. Dafür sind eigene Prüfungen in den jeweiligen Issues vorzusehen.
- **Eindeutigkeit** (z. B. Seriennummer, Inventarnummer) gilt je Mandant: Unique-Indizes immer als `(tenant_id, …)`.
- **Fremdschlüssel:** Verweise zwischen Tabellen können Mandantengrenzen verletzen. Empfehlung für das Datenmodell: zusammengesetzte Fremdschlüssel `(tenant_id, id)`, wo MariaDB das zulässt; sonst Validierung in der Basisschicht.
- Datenbankseitige Zeilensicherheit (Row-Level-Security) gibt es in MariaDB nicht. Der Datenbankbenutzer der Anwendung hat daher Zugriff auf alle Mandanten; Schutz liegt in der Anwendung.

## Verworfene Alternativen
- **Eine Datenbank je Mandant:** stärkste Trennung, aber hoher Betriebs- und Migrationsaufwand auf Strato (viele Datenbanken, Schemaänderungen je Mandant, Auswertung über Mandanten für die Plattform schwierig). Bleibt Option für sehr große Einzelmandanten.
- **Nur Policies, kein globaler Scope:** jede vergessene Prüfung wäre ein Leck.
- **Externes Paket für Mandantenfähigkeit:** bringt eigene Konzepte mit, die zur Zwei-Ebenen-Trennung nicht passen; der benötigte Umfang ist klein und gut testbar.

## Folgen
- Umsetzung in den Issues „Datenmodell Mandanten und Kundenorganisationen“ und „Basisschicht für Mandanten- und Organisationsfilter“; Übernahme des Prototyps mit UUID-Schlüsseln statt Ganzzahlen.
- Die Isolationstestsuite („Isolationstestsuite“) prüft zusätzlich alle API-Routen.
- Jede neue Tabelle mit Kundendaten erhält die Traits; Ausnahmen müssen begründet und im Architekturtest eingetragen werden.
