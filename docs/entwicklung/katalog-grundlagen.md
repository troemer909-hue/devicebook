# Katalog: Hersteller, Marken, Kategorien (DB-035)

- Tabellen `manufacturers`, `brands`, `device_categories`; `tenant_id = null` kennzeichnet **globale** Einträge (nur im Systemkontext veränderbar, z. B. durch Herstellerpakete), sonst gehört der Eintrag einem Mandanten (`BelongsToTenantOrGlobal`). Katalogdaten sind mandantsweit, ohne Kundenbezug.
- Mandanten **nutzen** globale Einträge, ändern oder löschen sie aber nicht (403). Sie **leiten eine Kopie ab** (`POST …/{id}/copy`, `derived_from_id`); die Kopie ersetzt das Original in der Liste dieses Mandanten, andere Mandanten sehen weiter das Original. Bei Herstellern werden die Marken mitkopiert. Kopien eigener Einträge erhalten den Zusatz „(Kopie)“.
- Namen sind je Mandant eindeutig (ohne Beachtung der Groß-/Kleinschreibung); Hersteller mit Marken und Kategorien mit Unterkategorien sind nicht löschbar; die Kategoriehierarchie bleibt zyklenfrei. Spätere Module (Gerätetypen, Modelle) ergänzen weitere Sperren in `CatalogManager::delete`.
- Rechte `catalog.view` (alle Rollen) und `catalog.manage` (Mandantenadministrator, Serviceleitung).
- API: `/api/v1/catalog/{manufacturers|brands|categories}` (Liste, Anlegen, Anzeigen, Ändern, Löschen, Kopieren); Marken filtern mit `?manufacturer_id=`, Kategorien mit `?parent_id=`.
- Isolation: neuer Katalogtyp `tenant` (Probe nur mit fremdem Mandanten, da Kunden desselben Mandanten den Katalog lesen dürfen).
