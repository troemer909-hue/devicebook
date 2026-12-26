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

## Profil, Benutzer, Kunden (DB-027, DB-028, DB-029)
- **Profil** (`/profil`, jeder angemeldete Benutzer): Sprache wird am Benutzer gespeichert (`PATCH /api/v1/profile`) und sofort angewendet, Darstellung hell/dunkel/wie das Gerät (lokal, `db-theme`), zweiter Faktor einrichten, Wiederherstellungscodes erneuern und ausschalten (mit Passwort; entfällt, wenn die Rolle ihn verlangt).
- **Benutzer** (`/benutzer`, `users.view`): Liste mit Rolle, Status und Kunden; mit `users.manage` einladen, Rolle ändern, Zuständigkeit ändern, sperren/entsperren. Angeboten werden nur vergebbare Rollen; „Alle Kunden“ nur mit eigenem Zugriff auf alle. Serverablehnungen erscheinen als Hinweis, Prüffehler am Feld.
- **Kunden** (`/kunden`, `organizations.view`): Liste, Anlegen/Bearbeiten (`organizations.manage`), Details mit zuständigen Benutzern, Kundenadministrator einladen, Löschen nach Bestätigung. Im Eigenbetrieb entfallen Anlegen und Löschen, und der Menüpunkt wird ausgeblendet (`NavItem.hideInOwnOperation`).
- Jede Seite kennt Lade-, Leer- und Fehlerzustand. Die Oberfläche blendet nur aus, die Durchsetzung liegt im Backend.

## Support-Zugriff und Mandantenliste in der Oberfläche
- **Support-Zugriff** (`/support-zugriff`, `support.grant`, Mandantenadministrator): Anfragen der Plattformverwaltung mit Grund, Ticket und Dauer; Freigeben (Dauer kürzbar), Ablehnen, Widerrufen. Die E-Mail „Anfrage: Support-Zugriff“ verlinkt hierher.
- **Mandanten** (`/mandanten`, `platform.manage_tenants`, nur Plattformverwaltung): Liste mit Status, Betriebsart und Lizenz; Anlegen mit erstem Administrator, Lizenz zuweisen, sperren/entsperren, Support anfragen und eine freigegebene Anfrage betreten. Es werden nur Verwaltungsdaten angezeigt.
- **Hinweisleiste**: zeigt Mandant und Ende des Zugriffs; die Plattformverwaltung kann den Zugriff mit „Beenden“ sofort verlassen.

## Gerätetyp-Designer (DB-038)
- **Liste** `/katalog` (`catalog.view`): Gerätetypen mit Kategorie und Stand der letzten Version, globale Typen gekennzeichnet; Anlegen und „Kopie ableiten“ nur mit `catalog.manage`.
- **Editor** `/katalog/typen/:id`: Versionswahl, Freigeben, Zurückziehen, neue Version ableiten (nur ohne Entwurf), Entwurf löschen. Im Entwurf lassen sich Quelle, Hinweise, Feldgruppen und Felder pflegen; freigegebene und globale Versionen sind nur lesbar (Hinweistext). Feldeditor mit Schlüssel, Typ, Bezeichnung, Einheit, Gruppe, Pflicht, Filter-/Durchsuchbarkeit, Sichtbarkeit, Auswahlwerten (eine Zeile je Wert, `wert | Bezeichnung`) und typabhängigen Regeln. Reihenfolge der Felder per Ziehen oder mit den Pfeiltasten, Gruppen per Pfeiltasten.
- **Vorschau:** `components/catalog/DynamicFieldForm.vue` baut aus Gruppen und Feldern das Formular (Eingabeelement je Feldtyp); „Eingaben prüfen“ nutzt den Probelauf der API (`…/validate`). Dieselbe Komponente dient später dem Geräteformular (DB-039).
- Die Eingabesprache der Bezeichnungen ist die Sprache des angemeldeten Benutzers (`content_language`).

## Gerätekatalog (DB-041)

- **Seiten:** `/katalog` (Modelle, mit Suche am Server und Herstellerfilter), `/katalog/modelle/:id` (Detail), `/katalog/hersteller` (Hersteller mit Marken), `/katalog/kategorien`, `/katalog/typen` (Gerätetypen aus DB-038). Die Reiter kommen aus `CatalogNav`.
- **Global/eigen:** Globale Einträge tragen die Kennzeichnung „Global“ und sind schreibgeschützt; angeboten wird nur „Kopie ableiten“ (bei Modellen samt Varianten und letzter Revision als Entwurf).
- **Modelldetail:** Revisionsauswahl mit Freigabestatus, Geltungsbereich, technische Daten über `DynamicFieldForm` (gegen die zugeordnete Typversion), Herstellerdokumente (Metadaten). Freigegebene und zurückgezogene Revisionen sind gesperrt (Formular deaktiviert); „Neue Revision ableiten“ nur ohne offenen Entwurf.

## Geräteliste und Geräteakte (DB-048, DB-049)

- **Geräteliste** `/geraete` (`DevicesPage`): Suche, Filter (Standort, Hersteller, Gerätetyp, Betriebsstatus), Sortierung nach Spalte, Seitenwahl, Pills für **Betriebsstatus** und **Fristenstatus** als getrennte Spalten (Konzept 7.4). Bis die Fristenberechnung am Gerät hängt, zeigt der Fristenstatus „Nicht bewertbar“; es wird nichts geraten. Gespeicherte Filter liegen lokal im Browser je Benutzer (`devicebook.deviceFilters.<userId>`). Unter 768 px erscheinen Karten statt der Tabelle. „Gerät anlegen“ nur mit `devices.manage`.
- **Geräteakte** `/geraete/:id` (`DevicePage`): Kopf mit Name, Betriebs- und Fristenstatus, Register Übersicht, Stammdaten, Technische Daten, Komponenten, Dokumente, Verlauf, Installation und Einweisung. Komponenten, Dokumente und Installation sind Leerzustände bis zu den jeweiligen Issues. Stammdaten (inkl. Standort, Raum, Abteilung) und technische Daten (`DynamicFieldForm` nach der Typversion, mit der das Gerät aufgenommen wurde) sind nur mit `devices.manage` bearbeitbar, sonst lesbar angezeigt; ein außer Betrieb genommenes Gerät ist nicht mehr bearbeitbar. „Außer Betrieb nehmen“ nur mit `devices.decommission`.
- Texte in der Gruppe `devices` (de/en/ru/tr); `devices.test.ts` prüft Liste, Filter, Seiten, gespeicherte Filter, Anlegen, Rechte, Bearbeiten, Serverfehler und Außerbetriebnahme.

## QR-Scan (DB-054)

- `/scan` (`ScanPage`, Navigation „QR-Scan“, Recht `devices.view`): Kamera mit Rückkamera-Vorgabe (`getUserMedia`), Dekodierung der Bilder mit **jsQR** (läuft in allen aktuellen Browsern, auch iOS Safari ohne `BarcodeDetector`). Erkannt wird die Etiketten-URL (`…/q/<43 Zeichen>`) oder das nackte Token; Fremdcodes werden als „nicht von DeviceBook“ gemeldet. Nach dem Treffer wird die Kamera beendet und `POST /qr/resolve` aufgerufen; bei Erfolg öffnet sich die Geräteakte.
- Fehlerfälle mit eigenem Text: Kamera verweigert, keine Kamera, Umgebung ohne Kamera-Zugriff (kein HTTPS), sonstiger Fehler (mit „Kamera erneut starten“), ungültiger/unbekannter Code (neutral), zu viele Versuche (429). **Ausweg ohne Kamera:** Eingabefeld für Code oder Link.
- `/q/:token` (`QrResolvePage`): das Ziel der gedruckten Links. Nicht angemeldet leitet der Routenwächter zur Anmeldung um und kehrt danach hierher zurück; die Seite lädt keine Gerätedaten, sondern löst das Token über die API auf. Jede Ablehnung (unbekannt, deaktiviert, fremd, nicht berechtigt) zeigt dieselbe neutrale Seite. Die Seite „Störung melden“ folgt mit dem Service-Modul; bis dahin öffnet der Scan die Geräteakte.
- Prüfung: Tests für Token-Erkennung, jeden Kamerazustand, manuelle Eingabe und beide Ergebnisse. Dass jsQR das vom PDF-Renderer erzeugte Etikett liest, wurde mit einem gerenderten Etikett (200 dpi) geprüft; eine Prüfung mit echten Smartphones steht noch aus.

## Dokumente in der Geräteakte (DB-057)

- Register „Dokumente“ (`DeviceDocuments.vue`): Liste mit Titel, Art, Sichtbarkeit (nur mit `content.view_internal`), aktueller Fassung (Name, Größe, Datum) und Prüfstatus; Aktionen Vorschau, Herunterladen, Neue Fassung, Bearbeiten (Schreibrechte `documents.manage`); alle Fassungen aufklappbar mit Anmerkung und Hochlader.
- **Upload** im Dialog (Datei, Titel, Art, Sichtbarkeit, Anmerkung) über `apiUpload` (XMLHttpRequest mit Fortschrittsbalken, CSRF und Sprache wie `api()`); Fehler der serverseitigen Inhaltsprüfung erscheinen am Dateifeld, der Dialog bleibt offen. Der Titel wird aus dem Dateinamen vorbelegt.
- **Prüfstatus:** „Wird geprüft“ lädt die Liste alle 4 s nach (höchstens 30-mal), „Gesperrt“ zeigt den Befund, „Prüfung offen“ den Scanfehler. Gesperrte oder ungeprüfte Fassungen haben keine Abruf-Schaltfläche.
- **Abruf und Vorschau** laufen über `fetchBlob` auf die berechtigte Route (Cookie-Sitzung, kein öffentlicher Link): Download als Blob, Bilder in einem Dialog, PDFs in einem neuen Tab. 423-Antworten (noch in Prüfung) werden als Hinweis gezeigt.
- Kunden sehen serverseitig nur kundensichtbare Dokumente; die Oberfläche blendet Sichtbarkeitsfelder ohne `content.view_internal` aus und bietet ohne Schreibrecht keinen Upload.
- Offen: PDF-Vorschau im eigenen Fenster statt eingebettet (die Sicherheitsrichtlinie verbietet das Einbetten per Rahmen); Prüfung im echten Browser steht aus.

## Import-Assistent (DB-059)

- `/geraete/import` (`ImportPage`, Recht `devices.import`, Schaltfläche „Importieren“ in der Geräteliste): vier Schritte mit Fortschrittsanzeige der Schritte.
  1. **Datei:** Kunde, Gerätetyp, CSV-Datei; Fehler der serverseitigen Prüfung (leer, keine CSV, doppelte Spaltennamen, zu viele Zeilen) erscheinen am Dateifeld.
  2. **Zuordnung:** erkannte Kodierung/Trennzeichen/Zeilenzahl, je Zielfeld eine Auswahl der Dateispalten (Vorschlag vorbelegt), Vorschau der ersten Zeilen, gespeicherte Vorlagen übernehmen oder die Zuordnung als Vorlage speichern. „Bezeichnung“ ist Pflicht, eine Spalte nur einmal.
  3. **Probelauf:** legt nichts an; Fortschrittsbalken (Abfrage alle 1,5 s), Ergebnis, Fehlerliste (erste 50) und Fehlerbericht als CSV.
  4. **Import:** erst nach Bestätigung des Probelaufs; Ergebnis, Abbruch jederzeit möglich (bereits angelegte Geräte bleiben), danach nur noch „Zur Geräteliste“.
- Die Zuordnung bleibt serverseitig am Lauf; nach einem Neuladen der Seite beginnt der Assistent neu (Fortsetzen offener Läufe folgt mit der Importübersicht).

## Übergabe-Assistent (DB-062)

- Schaltfläche „Übergeben“ im Kopf der Geräteakte, nur mit Recht `devices.handover` (Serviceorganisation) und nicht bei außer Betrieb genommenen Geräten. `DeviceHandoverDialog.vue` führt in drei Schritten: Zielkunde, Datum, Grund und neuer Standort (Pflicht, Raum/Abteilung optional) → Umfang je Datenkategorie (Voreinstellung vom Server, Pflichtkategorie gesperrt; offene Vorgänge blockieren oder werden mit übergeben) → Zusammenfassung mit deutlicher Warnung (was nicht übernommen wird, Verlust des Zugriffs, neuer QR-Code, nicht rückgängig zu machen) und Bestätigung.
- Fehler des Servers (422) führen zum betroffenen Schritt zurück. Nach Erfolg Hinweis auf das neue Etikett; danach zurück zur Geräteliste.
- Texte: Gruppe `handover` in de/en/ru/tr; Namen offener Vorgänge (`handover.blockers.<schlüssel>`) tragen die Module nach, die einen `HandoverBlocker` registrieren.

## Checklisten-Editor (DB-065)
`/katalog/checklisten` (Liste, Anlage mit Art und Gerätetyp) und `/katalog/checklisten/:id` (Editor) im Katalog-Reiter „Checklisten“. Der Editor wechselt zwischen den Versionen; nur ein Entwurf ist bearbeitbar (Reihenfolge ↑/↓, Pflicht, Einheit, Soll/Bereich, Quelle), eine freigegebene Version ist schreibgeschützt, Änderungen laufen über „Neue Version ableiten“. „Vorschau“ rendert die Punkte mit `ChecklistPreview`, der Komponente, die auch die Durchführung (#71) nutzt; so entspricht die Vorschau der Durchführung. Serverfehler (422) erscheinen am betroffenen Punkt. Aktionen erfordern `catalog.manage`.

## Wartung und Prüfung durchführen (DB-071)

- Seite `/aufgaben/:id` (`TaskRunPage.vue`, Recht `maintenance.view`; Durchführen mit `maintenance.perform`). Die Aufgabe liefert die Punkte der **festgeschriebenen Checklistenversion** mit (`checklist_items`), auch ohne Katalogrecht.
- Ablauf: ein Schritt je Checklistenpunkt (Ja/Nein mit großen Schaltflächen, Messwert mit Einheit, Sollbereich und Quelle sowie sofortiger Abweichungsanzeige, Text, Foto), Pflichtpunkte sperren „Weiter“, am Ende eine Zusammenfassung (fehlende Pflichtpunkte, Abweichungen) mit Datum, Bemerkung und Abschluss. Prüfungen zusätzlich: Ergebnis, Mängel (mit optionaler Folgeaufgabe) und – mit `devices.manage` – „Gerät sperren“; sie gehen über `/inspection-tasks/{id}/complete`.
- Fotos werden als Dokument (`photo`) am Gerät abgelegt; das Ergebnis speichert die Dokument-ID. Dafür braucht der Nutzer `documents.manage`, sonst erscheint ein Hinweis.
- **Lokaler Entwurfsspeicher** (`composables/draft.ts`, localStorage, Schlüssel `devicebook.draft.task.<id>`): jede Eingabe wird sofort gesichert; nach Verbindungsabbruch oder Neuladen wird der Entwurf wiederhergestellt (mit Option „verwerfen“) und erst nach erfolgreichem Abschluss gelöscht. Fotos werden nicht lokal vorgehalten; ein Verbindungsabbruch während des Hochladens erfordert eine Wiederholung.
- Bedienung auf Smartphones: Schaltflächen mit mindestens 48–56 px Höhe, eine Spalte, Kamera-Aufnahme direkt über das Dateifeld.
- Noch offen: die Einstiegsliste (Aufgaben, Kalender) folgt mit DB-076; bis dahin wird die Seite über den Aufgabenlink aufgerufen.

## Dashboard (DB-078)

- Startseite `/` (`DashboardPage.vue`) auf Basis von `GET /dashboard`, `/dashboard/deadlines`, `/dashboard/appointments`, `/dashboard/devices` (siehe `dashboard.md`): Kennzahlenkacheln (aktive Geräte, überfällige und bald fällige Fristen, gesperrte Geräte, Störungen, Termine, bei Service zusätzlich Messmittel), Fristenliste, Termine, gesperrte Geräte, Störungen.
- Filter nach Standort, Hersteller, Gerätetyp und Gerätestatus wirken auf Kacheln und Listen gleichermaßen (gleiche Abfrageparameter). Katalogfilter bleiben für Kundenbenutzer leer, wenn ihnen das Katalogrecht fehlt.
- Navigation: Fristenzeilen führen zur offenen Aufgabe (`/aufgaben/:id`), sonst zur Geräteakte; Termine zur Aufgabe, Geräte zur Geräteakte.
- Serviceanfragen und auslaufende Garantien zeigen „Noch nicht verfügbar“, bis diese Module gebaut sind. Leer-, Lade- und Fehlerzustand (mit erneutem Versuch) sind umgesetzt; die Kacheln brechen auf Smartphones auf zwei Spalten um. Hell/Dunkel über die Design-Tokens; in vier Sprachen (Test).
- Kacheln verlinken auf die gefilterte Geräteliste (`/geraete?operating_status=…&deadline_status=…`, Standort/Hersteller/Typ des Dashboards werden übernommen) bzw. den Kalender; die Geräteliste liest ihre Filter aus der Adresse und kennt jetzt den Filter `deadline_status` (gleiche Fristenbasis wie das Dashboard). Offen: keine Prüfung im echten Browser.
