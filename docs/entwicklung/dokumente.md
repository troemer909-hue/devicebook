# Dokumentenzentrum, Quarantäne und Virenscan (DB-055, DB-056)

## Modell
- `documents` (Hülle: Titel, Art, Sichtbarkeit `internal`/`customer_visible`, Kunde, Sprache, `current_version_id`), `document_versions` (unveränderliche Fassungen mit Name, erkanntem Typ, Größe, SHA-256, Scanstatus) und `document_links` (Verknüpfung mit Objekten; zunächst `device`, Fall/Prüfung/Vertrag folgen).
- **Nie überschrieben:** Eine neue Datei ist immer eine neue Fassung (`POST /document-versions`). Fassungen und Dokumente lassen sich technisch weder ändern (Prüfsumme, Größe, Name, Typ) noch löschen. Aktuell ist die jüngste *freigegebene* Fassung; ein Upload, der noch geprüft wird oder gesperrt wurde, erscheint als `pending_version`.
- **Sichtbarkeit:** Neue Dokumente sind intern. Wer `content.view_internal` nicht hat (Kundenbenutzer), legt nur kundensichtbare Dokumente an und kann nichts auf „intern“ setzen. Interne Dokumente sind für Kunden nicht auffindbar (404). Wer nicht alle Standorte sieht, sieht nur Dokumente an Geräten seiner Standorte.
- Rechte: Modul `documents` (`view`, `manage`).

## Upload und Prüfung
1. **Inhaltserkennung** (`ContentInspector`): Der Typ wird am Inhalt festgestellt (finfo), nicht an Endung oder Client-Angabe. Erlaubt sind PDF, PNG, JPEG, WebP, Text/CSV, DOCX, XLSX (Office-Dateien werden zusätzlich als echtes Paket geprüft); die Endung muss zum erkannten Typ passen. Größe höchstens `DOCUMENTS_MAX_KB` (25 MB). Ausführbares, Skripte und getarnte Dateien werden abgelehnt.
2. **Quarantäne:** Die Datei liegt zunächst unter `storage/app/private/quarantine/<mandant>/<zufallsname>`.
3. **Scan** (Job `ScanDocumentVersion`, idempotent): sauber → Verschieben nach `documents/<mandant>/<dokument>/<fassung>` und Freigabe; **Befund** → die Datei wird gelöscht (Schadcode wird nicht aufbewahrt), Prüfsumme und Befund bleiben, Audit-Ereignis `document.blocked`; **Scanfehler** (z. B. ClamAV nicht erreichbar) → Datei bleibt in Quarantäne, Status `error`, nicht abrufbar. Der Befehl `documents:rescan` (alle 5 Minuten geplant) wiederholt offene und fehlerhafte Scans.
4. **Benachrichtigung:** Die hochladende Person sieht den Status (`scan_status`, Befund) in der Dokumentliste; zusätzlich entsteht ein Audit-Eintrag. Eine E-Mail-Benachrichtigung folgt mit dem Benachrichtigungsmodul.

## Abruf
- Dateien liegen **nie** unter einer öffentlichen Adresse (privater Datenträger `local`, Zufallsnamen). Der einzige Weg ist `GET /document-versions/{id}/download` mit Berechtigungsprüfung; jeder Abruf wird als `document.downloaded` protokolliert.
- Nur freigegebene Fassungen werden geliefert; offene oder fehlerhafte Scans und Befunde liefern 423.
- Antwort als Anhang mit neutralem Typ (`application/octet-stream`); nur mit `?inline=1` und nur für PDF und Bilder inline, dann mit `sandbox`-Richtlinie. Immer `nosniff` und `no-store`.

## Virenscanner betreiben (ClamAV)
- Konfiguration: `DOCUMENTS_SCANNER=clamav`, `CLAMAV_HOST`/`CLAMAV_PORT` (Standard 127.0.0.1:3310) oder `CLAMAV_SOCKET` (Unix-Socket).
- Installation auf dem Server (Debian/Ubuntu): `apt install clamav-daemon clamav-freshclam`, Signaturen aktuell halten (`freshclam` läuft als Dienst), `clamd` nur lokal binden. Der Dienst benötigt genug Arbeitsspeicher (rund 1,5 GB für die Signaturdatenbank). Die Größengrenze `StreamMaxLength` in `clamd.conf` mindestens auf die Upload-Grenze setzen.
- **Prüfen:** EICAR-Testdatei hochladen (Textdatei mit der bekannten Testzeichenfolge) → Status „infected“, Datei nicht abrufbar. Ohne ClamAV (Entwicklung, Tests) erkennt der `SignatureScanner` nur die EICAR-Zeichenfolge; er ist **kein** Schutz im Betrieb.
- Fällt ClamAV aus, werden Uploads angenommen, bleiben aber gesperrt (`error`), bis der Dienst wieder antwortet und `documents:rescan` sie prüft. Es wird nie „sauber“ geraten.
- Bei Strato (Shared-Hosting) ist ein eigener ClamAV-Dienst eventuell nicht möglich; das ist vor dem Echtbetrieb zu klären (Server-Variante oder externer Scandienst).
