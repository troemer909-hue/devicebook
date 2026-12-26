# Oberflächen Beta 2 (DB-082, 083, 087, 090, 091, 092, 094, 096, 100)

| Issue | Seite / Baustein | Stand |
|---|---|---|
| 082 | `/service/neu` (Gerät vorbelegt über `?device=`, Fotos, Hinweis zu Patientendaten, Entwurf lokal) | ein Formular statt Schritte; Test mit Entwurf und Upload |
| 083 | `/service` (Filter Status/Priorität), `/service/:id` (Verlauf, Nachrichten, nur erlaubte Übergänge, verknüpfte Wartungen, Termine) | Arbeitsbereich mit Zuweisung, Termin, Verknüpfung von Wartung/Prüfung und Arbeitsdokumentation (je nach Recht); Servicebericht-PDF und Anhang-Meldung noch ohne Oberfläche |
| 087 | Reiter „Garantie“ in der Geräteakte, `/garantien`, Dashboard-Kachel verlinkt | Verlängerung, Garantiefall; Hinweis „kein automatischer Anspruch“ kommt aus der API |
| 090 | Glocke in der Kopfzeile (Abfrage alle 60 s, Statusmeldung für Hilfstechnik), `/einstellungen/benachrichtigungen` | kein Echtzeit-Kanal |
| 091 | `/portal` (nur für Benutzer ohne `content.view_internal`), Export über Berichtscenter | Was Kunden sehen, begrenzt das Backend; der E2E-Test „Kunde sieht nichts Internes“ (Browser) fehlt, es gibt die Backend-Isolationstests |
| 092 | `manifest.webmanifest`, Symbole (SVG), `sw.js`, Update-Hinweis; Entwurf für die Störungsmeldung | Service Worker legt nur statische Dateien ab, nie API oder Seitenaufrufe; Wartungs-Checklisten nutzen den vorhandenen Entwurfsspeicher; Lighthouse nicht gemessen; PNG-Symbole 192/512 (normal und maskierbar) |
| 094 | `/berichte` (Parameter, Verlauf, Fehlschläge sichtbar, Download nur bei fertigem Lauf) | Abfrage alle 5 s solange ein Lauf offen ist |
| 096 | `TranslateButton` (nur auf Klick, Hinweis vor erster Nutzung, Original/Übersetzung, „maschinell übersetzt“) | eingebunden in Nachrichten der Serviceanfrage; Wartungsvorlagen und PDF-Übernahme noch nicht angebunden (Eigenschaft `originalAuthoritative` ist vorbereitet) |
| 100 | `/einstellungen` (KI-Übersetzung nur bei Lizenz und Freigabe, Bizzify für Eastcon) | Weitere Einstellungsseiten (Aufbewahrung, Module, Lizenz) fehlen; Zeitzugänge externer Prüfer unter `/zeitzugaenge` (Link in den Einstellungen) |

Echter Browser (Chromium, Handybreite, gebaute App): Anmeldeseite lädt unter der Content-Security-Policy ohne Verstöße, Service Worker aktiv, im Zwischenspeicher liegen nur `manifest.webmanifest` und das Symbol. Die angemeldeten Seiten wurden nicht im Browser geprüft (Anmeldung verlangt zweiten Faktor), dort laufen nur die jsdom-Tests.
