# ADR 0001: Feldmodell für dynamische Gerätefelder

Status: **vorgeschlagen** (Ergebnis des Spikes DB-005) · Bezug: Konzept 6.2, 22.5 · Datum: 2026-12-25

## Kontext
Gerätetypen werden ohne Codeänderung definiert (Konzept 6.2). Pro Gerät gibt es feste Stammdaten und typabhängige Felder (Text, Zahl, Datum, Auswahl …). Die Felder müssen filter-, sortier-, durchsuch- und exportierbar sein, mandantengetrennt (ADR 0002).

## Verglichene Modelle
- **A Hybrid:** feste Spalten für Stammdaten, alle dynamischen Werte als JSON am Gerät, zusätzlich eine Index-Tabelle `(device_id, tenant_id, field_id, v_str, v_num, v_date)` **nur für Felder, die als filterbar markiert sind**.
- **B EAV:** alle dynamischen Werte als Zeilen in einer Wertetabelle.
- **C JSON:** alle dynamischen Werte nur als JSON, Filter über `JSON_VALUE` ohne Index.

## Messung
MariaDB 10.11 (CI-Container, Github Actions), PHP 8.3, ein Client. Je Datenbank drei Mandanten gleicher Größe, gemessen wird in einem davon. 20 dynamische Felder je Gerät (5 davon im Hybridmodell indiziert). Median aus 9 Läufen nach Aufwärmlauf. Das Skript liegt in `spikes/fieldmodel/`, der Workflow in `.github/workflows/spike-fieldmodel.yml`. Eine zweite Messung auf einer lokalen MariaDB 10.11 ergab dieselbe Reihenfolge und ähnliche Werte.

### 5000 Geräte im Mandanten (15000 in der Datenbank)

| Abfrage | A Hybrid (ms) | B EAV (ms) | C JSON (ms) |
| --- | ---: | ---: | ---: |
| Q1 Filter 1 Feld (Text) – Anzahl | 0.7 | 0.6 | 4.0 |
| Q1b Filter 1 Feld (Text) – Seite 50 | 0.2 | 0.2 | 0.3 |
| Q2 Filter 2 Felder (Text + Zahlbereich) – Anzahl | 1.1 | 1.0 | 3.6 |
| Q3 Sortierung nach Zahlfeld (Seite 50) | 0.2 | 0.2 | 4.8 |
| Q4 Festes Feld + dynamisches Zahlfeld | 0.4 | 0.5 | 0.3 |
| Q5 Suche Präfix (Textfeld) | 0.2 | 0.2 | 3.2 |
| Q6 Filter auf nicht indiziertes Feld (Anzahl) | 6.3 | 0.3 | 6.4 |
| Q7 Export aller Geräte mit 20 Feldern | 15.1 | 91.0 | 15.3 |

Ladezeit 2.0 s, Indexaufbau 1.7 s, Läufe je Abfrage: 9 (Median)

| Tabelle | Größe MB | Zeilen (ca.) |
| --- | ---: | ---: |
| eav_b | 47.6 | 299404 |
| dev_c | 6.0 | 14711 |
| dev_b | 2.0 | 15151 |
| idx_a | 14.6 | 75210 |
| dev_a | 6.0 | 14726 |

### 25000 Geräte im Mandanten (75000 in der Datenbank)

| Abfrage | A Hybrid (ms) | B EAV (ms) | C JSON (ms) |
| --- | ---: | ---: | ---: |
| Q1 Filter 1 Feld (Text) – Anzahl | 3.0 | 2.4 | 17.6 |
| Q1b Filter 1 Feld (Text) – Seite 50 | 0.3 | 0.2 | 0.3 |
| Q2 Filter 2 Felder (Text + Zahlbereich) – Anzahl | 5.5 | 5.0 | 18.8 |
| Q3 Sortierung nach Zahlfeld (Seite 50) | 0.3 | 0.2 | 28.8 |
| Q4 Festes Feld + dynamisches Zahlfeld | 2.2 | 2.2 | 1.4 |
| Q5 Suche Präfix (Textfeld) | 0.3 | 0.2 | 19.7 |
| Q6 Filter auf nicht indiziertes Feld (Anzahl) | 35.8 | 1.4 | 32.4 |
| Q7 Export aller Geräte mit 20 Feldern | 87.6 | 449.6 | 74.4 |

Ladezeit 11.6 s, Indexaufbau 16.9 s, Läufe je Abfrage: 9 (Median)

| Tabelle | Größe MB | Zeilen (ca.) |
| --- | ---: | ---: |
| eav_b | 228.0 | 1496722 |
| dev_c | 27.1 | 71585 |
| dev_b | 8.0 | 74746 |
| idx_a | 59.7 | 374088 |
| dev_a | 27.1 | 73461 |

Hinweis zu Q4 im Modell C: Die Abfrage nutzt zuerst den Index auf dem festen Feld Hersteller und filtert danach nur wenige Zeilen im JSON. Sie zeigt die Stärke fester Spalten, nicht die von JSON.

## Auswertung
- **Alle Modelle liegen weit unter dem Ziel von 500 ms** (Median, 25.000 Geräte im Mandanten): die langsamste Filter-/Sortierabfrage braucht 36 ms.
- **C JSON** wächst linear mit der Gerätezahl (Sortierung 4,8 → 28,8 ms, Faktor 6 bei Faktor 5 Daten). Das trägt bei einem Mandanten mit Zehntausenden Geräten nicht mehr und lässt sich nicht gezielt beschleunigen.
- **B EAV** ist bei Filtern am schnellsten und indiziert jedes Feld, kostet aber **gut das Zweieinhalbfache an Speicher** (236 MB gegen 87 MB bei A, jeweils Geräte plus Wertetabellen) und macht den **Export 5- bis 6-mal langsamer** (450 gegen 88 ms), weil 20 Zeilen je Gerät zusammengesetzt werden müssen. Jede Änderung schreibt bis zu 20 Zeilen; Mehrfachfilter benötigen je Feld einen Join.
- **A Hybrid** erreicht bei indizierten Feldern praktisch die EAV-Werte (Filter 3 gegen 2,4 ms, Sortierung 0,3 ms), exportiert so schnell wie reines JSON und braucht nur ein Viertel der Zeilen. Der Preis: Filter auf **nicht** als filterbar markierte Felder (Q6) lesen alle Geräte des Mandanten (36 ms bei 25.000, linear wachsend).

## Entscheidung
**Modell A (Hybrid)** mit folgenden Regeln:
1. Feste Stammdaten (Hersteller, Modell, Seriennummer, Standort, Status, Kunde) sind echte Spalten mit Indizes `(tenant_id, …)`.
2. Dynamische Felder stehen vollständig im JSON-Feld `custom_fields` des Geräts (Quelle der Wahrheit für Anzeige und Export).
3. Felder, die im Designer als **filterbar/sortierbar/durchsuchbar** markiert sind, werden zusätzlich in die Index-Tabelle geschrieben, im selben Datenbankvorgang wie das Gerät. Nur diese Felder bieten Filter und Sortierung in Listen an.
4. Schaltet ein Administrator ein Feld auf „filterbar“, läuft ein Hintergrundjob, der die Index-Tabelle für vorhandene Geräte nachzieht; bis zum Abschluss ist das Feld in Filtern als „wird aufgebaut“ gekennzeichnet.
5. Die Zahl filterbarer Felder je Gerätetyp wird begrenzt (Vorschlag: 15), damit die Index-Tabelle klein bleibt.

## Nicht gemessen / Risiken
- **Schreibkosten** und gleichzeitige Last (nur ein Client). Vor Beta 1 mit Lasttest nachholen (Issue „Performance- und Lasttest“).
- **Freitextsuche** über alle Textfelder (Volltext) ist nicht Teil dieser Entscheidung; sie wird bei Bedarf über eine eigene Suchtabelle oder einen Volltextindex gelöst.
- **Konsistenz** zwischen JSON und Index-Tabelle: muss in der Anwendungsschicht in einer Transaktion gesichert und per Prüfbefehl abgleichbar sein (Test im Issue „Felddefinitionen und Validierung“).
- Messdaten sind synthetisch und gleichverteilt; echte Werte sind meist ungleich verteilt, was Filter eher beschleunigt als bremst (kleine Treffermengen) und die Anzahl-Abfragen kaum ändert.
- Die Zahlen gelten für Hardware der CI; die Strato-Zielumgebung ist offen (21.4) und nach Bestellung nachzumessen.

## Folgen
- Die Issues „Felddefinitionen und Validierung“, „Geräte: Datenmodell und API“ und „Gerätetyp-Designer“ setzen diese Entscheidung um. Der Designer erhält je Feld die Schalter filterbar/sortierbar/durchsuchbar.
- Das Spike-Verzeichnis `spikes/` und der Spike-Workflow werden nach Freigabe dieser ADR entfernt (Wegwerfcode).
