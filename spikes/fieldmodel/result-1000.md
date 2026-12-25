### Feldmodell-Spike: 1000 Geräte im Mandanten (2000 in der Datenbank), Datenbank: SQLite

| Abfrage | A Hybrid (ms) | B EAV (ms) | C JSON (ms) |
| --- | ---: | ---: | ---: |
| Q1 Filter 1 Feld (Text) – Anzahl | 0.1 | 0.0 | 0.9 |
| Q1b Filter 1 Feld (Text) – Seite 50 | 0.2 | 0.1 | 0.4 |
| Q2 Filter 2 Felder (Text + Zahlbereich) – Anzahl | 0.1 | 0.1 | 0.9 |
| Q3 Sortierung nach Zahlfeld (Seite 50) | 0.0 | 0.0 | 1.0 |
| Q4 Festes Feld + dynamisches Zahlfeld | 0.0 | 0.0 | 0.0 |
| Q5 Suche Präfix (Textfeld) | 0.1 | 0.1 | 1.0 |
| Q6 Filter auf nicht indiziertes Feld (Anzahl) | 1.0 | 0.0 | 1.0 |
| Q7 Export aller Geräte mit 20 Feldern | 3.1 | 13.6 | 2.8 |

Ladezeit 0.1 s, Indexaufbau 0.1 s, Läufe je Abfrage: 3 (Median)
