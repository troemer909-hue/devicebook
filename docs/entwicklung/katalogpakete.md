# Katalogpakete und Herstellerpaket (DB-046)

Ein Katalogpaket ist eine JSON-Datei (Ordner `packs/<id>/pack.json`), die Hersteller, Marken, Gerätetypen mit Feldern, Modelle mit Varianten und Revisionen, Herstellerdokumente (Metadaten) und Fristenregeln enthält. Der Import legt alles **im globalen Katalog als Entwurf** an.

```bash
php artisan catalog:import-pack packs/example/pack.json --dry-run   # Probelauf, nichts wird gespeichert
php artisan catalog:import-pack packs/example/pack.json
```

- **Aufbau:** `pack` (Kennung, Name, Version, Land) sowie die Abschnitte `manufacturers`, `brands`, `device_types`, `models`, `deadline_requirements`. Jeder Eintrag hat einen stabilen `key`; Verweise (Hersteller eines Modells usw.) nutzen diese Schlüssel. Das Beispiel steht in `packs/example/pack.json`.
- **Quelle ist Pflicht:** Gerätetypen, Modellrevisionen und Fristenregeln brauchen `source` mit Art (`manufacturer`, `contract`, `standard`, `internal`), Angabe und Datum (`Y-m-d`). Ohne Quelle wird das gesamte Paket abgelehnt; es entsteht nichts. Die Quelle steht danach an der Typversion, an der Revision bzw. an der Regelversion; der Freigabestatus ist `Entwurf`, bis eine Fachperson freigibt. Rechts- und Prüfangaben ohne Quelle sind damit nicht importierbar.
- **Wiederholbar:** Die Tabelle `catalog_pack_entries` ordnet Paketschlüssel den Katalogdatensätzen zu und merkt sich einen Inhalts-Hash. Ein zweiter Lauf meldet „unverändert“. Ein geänderter Eintrag wird nur aktualisiert, solange er noch Entwurf ist; ein freigegebener Stand wird nie überschrieben („gesperrt“, mit Hinweis, eine neue Version abzuleiten). Ein globaler Eintrag gleichen Namens, der nicht aus dem Paket stammt, führt zu einem Fehler statt zu einer Dublette.
- **Inhalt der Beispieldaten:** Das Paket `example` enthält ausschließlich fiktive Testdaten. Die ALVI-Daten (Modelle, technische Daten, Wartungs- und Prüfangaben) stammen aus freigegebenen Herstellerunterlagen und werden von der zuständigen Fachperson im selben Format erfasst und freigegeben (Issues DB-079 und DB-108). Eine Rechtskonformität wird durch den Import nicht behauptet.
