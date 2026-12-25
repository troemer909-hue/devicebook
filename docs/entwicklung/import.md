# CSV-Import von Gerätebeständen (DB-058)

Berechtigung `devices.import` (Mandantenadministration, Serviceleitung). Der Import gilt für **einen Kunden und einen Gerätetyp** (neueste freigegebene Typversion); alle Zeilen laufen über denselben `DeviceManager` wie das Anlegen in der Oberfläche, es gelten also dieselben Prüfungen (Pflichtfelder, Duplikate, Standortbezug, Mandanten- und Kundentrennung).

## Ablauf
1. `POST /imports` (Mehrteil: `file`, `organization_id`, `device_type_id`): Die Datei wird als **UTF-8 normalisiert** privat abgelegt. Erkannt werden die Kodierung (UTF-8 mit/ohne BOM, sonst Windows-1252), das Trennzeichen (`;` `,` Tabulator `|`, ohne Trennzeichen in Anführungszeichen mitzuzählen), Kopfzeile, Zeilenzahl (höchstens `IMPORT_MAX_ROWS` = 20 000, `IMPORT_MAX_KB` = 10 MB) und die ersten fünf Zeilen als Vorschau. Binärdateien (z. B. XLSX), leere Dateien, doppelte oder leere Spaltennamen werden abgelehnt. Zusätzlich liefert die Antwort einen **Zuordnungsvorschlag** (Spalte ↔ Ziel anhand von Schlüssel, Bezeichnung und bekannten Synonymen; unbekannte Spalten werden nicht geraten).
2. `GET /imports/{id}/targets` nennt die Zielfelder: feste Stammdaten (`name` Pflicht, `serial_number`, `inventory_number`, `purchased_on`, `commissioned_on`, `site` über den Standortnamen des Kunden) und `field:<schlüssel>` für die Felder des Typs (Datei-, Bild- und Verknüpfungsfelder sind nicht importierbar).
3. `PUT /imports/{id}/mapping` speichert die Zuordnung (`{ ziel: spaltenname }`, eine Spalte nur einmal). Mit `save_as` wird sie als **Vorlage** des Mandanten gespeichert; mit `template_id` wird eine Vorlage übernommen (nur Zuordnungen, deren Spalte in der Datei vorkommt). `GET /import-templates` listet die Vorlagen.
4. `POST /imports/{id}/run` mit `dry_run: true|false` startet den Job `RunDeviceImport`. **Probelauf:** jede Zeile wird in einer zurückgerollten Transaktion durchgespielt, es wird nichts angelegt; doppelte Seriennummern/Inventarnummern innerhalb der Datei werden trotzdem gemeldet. **Echter Lauf:** je Zeile eine eigene Transaktion; Fehler einer Zeile stoppen den Lauf nicht. Ein erfolgreich beendeter echter Lauf lässt sich nicht wiederholen (409), damit keine Doppelanlage entsteht.
5. `GET /imports/{id}` zeigt Status (`uploaded`, `running`, `dry_run_done`, `done`, `failed`, `cancelled`), Fortschritt (`processed`/`total_rows`), Zähler und eine Stichprobe von 50 Fehlern. `POST /imports/{id}/cancel` bricht zwischen zwei Zeilen ab (bereits angelegte Geräte bleiben).
6. `GET /imports/{id}/report` liefert die **Fehlerzeilen als CSV** (Excel-tauglich: UTF-8 mit BOM, Semikolon; Zeilennummer der Datei, Meldung in der Sprache der Person, alle Originalwerte, damit die Datei korrigiert und erneut importiert werden kann). Zellen, die mit `=`, `+`, `-`, `@` beginnen, werden gegen Formelinjektion mit `'` entschärft. Der Abruf wird protokolliert.

## Umwandlung der Werte (deutsche Schreibweisen)
- Zahlen: `1.234,5`, `12,5`, `1234.5`, `1.234.567`; ein einzelner Punkt gilt als Dezimalpunkt. Ganzzahlfelder verlangen eine ganze Zahl.
- Datum: `TT.MM.JJJJ`, `JJJJ-MM-TT`, `T.M.JJJJ`, `TT/MM/JJJJ`; ungültige Kalendertage (30.02.) sind Fehler.
- Ja/Nein: `ja/nein`, `yes/no`, `true/false`, `1/0`, `x`; Auswahl: Wert oder Bezeichnung (ohne Beachtung der Groß-/Kleinschreibung); Mehrfachauswahl: Werte getrennt durch `,` `;` `|`.
- Leere Zellen bedeuten „nicht gesetzt“ (ein fehlendes Pflichtfeld macht das Gerät „unvollständig“, wie bei der manuellen Anlage).

## Nicht enthalten
Geräte werden nur **angelegt**; ein Abgleich zum Aktualisieren vorhandener Geräte ist nicht Teil von v1.0. Die Seriennummer dient nur der Duplikatprüfung. Modell/Hersteller werden nicht aus der Datei zugeordnet (Katalogbezug folgt bei Bedarf).
