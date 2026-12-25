# Eastcon DeviceBook – Entwicklungskonzept Version 1.0 (überarbeitet, Rev. 2)

| Merkmal | Beschreibung |
| --- | --- |
| Produktname | Eastcon DeviceBook |
| Produktfamilie | Eastcon Connect |
| Zielversion | 1.0 |
| Konzeptstand | 25. Dezember 2026 (Rev. 2) |
| Produkttyp | Mandantenfähige, modulare SaaS-Plattform zur Geräte- und Betriebsmittelverwaltung |
| Erster Anwendungsbereich | Eastcon Aesthetic Service / ALVI Prague |
| Zielmarkt | Branchen- und herstellerübergreifend |
| Status | Fach- und Entwicklungskonzept, noch keine technische Implementierung |

**Rev. 3 – Grundsatzentscheidungen:** (1) Neuentwicklung auf der grünen Wiese ohne Wiederverwendung bestehender Eastcon-Kerne; DeviceBook hat eigene Mandanten-, Benutzer- und Anmeldeverwaltung. (2) Einzige Anbindung in 1.0 ist Bizzify, und zwar nur für das Unternehmen Eastcon selbst (Eastcon-Mandant), nicht für Kundenmandanten. (3) Pflichtsprachen: Deutsch, Englisch, Russisch, Türkisch.

**Änderungen gegenüber Rev. 1:** neues Kapitel 4.1/5 (Organisationsmodell Mandant → Kunde, Zugriff, Übergaben, Support-Zugriff); getrenntes Statusmodell (7.4); Fristenregeln präzisiert (6.3); Service-Desk-Statusübergänge (12.2); erweitertes Datenmodell (17.2); Sprachen-/Datenschutzvorgaben (17.1, 17.4, 17.5); neu geordnete Meilensteine mit früher ALVI-Datenerfassung (18); messbare und nicht-funktionale Abnahmekriterien (19); erweiterte offene Entscheidungen (21); neues Kapitel 22 „Umsetzungskonzept".

## 1. Zielsetzung

Die erste Version von Eastcon DeviceBook ist eine eigenständig nutzbare, hersteller- und branchenunabhängige digitale Geräteverwaltung. Sie deckt gleichzeitig die grundlegenden Anforderungen von Eastcon Aesthetic Service ab.

Jedes physische Gerät erhält eine digitale Geräteakte, die es während seines gesamten Lebenszyklus begleitet (auch beim Umhängen zwischen Kunden, siehe 5.2). Betreiber verwalten Geräte, Standorte, Dokumente, Wartungen, Prüfungen, Garantien und Serviceanfragen in einem zentralen Portal. Serviceorganisationen verwalten ihre Kunden, deren Geräte und Serviceaufträge.

Das System ist nicht auf Kosmetikgeräte beschränkt. Weitere Gerätetypen werden durch konfigurierbare Datenfelder, Vorlagen und Regeln abgebildet, ohne den Systemkern ändern zu müssen.

### 1.1 Mögliche Einsatzbereiche

- Kosmetik und Ästhetik: Laser, IPL, HIFU, Radiofrequenzsysteme.
- Medizin und Pflege: Medizinprodukte, Diagnostik- und Pflegegeräte.
- Industrie und Produktion: Maschinen, Produktionsanlagen und Messgeräte.
- Handwerk und Bau: Werkzeuge, Baumaschinen und Prüfgeräte.
- IT und Telekommunikation: Server, Computer und Netzwerktechnik.
- Gebäudemanagement: Heizungen, Klimaanlagen und Aufzüge.
- Gastronomie: Küchengeräte und Kühlanlagen.
- Sport und Vereine: Sportgeräte, Platzpflege und Vereinsinventar.
- Landwirtschaft: Landmaschinen, Pumpen und Anlagen.
- Logistik: Gabelstapler und Fördertechnik.
- Brandschutz und Sicherheit: Feuerlöscher, Alarmanlagen und Sicherheitsgeräte.
- Öffentliche Einrichtungen: Verwaltungsinventar, Schul- und Betriebstechnik.

Die technische Erweiterbarkeit bedeutet nicht, dass die erste Version bereits geprüfte Branchenvorlagen für alle genannten Bereiche enthält. Das erste fachlich zu validierende Herstellerpaket ist ALVI Prague. Für Version 1.0 wird zusätzlich genau ein branchenfremdes **Referenzpaket** (Vorschlag: IT/Server oder Feuerlöscher) als Nachweis der Branchenneutralität mitgeliefert.

### 1.2 Produktstrategie

- Gemeinsamer branchenneutraler Kern.
- Konfigurierbare geräte- und modellbezogene Stammdaten, Dokumente, Checklisten und Fristen.
- Erweiterbare Branchenpakete, z. B. Aesthetic, Medical, Industry, Facility, IT, Craft, Safety, Fleet und Sports.
- Eigenständig nutzbar, auch ohne Servicevertrag mit Eastcon Aesthetic Service.
- Perspektivisch Vernetzung von Betreibern, Herstellern, Händlern, Serviceunternehmen und Prüfdienstleistern.
- Eigenständige Plattform ohne technische Abhängigkeit von anderen Eastcon-Produkten. Anbindung in 1.0 ausschließlich an Bizzify (nur für Eastcon selbst); weitere Produktanbindungen (z. B. Eastcon Connect) sind späteren Versionen vorbehalten.

### 1.3 Länderscope

- **Zielregion:** DACH (Deutschland, Österreich, Schweiz).
- **Erstversion 1.0:** ausschließlich **Deutschland**. Regeln, Vorlagen, Rechtsbezüge, Datenschutz, Fristen und Feiertage beziehen sich auf Deutschland. Österreich und Schweiz folgen in einer späteren Version.
- Technisch wird die Erweiterung vorbereitet: Regeln, Vorlagen und Katalogpakete tragen ein **Geltungsland** (Standard: DE); Standorte haben ein Land; Zeitzone, Datums-/Zahlenformate und Feiertagskalender hängen am Standort (Standard: Europe/Berlin). Der Gerätekatalog und die Herstellerpakete (z. B. ALVI Prague) sind länderunabhängig; länderspezifisch sind nur Prüf- und Dokumentationspflichten.
- Die Oberflächensprachen Deutsch, Englisch, Russisch und Türkisch bleiben unabhängig vom Länderscope bestehen.
- Datenschutz: DSGVO (Deutschland); Hosting bei Strato in Deutschland (17.6). Schweizer Datenschutzrecht (DSG) wird erst mit der Schweiz-Erweiterung betrachtet.
- Die Software weist keine pauschale Rechtskonformität aus (11). Länderspezifische Vorlagen für Deutschland werden fachlich geprüft und freigegeben, bevor sie produktiv genutzt werden.

## 2. Funktionsumfang und Modularchitektur der Version 1.0

| Modul | Kernfunktionen |
| --- | --- |
| Organization Center | Mandanten (Serviceorganisationen), Kundenorganisationen, Standorte, Räume und Abteilungen |
| User Management | Benutzer, Rollen und Berechtigungen, befristete Prüferzugänge |
| Device Catalog | Hersteller, Marken, Modelle und Gerätetypen |
| Device Management | Gerätebestand, Geräteakten, Komponenten, Historie, Umhängen zwischen Kunden |
| Device Designer | Individuelle Datenfelder, Gerätetypen und Fristenregeln |
| QR Center | QR-Codes, Geräteetiketten und Gerätepass |
| Document Center | Dokumente, Nachweise, Versionen und Zugriffe |
| Maintenance Center | Wartungsplanung, Intervalle, Durchführung und Protokolle |
| Inspection Center | Prüfarten, Checklisten, Prüfungen, Messmittel und Prüfprotokolle |
| Service Desk | Störungen, Tickets und Serviceanfragen |
| Warranty Center | Garantien, Fristen, Bedingungen und Garantiefälle |
| Notification Center | Erinnerungen und Benachrichtigungen |
| Report Center | Berichte, PDF-Protokolle, CSV-Import/-Export und Dokumentenexport |
| Customer Portal | Kundenportal als responsive, installierbare PWA |
| Administration | Systemeinstellungen, Modulverwaltung, Updates, Lizenzierung, Support-Zugriff |

Die Module greifen auf einen gemeinsamen Systemkern für Mandanten, Benutzer, Berechtigungen, Datenbankmigrationen, Ereignisse, Hintergrundjobs und Dokumente zu. Die Abhängigkeiten zwischen Modulen werden explizit dokumentiert (Modul-Manifest, siehe 22.3).

## 3. Benutzeroberfläche

### 3.1 Hauptnavigation

1. Dashboard
2. Geräte
3. Gerätekatalog
4. Standorte
5. Wartungen
6. Prüfungen
7. Serviceanfragen
8. Dokumente
9. Garantien
10. Benutzer
11. Einstellungen

Die Navigation wird abhängig von Rolle, Mandant, freigeschalteten Modulen und Berechtigungen angezeigt. Berichte, QR-Etiketten und Benachrichtigungen sind über Kontextmenüs und die Kopfleiste erreichbar.

### 3.2 Dashboard

- Gesamtzahl der registrierten und aktiven Geräte.
- Bevorstehende und überfällige Wartungen und Prüfungen.
- Übersicht gesperrter Geräte und offener Störungen.
- Offene Serviceanfragen.
- Auslaufende Garantien.
- Anstehende Termine.
- Filter nach Standort, Hersteller, Gerätegruppe und Gerätestatus.
- Direkte Navigation zur betreffenden Geräteakte oder zum Vorgang.

Die Serviceorganisation erhält eine rollenspezifische Übersicht über ihre Kunden, Geräte und Aufträge (alle oder zugewiesene). Kundenbenutzer sehen ausschließlich die Daten ihrer eigenen Kundenorganisation.

### 3.3 Kundenportal

- Mobile und Desktop-Geräteübersicht.
- Geräteakte und Dokumentenabruf.
- Anzeige anstehender Wartungen, Prüfungen und Garantiefristen.
- QR-Code-Scan und Geräteidentifikation.
- Erfassung von Störungen und Serviceanfragen.
- Nachverfolgung des Bearbeitungsstands.
- Zugriff auf freigegebene Berichte und Nachweise.
- Verwaltung mehrerer Standorte und berechtigter Mitarbeiter.
- Verwaltung der eigenen Benutzer durch den Kundenadministrator.
- Export eigener Geräte- und Dokumentendaten.

## 4. Organization Center – Mandanten und Standorte

Die Anwendung wird von Beginn an mandantenfähig aufgebaut. Ein Mandant kann mehrere Unternehmensteile beziehungsweise Standorte und eine standortbezogene Berechtigungsstruktur verwalten.

```text
Beauty Group GmbH (Mandant)
├── Studio Dresden
│   ├── Behandlungsraum 1
│   ├── Behandlungsraum 2
│   └── Lager
├── Studio Leipzig
│   ├── Behandlungsraum 1
│   └── Behandlungsraum 2
└── Studio Berlin
    ├── Behandlungsraum 1
    └── Technikraum
```

Zu jedem Standort können Räume, Abteilungen, Geräte und verantwortliche Mitarbeiter angelegt werden. Eine Geräteverlagerung wird mit Datum, bisherigem und neuem Standort sowie verantwortlicher Person protokolliert.

### 4.1 Organisationsmodell (Rev. 3)

DeviceBook ist ein SaaS-Produkt mit drei Ebenen:

```text
Plattform (Eastcon)
└── Mandant = Serviceorganisation (N Stück, zahlender Kunde der Plattform)
    ├── Servicemitarbeiter (Serviceleiter, Techniker, Administratoren)
    ├── Kunde A (Kundenorganisation; X Stück je Mandant)
    │   ├── Kundenbenutzer
    │   └── Standorte → Räume → Geräte
    ├── Kunde B
    │   └── ...
    └── Eigener Bestand der Serviceorganisation (optional)
```

- **Mandant (Ebene 1, harte Grenze):** eine Serviceorganisation, z. B. Eastcon Aesthetic Service. Daten verschiedener Mandanten sind vollständig getrennt (`tenant_id`).
- **Kunde (Ebene 2, Organisationsgrenze):** eine Betreiberfirma, die der Mandant betreut. Kunden gehören immer genau einem Mandanten. Ein Kundenbenutzer sieht ausschließlich die Daten seiner eigenen Kundenorganisation (`organization_id`); Servicemitarbeiter sehen alle oder zugewiesene Kunden ihres Mandanten.
- **Eigenbetreiber ohne Serviceleistung:** Ein Unternehmen, das nur seine eigenen Geräte verwaltet, ist ein Mandant mit genau einer Kundenorganisation („Eigener Betrieb"). Service-spezifische Funktionen (Kundenverwaltung, Serviceaufträge für Dritte) werden über Modul-/Lizenzeinstellungen ausgeblendet.
- Ein Mandant kann mit Zugangsdaten und Rollen mehrere Standorte und Kundenorganisationen verwalten; Geräte, Dokumente, Fristen, Serviceanfragen und Kataloge gehören zu einer Kundenorganisation innerhalb des Mandanten.
- Hersteller und Händler als eigene Mandantentypen sind erst ab 1.2 vorgesehen.

## 5. Zugriff, Zusammenarbeit und Übergaben (überarbeitet)

Die Trennung erfolgt auf zwei Ebenen (4.1): hart zwischen Mandanten, organisatorisch zwischen den Kunden eines Mandanten. Ein Zugriff über die Mandantengrenze hinweg gibt es in 1.0 nicht; er ist vollständig ausgeschlossen.

### 5.1 Zugriff innerhalb eines Mandanten

- **Servicemitarbeiter** erhalten Zugriff auf alle Kunden des Mandanten oder auf zugewiesene Kunden/Standorte (Zuständigkeiten).
- **Kundenbenutzer** (Kundenadministrator, Standortleiter, Mitarbeiter, Leseberechtigte) sehen ausschließlich ihre Kundenorganisation. Den Kundenadministrator legt der Servicemitarbeiter an; dieser verwaltet danach seine eigenen Benutzer.
- **Sichtbarkeit von Inhalten:** Dokumente, Nachrichten und Notizen tragen eine Sichtbarkeitsstufe *intern* (nur Serviceorganisation) oder *für Kunde sichtbar*. Interne Notizen sind für Kundenbenutzer nie sichtbar.
- **Externe Prüfer** erhalten einen befristeten Zugang zu konkreten Prüfaufträgen/Geräten innerhalb des Mandanten (Einladung durch den Mandanten, Ablaufdatum, Widerruf).
- Jede Prüfung erfolgt serverseitig zentral (Policy-Schicht, 22.4) und wird im Audit-Log protokolliert.

### 5.2 Übergaben und Wechsel

- **Gerät einem anderen Kunden zuweisen (Gebrauchtverkauf, Umzug, Auflösung):** Die Serviceorganisation übergibt ein Gerät mit einem Übergabe-Assistenten von Kunde A an Kunde B (oder an einen Standort desselben Kunden). Die Geräte-ID und die technische Geräteakte bleiben erhalten. Ablauf:
  1. Auswahl von Gerät, Zielkunde und Übergabedatum; Grund (Verkauf, Umzug, Sonstiges).
  2. Prüfung offener Vorgänge (Serviceanfragen, geplante Wartungen/Prüfungen): abschließen, übergeben oder abbrechen.
  3. Umfang der Übernahme je Datenkategorie, mit Voreinstellung nach der Regel **„technische Historie ja, kaufmännisch und personenbezogen nein“**: **übernommen** werden Stammdaten, technische Daten, Komponenten, Garantien, Wartungs- und Prüfhistorie, Herstellerdokumente und Konformitätsnachweise; **nicht übernommen** werden Kundennotizen, personenbezogene Daten (Verantwortliche, Kontakte), Kaufbelege, Rechnungen und Preise, Einweisungsnachweise des Vorbesitzers sowie Serviceverlauf mit Kundenkommunikation. Die Serviceorganisation kann die Auswahl im Einzelfall anpassen.
  4. Garantien gehen mit dem Gerät auf den neuen Kunden über (sie hängen am Gerät, einschließlich Garantien der Komponenten); Garantiebedingungen und Nachweisdokumente zur Garantie bleiben erhalten, kaufmännische Belege des Vorbesitzers nicht.
  5. Der Vorbesitzer verliert den Zugriff; für ihn bleibt eine schreibgeschützte Archivkopie seiner Nachweise gemäß Aufbewahrungsregeln. Der neue Kunde sieht die Historie ab Übergabe vollständig und die übernommene Historie davor im gewählten Umfang.
  6. Der QR-Code wird neu ausgestellt, der alte deaktiviert; Standort, Raum und Verantwortliche werden neu zugewiesen (Pflicht).
  7. Der Vorgang wird in der Geräteakte (Standort-/Zuordnungshistorie) und im Audit-Log protokolliert; die Übergabe ist nur durch die Serviceorganisation (nicht durch Kundenbenutzer) möglich und kann nicht stillschweigend rückgängig gemacht werden (Korrektur durch neue Übergabe).
- **Wechsel der Serviceorganisation (Kunde wechselt den Mandanten):** In 1.0 über Export (PDF-Geräteakte, ZIP, CSV) und Import; keine automatische Übertragung zwischen Mandanten. Ein automatisierter Mandantentransfer ist für 1.1 zu prüfen.
- Bei Beendigung eines Kunden bleiben die Nachweise gemäß Aufbewahrungsregeln erhalten; der Zugriff der Kundenbenutzer endet oder wird auf Lese-/Exportzugriff reduziert.
- **Mehrere Serviceorganisationen je Kunde** sind nicht vorgesehen (entschieden): Ein Kunde gehört genau einem Mandanten.

### 5.3 Support-Zugriff durch die Plattformadministration

Systemadministratoren haben **keinen** dauerhaften Zugriff auf Mandantendaten. Ein Zugriff ist nur möglich

- zweckgebunden (Support-Ticket oder dokumentierter Anlass),
- mit Freigabe des Mandantenadministrators oder zeitlich eng begrenzt nach vertraglicher Grundlage,
- mit sichtbarer Kennzeichnung („Support-Zugriff aktiv") und
- vollständigem Eintrag im Audit-Log, der für den Mandanten einsehbar ist.

## 6. Device Catalog und Device Designer

### 6.1 Zentraler Gerätekatalog

- Hersteller und Marken.
- Gerätekategorien und Gerätetypen.
- Modelle und Modellvarianten.
- Modellbilder und technische Daten.
- Herstellerdokumente.
- Gerätespezifische Wartungs- und Prüfvorlagen.
- Modellrevisionen und deren Geltungsbereich.

Der Katalog hat zwei Ebenen: **globale Katalogdaten** (von der Plattform gepflegte Herstellerpakete, z. B. ALVI) und **mandanteneigene Katalogdaten**. Mandanten können globale Einträge verwenden oder davon eine eigene Kopie ableiten, verändern aber keine globalen Einträge. Katalogdaten und Geräteinstanzen werden strikt getrennt.

Die ALVI-Prague-Modelle bilden das erste Herstellerpaket. Produktdaten und Servicevorgaben sind anhand freigegebener Herstellerunterlagen zu erfassen. Jeder Vorlagenstand trägt Quelle, Freigabestatus (Entwurf, fachlich freigegeben, zurückgezogen), freigebende Person und Datum.

### 6.2 Dynamischer Gerätetyp-Designer

Administratoren definieren eigene Gerätetypen, Feldgruppen und Datenfelder über die Verwaltungsoberfläche.

| Feldtyp | Beispiel |
| --- | --- |
| Text | Seriennummer |
| Ganzzahl | Betriebsstunden |
| Dezimalzahl | Leistung |
| Datum | Inbetriebnahme |
| Auswahlliste | Schutzklasse |
| Mehrfachauswahl | Anwendungsbereiche |
| Ja/Nein | Mobiles Gerät |
| Datei | Konformitätserklärung |
| Bild | Typenschild |
| Verknüpfung | Zugehöriges Gerät |

Bezeichnungen, Beschreibungen und Auswahlwerte werden in einer Sprache erfasst und bei Bedarf per KI übersetzt angezeigt (siehe 17.4). Zu jedem Feld können Bezeichnung, Beschreibung, Pflichtfeldstatus, Validierungsregeln, Einheit, Feldgruppe, Anzeigereihenfolge, Sichtbarkeit und Durchsuchbarkeit/Filterbarkeit eingestellt werden.

Beispiele unterschiedlicher Gerätetypen:

| Gerätetyp | Individuelle Felder | Beispiele für Vorlagen |
| --- | --- | --- |
| Kosmetiklaser | Wellenlänge, Laserklasse, Handstück-Seriennummer, Betriebsstunden, länderspezifische Dokumentationspflichten | Herstellerspezifische Wartung, Funktionsprüfung |
| Server | Prozessor, RAM, Betriebssystem, IP-Adresse, Rack-Position | Hardwareprüfung, Backup-Kontrolle |
| Feuerlöscher | Löschmittel, Füllmenge, Brandklasse, Herstellungsdatum, Montageort | Zustandskontrolle, wiederkehrende Prüfung |
| Gabelstapler | Tragfähigkeit, Antriebsart, Betriebsstunden, Hubhöhe, Batterie | Wartung, wiederkehrende Prüfung |
| Elektrowerkzeug | Leistung, Spannung, Schutzklasse, Inventarnummer, Verantwortlicher | Funktionskontrolle, elektrische Prüfung soweit erforderlich |

**Versionierung und Migration:** Gerätetypen und Vorlagen sind versioniert. Eine Geräteinstanz referenziert die Typversion, mit der ihre Werte erfasst wurden. Änderungen (neues Pflichtfeld, geänderter Feldtyp, entferntes Feld) erzeugen eine neue Typversion und verändern bestehende Datensätze nicht. Geräte werden ausdrücklich oder per Sammelaktion auf die neue Version migriert; fehlende Pflichtwerte erscheinen als „unvollständig" (siehe 7.4), nicht als stille Änderung. Entfernte Felder werden archiviert, nicht gelöscht. Ob eine Prüfung vorgeschrieben ist und welche Werte gelten, muss gerätespezifisch fachlich validiert werden.

**Zentrale Architekturentscheidung:** Neue Gerätetypen und deren Datenstrukturen müssen ohne Änderung des Programmcodes angelegt werden können.

### 6.3 Fristenregeln im Designer (neu)

Fristenregeln sind Teil von Gerätetyp bzw. Modell (versioniert, mit Quelle und Freigabestatus):

| Eigenschaft | Möglichkeiten in 1.0 |
| --- | --- |
| Intervallart | Zeitintervall (Tage/Monate/Jahre); zählerbasiert (Betriebsstunden oder Zyklen aus einem Zählerfeld); „was zuerst eintritt" als Kombination |
| Bezugsdatum | Durchführungsdatum der letzten Maßnahme, ursprünglicher Fälligkeitstermin (feste Raster) oder Inbetriebnahme |
| Toleranz/Kulanz | optional, mit Quelle |
| Warnzeiträume | Standard, überschreibbar je Mandant |
| Regelquelle | Pflichtangabe: Herstellerangabe, Vertrag, Norm/Vorschrift, interne Festlegung |

Ein geplanter Termin verlängert keine Frist. Eine Frist wird erst durch eine dokumentiert abgeschlossene Durchführung neu berechnet. Alle Fristen werden als Datum mit der Zeitzone des Standorts (Standard Europe/Berlin) gespeichert und gerechnet. Zählerbasierte Fristen benötigen aktuelle Zählerstände (manuelle Erfassung in 1.0; automatische Übernahme erst ab 2.0).

## 7. Device Management – Digitale Geräteakte

Jedes physische Gerät erhält eine unveränderliche interne UUID beziehungsweise Geräte-ID. Hersteller, Modell und Seriennummer dienen als zusätzliche Identifikationsmerkmale. Die Kombination Hersteller + Seriennummer wird auf mögliche Dubletten geprüft (Warnung, bei Identität innerhalb eines Mandanten Sperre).

### 7.1 Allgemeine Stammdaten

- Geräte-ID und optionale Inventarnummer.
- Hersteller, Modell, Gerätetyp und Seriennummer.
- Typenschildfoto und Gerätefotos.
- Baujahr, Anschaffung, Lieferant und Inbetriebnahme.
- Betreiber, Standort, Raum und verantwortliche Person.
- Betriebsstatus und Außerbetriebnahmedatum.
- Optionaler regulatorischer Status mit dokumentierter Quelle.
- Gerätetypspezifische technische Felder.

### 7.2 Register der Geräteakte

| Register | Inhalt |
| --- | --- |
| Übersicht | Status, Gerätedaten, Fristen und offene Vorgänge |
| Stammdaten | Identifikation, Betreiber, Standort und Verantwortliche |
| Technische Daten | Modell- und Gerätetypfelder |
| Dokumente | Anleitungen, Kaufnachweise, Konformitätsdokumente und Berichte |
| Installation und Einweisung | Datum, Personen, Nachweise |
| Wartungen | Wartungsplan, Durchführung, Ergebnisse und Protokolle |
| Prüfungen | Prüfart, Messwerte, Ergebnis und Fristen |
| Störungen und Reparaturen | Tickets, Fehlerbild, Maßnahmen und Serviceberichte |
| Garantie | Garantiezeiträume, Bedingungen und Fälle |
| Komponenten und Zubehör | Zugeordnete Baugruppen, Handstücke und Module |
| Standorthistorie | Standort- und Zuordnungsänderungen, Geräteübergänge |
| Änderungshistorie | Benutzer, Zeitpunkt, Ereignisse, Dokumentenverweise |

### 7.3 Komponenten und Hierarchien

Geräte können hierarchisch verknüpft werden. Ein Lasersystem kann beispielsweise mehrere Handstücke enthalten, die eigene Seriennummern, Wartungsfristen und Garantiezeiten besitzen. Komponenten sind vollwertige Geräte mit Elternbezug; ein Wechsel einer Komponente zwischen Geräten wird historisiert. Zyklen in der Hierarchie sind unzulässig.

### 7.4 Statusmodell (überarbeitet: zwei getrennte Felder)

**A) Fristenstatus (berechnet, je Frist und aggregiert je Gerät):**

- In Ordnung.
- Bald fällig (innerhalb des Warnzeitraums).
- Überfällig.
- Unvollständig / nicht bewertbar (z. B. keine Regel oder fehlender Zählerstand).

**B) Betriebs- und Freigabestatus (manuell bzw. durch dokumentierte Ereignisse gesetzt):**

- Aktiv / keine dokumentierten Blocker.
- Störung gemeldet / in Reparatur.
- Gesperrt (mit Grund, sperrender Person und Datum).
- Außer Betrieb / ausgesondert.
- Ungeklärt (z. B. bei Datenübernahme).

Ein geplanter Termin oder ein abgeschlossenes Wartungsereignis hebt eine Gerätesperre nicht automatisch auf. Die Aufhebung erfolgt ausschließlich durch eine berechtigte, dokumentierte Freigabe. Ein überfälliger Fristenstatus sperrt das Gerät nicht automatisch; Mandanten können jedoch eine Regel „bei Überfälligkeit Sperrvorschlag erzeugen" aktivieren.

## 8. QR Center – QR-Codes und Geräteetiketten

- Automatisches Erzeugen eines individuellen QR-Codes pro Gerät.
- Druckbare Geräteetiketten als PDF.
- Konfigurierbare Etikettenlayouts.
- QR-Scanner innerhalb der PWA.
- Aufrufen der Geräteakte und Erstellen einer Störungsmeldung direkt am Gerät.
- Deaktivieren und Neuausstellen eines QR-Codes.

Der öffentlich lesbare QR-Code enthält nur eine nicht erratbare Referenz (zufälliger Token, mindestens 128 Bit Entropie, serverseitig als Hash gespeichert, ohne Geräte- oder Mandantenbezug in der URL). Vertrauliche Geräte- und Kundendaten werden nur nach Anmeldung und serverseitiger Berechtigungsprüfung angezeigt. Ohne Anmeldung zeigt die Seite ausschließlich die Anmeldung und optional einen vom Betreiber konfigurierbaren, nicht vertraulichen Hinweis (z. B. „Bei Störung bitte Empfang kontaktieren"). Aufrufe sind gegen Massenabfragen ratenbegrenzt. Deaktivierte Codes zeigen eine neutrale Meldung.

## 9. Document Center – Dokumente

- Gerätespezifische und modellbezogene Dokumentenablage.
- Dokumententypen, Kategorien und Zuordnung zu Geräten, Ereignissen und Vorgängen.
- Bedienungsanleitungen, technische Unterlagen, Kaufbelege, Installations- und Einweisungsnachweise.
- Wartungs-, Prüf- und Reparaturprotokolle.
- Dateityp- und Größenprüfung (Inhaltserkennung, nicht nur Dateiendung), Schadcodeprüfung per Virenscanner vor Freigabe, Zugriffsbeschränkung.
- Dokumentenversionierung mit nachvollziehbarer Historie.
- Sichtbarkeitsstufen (intern / mandantenweit / für Service-Partner freigegeben).
- Export berechtigter Dokumente.

Dateien liegen außerhalb des öffentlichen Webverzeichnisses und werden ausschließlich über geschützte, berechtigungsgeprüfte Endpunkte ausgeliefert (keine direkten Dateipfade). Abgeschlossene Berichte werden nicht stillschweigend überschrieben. Korrekturen erfolgen über nachvollziehbare neue Fassungen. Abgeschlossene PDF-Protokolle werden mit Prüfsumme (Hash) abgelegt.

## 10. Maintenance Center – Wartungsmanagement

- Individuelle Wartungsintervalle je Gerät (auf Basis der Fristenregeln aus 6.3).
- Hersteller- und modellbezogene Wartungsvorlagen.
- Wiederkehrende Wartungsaufgaben und Kalender.
- Zuständigkeiten und Auftragszuordnung.
- Digitale, versionierte Wartungschecklisten.
- Pflichtfelder, Messwerte mit Einheit, Fotos und Feststellungen.
- Dokumentation der verantwortlichen Person, des Ergebnisses und der durchgeführten Arbeiten.
- Erstellung eines Wartungsprotokolls als PDF.
- Ermittlung der nächsten Wartungsfrist nach freigegebener Regel und dokumentierter Durchführung.

Die Regelquelle (Herstellerangabe, Vertrag oder andere einschlägige Grundlage) wird hinterlegt. Ein geplanter Termin allein verlängert die bestehende Frist nicht.

## 11. Inspection Center – Prüfmanagement

- Frei definierbare Prüfarten.
- Versionierte gerätespezifische Prüfchecklisten.
- Soll- und Istwerte, Einheiten und dokumentierte Sollwertquelle.
- Messmittelverwaltung (Messmittel, Seriennummer, Kalibrierdatum und -frist) und Zuordnung zur Prüfung; ein Messmittel mit abgelaufener Kalibrierung wird bei der Prüfung markiert.
- Prüfungsergebnisse, Mängel und Folgemaßnahmen.
- Digitale Prüfprotokolle als PDF.
- Dokumentierte Sperrung und Freigabe durch berechtigte, entsprechend qualifizierte Personen.
- Getrennte Verwaltung der nächsten Prüffrist.

Die Software unterstützt die gerätespezifische Dokumentation, erteilt jedoch keine automatische technische oder rechtliche Sicherheitsfreigabe. Prüfarten, Intervalle und Sollwerte sind vor produktiver Nutzung für das jeweilige Gerät zu validieren. Die Anwendung wird nicht als pauschal rechtskonform oder behördlich zertifiziert ausgewiesen. Nationale Vorgaben werden nicht pauschal abgebildet, sondern nur als fachlich freigegebene, länderbezogene Vorlagen.

## 12. Service Desk – Serviceanfragen und technische Bearbeitung

Eastcon Aesthetic Service muss bereits in Version 1.0 Serviceanfragen vom Eingang bis zur dokumentierten technischen Erledigung bearbeiten können.

### 12.1 Funktionen

- Serviceanfrage durch Betreiber, direkt aus der Geräteakte oder per QR-Code.
- Erfassung von Fehlerbild, Leistungswunsch, Gerät, Standort und Priorität.
- Fotos und Anhänge, ohne Patienten- oder Behandlungsdaten (siehe 17.5).
- Zuweisung eines Serviceverantwortlichen bzw. Technikers.
- Rückfragen und Kommunikation im Vorgang (Nachrichten mit Sichtbarkeit *für Kunden* oder *intern*).
- Prüfung der vorhandenen Gerätehistorie und Garantieinformationen.
- Terminvereinbarung und Kalender.
- Dokumentation der ausgeführten Arbeiten.
- Zuordnung von Wartungs- oder Prüfprotokollen.
- Abschlussbericht und Rückmeldung an den Betreiber.

### 12.2 Status, Übergänge und Prioritäten

Statuswerte: Neu, Rückfrage, in Bearbeitung, Termin geplant, in Arbeit, wartet auf Ersatzteil, Abschlussprüfung, abgeschlossen, storniert.

| Von | Erlaubte Übergänge | Wer |
| --- | --- | --- |
| Neu | in Bearbeitung, Rückfrage, storniert | Serviceleiter/Techniker; Kunde darf stornieren |
| Rückfrage | in Bearbeitung, storniert | Antwort des Kunden oder Service |
| in Bearbeitung | Termin geplant, Rückfrage, wartet auf Ersatzteil, storniert | Techniker/Serviceleiter |
| Termin geplant | in Arbeit, in Bearbeitung, storniert | Techniker/Serviceleiter |
| in Arbeit | wartet auf Ersatzteil, Abschlussprüfung | Techniker |
| wartet auf Ersatzteil | in Arbeit, in Bearbeitung | Techniker/Serviceleiter |
| Abschlussprüfung | abgeschlossen, in Arbeit | Serviceleiter (Vier-Augen-Prinzip, konfigurierbar) |
| abgeschlossen / storniert | (final; Wiedereröffnung nur mit Begründung als neuer Vorgang mit Verweis) | Serviceleiter |

Prioritäten: *niedrig, normal, hoch, dringend (Gerät nicht nutzbar)*. SLA-Fristen und Eskalationen sind in 1.0 nicht enthalten (siehe 1.1 Serviceverträge).

```text
Anfrage → Eingangsprüfung → Diagnose/Rückfrage → Terminplanung
→ Technische Durchführung → Ergebnisdokumentation
→ Abschlussbericht → Ablage in der Geräteakte
```

Die vollständige kaufmännische Abwicklung einschließlich Angeboten, Freigaben, Rechnungen, Materialwirtschaft und Bizzify-Anbindung ist späteren Ausbaustufen vorbehalten.

## 13. Warranty Center – Garantieverwaltung

- Kaufdatum und Garantiebeginn.
- Garantielaufzeit und Ablaufdatum.
- Hersteller- und Händlergarantie.
- Separate Garantien für Komponenten und Handstücke.
- Garantiebedingungen und Nachweisdokumente.
- Erfassung von Garantieverlängerungen.
- Automatische Hinweise vor Ablauf der Garantie.
- Zuordnung und Dokumentation von Garantiefällen.

Die Garantieakte dokumentiert vorhandene Informationen und Entscheidungen; sie erzeugt nicht automatisch einen Garantieanspruch.

## 14. Notification Center – Benachrichtigungen und Fristen

- Wartungs-, Prüf-, Kalibrier- und Garantiefristen.
- Konfigurierbare Warnzeiträume, beispielsweise 90, 30 und 7 Tage vor Fälligkeit.
- Nachricht bei erreichter oder überschrittener Frist.
- Benachrichtigung über Serviceanfragen, Termine und Statusänderungen.
- In-App- und E-Mail-Benachrichtigungen; Push als technisch vorgesehener Erweiterungskanal.
- Empfänger nach Rolle, Standort und Zuordnung; persönliche Einstellungen je Benutzer (Kanal, Sammelzusammenfassung).
- Protokollierung versendeter Benachrichtigungen; Vermeidung doppelter Nachrichten durch eindeutigen Schlüssel (Ereignis + Schwelle + Empfänger).

## 15. Report Center – Berichte, Import und Export

- Gerätebestandslisten und Standortübersichten.
- Übersicht anstehender und überfälliger Wartungen und Prüfungen.
- Servicefallübersichten.
- Garantieübersichten.
- PDF-Wartungs- und Prüfprotokolle.
- PDF-Geräteakte sowie ZIP-Export berechtigter Dokumente.
- CSV-Import von Gerätebeständen mit Feldzuordnung, Validierung, Dublettenprüfung, Probelauf (Vorschau ohne Speichern) und Fehlerbericht.
- CSV-Export von Gerätebeständen.

Große Exporte und PDF-Erzeugungen laufen asynchron als Hintergrundjob; das Ergebnis wird als zeitlich begrenzt abrufbarer Download bereitgestellt. Kunden müssen ihre berechtigten Nachweise auch bei Vertragsende entsprechend den anwendbaren Aufbewahrungs- und Zugriffsregeln abrufen können (Auslaufphase mit reinem Lese- und Exportzugriff, Dauer in Frage 21.4 festzulegen).

## 16. User Management – Rollen und Berechtigungen

| Rolle | Zugriff |
| --- | --- |
| Systemadministrator | Plattformverwaltung; Kundendaten nur über Support-Zugriff (5.3) |
| Mandantenadministrator | Gesamte Serviceorganisation: Kunden, Benutzer, Einstellungen |
| Kundenadministrator | Eigene Kundenorganisation und deren Benutzer |
| Standortleiter | Zugewiesene Standorte |
| Mitarbeiter | Zugewiesene Geräte und Funktionen |
| Techniker | Zugewiesene Service- und Prüfaufträge (eigener Mandant oder freigegebene Betreibergeräte) |
| Serviceleiter | Freigegebener Bereich der Serviceorganisation, Statusfreigaben |
| Externer Prüfer | Zeitlich und sachlich freigegebene Prüfaufträge (befristeter Zugang, 5.1) |
| Leseberechtigter | Definierte Dokumente und Geräte |

Rollen gehören zu einem Mandanten; Personen mit Zugang zu mehreren Mandanten (z. B. Techniker) haben je Mandant eine Rolle. Berechtigungen sind pro Modul, Aktion und Objekt zu kontrollieren; mandanteneigene Rollen können aus Berechtigungsbausteinen zusammengesetzt werden. Die Mandantentrennung gilt serverseitig auch für API-Abfragen, Suchfunktionen, Berichte, QR-Aufrufe, Exporte und direkte Dateidownloads.

## 17. Administration und technische Architektur

### 17.1 Technische Basis

| Bereich | Zielarchitektur |
| --- | --- |
| Backend | PHP 8.3+ |
| Datenbank | MySQL 8 oder MariaDB 10.11+ (JSON-Spalten verfügbar) |
| Frontend | Responsive Webanwendung (Single-Page-App mit Komponentenframework, siehe 22.2) |
| Mobile Oberfläche | Installierbare PWA |
| Schnittstellen | Versionierte REST API (`/api/v1`), OpenAPI-Spezifikation, tokenbasierte Authentifizierung |
| Architektur | Modulares Backend mit dokumentierten Modulabhängigkeiten |
| Hintergrundverarbeitung | Job-Queue (Benachrichtigungen, PDF, Exporte, Virenscan, Fristberechnung) |
| Modulverwaltung | Installation/Aktivierung, Versionsverwaltung, Update- und Migrationssystem |
| Mandanten | Serverbasierte Mandantenisolierung |
| Lizenzierung | Lizenzverwaltung und Funktionsfreischaltung |
| Sprache | Mehrsprachig von Beginn an: Deutsch, Englisch, Russisch, Türkisch (siehe 17.4) |
| Sicherheit | Rollenmodell, MFA (Pflicht für Administrator-, Service- und Prüferrollen; optional für übrige), sichere Sitzungen, Audit-Log |
| Dokumente | Geschützte, versionierte Ablage außerhalb des Webverzeichnisses |
| Betrieb | Hosting bei Strato (Deutschland), Backup, Restore-Test, Monitoring und getrennte Testumgebung (17.6) |

DeviceBook wird als vollständige Neuentwicklung („grüne Wiese") umgesetzt. Mandanten, Benutzer, Anmeldung, Rollen, Lizenzierung und Dokumentenablage werden im eigenen Systemkern realisiert; bestehende Eastcon-Kerne und -Module werden nicht wiederverwendet. Eine spätere Anbindung an Eastcon Connect bleibt über eine austauschbare Authentifizierungsschicht (z. B. OIDC) möglich.

### 17.2 Vorgesehenes Kern-Datenmodell

| Entitätsgruppe | Beispiele |
| --- | --- |
| Mandanten und Benutzer | tenants, users, user_organizations, roles, permissions, role_permissions |
| Organisation | organizations (Kunden je Mandant), organization_assignments (Zuständigkeiten), temporary_access (Prüfer), device_moves, support_access_sessions |
| Standorte | sites, site_rooms, departments |
| Katalog und Typen | manufacturers, device_types, device_type_versions, device_models, model_revisions, field_definitions, field_groups |
| Geräte | devices, device_field_values (bzw. JSON-Spalte, siehe 22.5), device_components, device_assignments, device_status_events, counter_readings |
| Gerätepass | device_qr_tokens |
| Dokumente | documents, document_versions, document_links |
| Regeln und Fristen | requirements, rule_versions, due_dates |
| Ereignisse | installations, trainings, incidents |
| Wartung und Prüfung | maintenance_tasks, inspection_tasks, checklists, checklist_versions, checklist_items, checks, measurements, measuring_instruments, calibrations |
| Service | service_requests, service_messages, service_attachments, work_orders, appointments, service_reports |
| Garantie | warranties, warranty_extensions, claims |
| System | notifications, notification_preferences, notification_log, audit_events, exports, jobs, modules, licenses, contacts, content_language (Eingabesprache je Textinhalt), translation_cache (zwischengespeicherte KI-Übersetzungen je Text/Version/Zielsprache), translation_requests (Protokoll KI-Übersetzung), external_references (z. B. Bizzify-ID), integration_configs |

Dies ist ein logischer Modellvorschlag, noch kein finales SQL-Datenbankschema. Katalogdaten und individuelle Geräteinstanzen werden strikt getrennt. Fachliche Entitäten erhalten eindeutige IDs (UUID), Zeitstempel, Ersteller, Mandantenbezug (`tenant_id`, soweit zutreffend) sowie Versions- oder Ereignisbezug. Historisierte Daten (Status, Standort, Zuordnung) werden als Ereignisse gespeichert, nicht überschrieben.

### 17.3 Schnittstellen zur Eastcon-Produktfamilie

| System | Integration |
| --- | --- |
| Bizzify | Anbindung **nur für Eastcon selbst** (ein dedizierter Eastcon-Mandant in DeviceBook ↔ die Bizzify-Instanz von Eastcon). Kundenmandanten werden nicht mit Bizzify verbunden. |
| Alle übrigen Eastcon-Produkte (Connect, Clubbify, Communify, EInvoify) | In 1.0 keine Anbindung; keine technische Abhängigkeit. |

**Bizzify-Anbindung in 1.0:** Bizzify ist Single-Tenant ausgelegt; daher wird die Verbindung als genau eine Konfiguration am Eastcon-Mandanten geführt (Zugangsdaten, aktivierbar/deaktivierbar). Die konkreten Schnittstellenpunkte werden vor Alpha 2 festgelegt. Kandidaten (nach Prüfung der Bizzify-API zu bestätigen):

- Abgleich von Kunden/Kontakten (Bizzify → DeviceBook: Zuordnung einer Kundenorganisation oder eines Ansprechpartners im Eastcon-Mandanten zu einem Bizzify-Kontakt).
- Übernahme von Seriennummern/Geräten aus Bizzify beim Verkauf (Bizzify → DeviceBook, als Importvorschlag, nicht automatisch).
- Rückmeldung abgeschlossener Serviceeinsätze (DeviceBook → Bizzify, als Verweis/Beleg für die spätere Abrechnung).

Die vollständige kaufmännische Integration (Angebote, Aufträge, Rechnungen, Lager) folgt ab Version 1.1. Die Anbindung läuft über die versionierte REST-API und Ereignisse (Webhooks bzw. Jobs), mit Wiederholung bei Fehlern und Protokoll; DeviceBook ist ohne Bizzify voll funktionsfähig. Die Eastcon-Produkt-IDs (z. B. Bizzify-Kontakt-ID) werden als externe Referenzen am Datensatz gespeichert.

### 17.4 Mehrsprachigkeit (neu, Rev. 3 korrigiert)

Es gilt eine klare Trennung zwischen **festen Systemtexten** und **eingegebenen Inhalten**.

**A) Feste Texte der Oberfläche (mitgeliefert)**

Alle Texte der Anwendung (Menüs, Beschriftungen, Schaltflächen, Meldungen, Fehlertexte, E-Mail- und PDF-Vorlagen des Systems) sind fest hinterlegt und werden vom Produkt in **Deutsch (de), Englisch (en), Russisch (ru) und Türkisch (tr)** ausgeliefert.

- Die Oberflächensprache ist von jedem Benutzer in seinem Profil einstellbar und sofort wirksam; Standardsprache je Mandant und Kundenorganisation als Vorbelegung; Spracheinstellung auch vor der Anmeldung (Anmeldeseite, QR-Seite).
- E-Mails und Benachrichtigungen erscheinen in der Sprache des Empfängers.
- Die Texte werden im Entwicklungsprozess gepflegt (Textressourcen je Sprache, keine festen Texte im Code) und mit Releases ausgeliefert. **Die Übersetzung in Englisch, Russisch und Türkisch erstellt die KI, die den Code entwickelt, bereits bei der Erstellung der jeweiligen Funktion** (Deutsch als Quellsprache); neue oder geänderte Texte werden in allen vier Sprachen im selben Arbeitsschritt angelegt. Ein einheitliches Fachglossar (Gerät, Wartung, Prüfung, Garantie usw. je Sprache) sichert die Begriffe; eine automatische Prüfung im Build verhindert fehlende Schlüssel und Platzhalterfehler. Mandanten ändern sie nicht und übersetzen sie nicht per KI. Ein Release gilt erst als vollständig, wenn alle vier Sprachen vollständig sind; Fallback auf Englisch nur als technische Absicherung.

**B) Eingegebene Inhalte (Mandanten- und Benutzerdaten)**

Alles, was Benutzer oder Administratoren eingeben, wird in der Sprache der Eingabe gespeichert und nicht vorab in alle Sprachen gepflegt. Dazu gehören z. B. Feldbezeichnungen und Auswahlwerte im Designer, Katalogbeschreibungen, Checklisten- und Vorlagentexte, Dokumententitel, Notizen, Störungsbeschreibungen und Nachrichten. Zu jedem Eintrag wird die Eingabesprache gespeichert. Diese Inhalte können **auf Anforderung** per KI in die Sprache des Benutzers übersetzt werden (17.4.1).

**Weitere Vorgaben**

| Thema | Regelung |
| --- | --- |
| Formate | Datum, Zahl, Dezimaltrenner, Einheiten und Zeitzone je Benutzer-/Standorteinstellung |
| PDF-Protokolle | Systemtexte in der gewählten Sprache (de/en/ru/tr); eingegebene Inhalte so, wie sie erfasst wurden. Der abgeschlossene Bericht bleibt unveränderlich |
| Sortierung und Suche | Sprachabhängige Sortierung; türkische Groß-/Kleinschreibung (I/ı, İ/i) wird korrekt behandelt; Suche ignoriert Akzente/Sonderzeichen konfigurierbar |
| Datenbank/Schrift | UTF-8 (utf8mb4) durchgängig; PDF-Schriften mit vollständiger Latein-/Kyrillisch-/Türkisch-Abdeckung (z. B. Noto Sans) |
| ALVI-Herstellerpaket | Herstellervorlagen werden in der Sprache der Herstellerunterlagen erfasst und fachlich freigegeben; andere Sprachen über 17.4.1 |
| Schrift/Layout | Keine rechts-nach-links-Sprache; kyrillische und türkische Sonderzeichen (ı, İ, ş, ğ, ç, ö, ü) durchgängig unterstützt |

#### 17.4.1 KI-Übersetzung eingegebener Inhalte (auf Anforderung)

- **Auslösung:** Der Benutzer fordert die Übersetzung eines angezeigten Inhalts (Text, Checkliste, Nachricht, Dokumentenbeschreibung) per Schaltfläche „Übersetzen" an; die Zielsprache ist standardmäßig seine Oberflächensprache. Es gibt keine automatische oder vorsorgliche Übersetzung.
- **Original bleibt maßgeblich:** Die Übersetzung ist eine Anzeigehilfe, kennzeichnet sich als „maschinell übersetzt" und ist neben dem Original abrufbar. Sie ersetzt das Original nicht, wird nicht als fachlich freigegebene Fassung behandelt und ändert keine Daten, Fristen oder Vorlagen.
- **Zwischenspeicherung:** Das Ergebnis wird je Text, Version und Zielsprache zwischengespeichert, um Kosten zu sparen; bei Änderung des Originals wird es ungültig. Optional kann ein Berechtigter eine Übersetzung als Anzeigetext übernehmen.
- **Sicherheitsrelevante Inhalte:** Bei Wartungs-, Prüf- und Sicherheitsvorlagen weist die Anzeige ausdrücklich darauf hin, dass das Original maßgeblich ist. Eine Durchführung wird immer gegen das Original dokumentiert.
- **PDF:** Berichte enthalten keine maschinellen Übersetzungen, außer sie wurden beim Erzeugen ausdrücklich gewählt; sie sind dann gekennzeichnet.
- **Datenschutz:** Gesendet wird nur der angeforderte Text, keine Dateien. Enthält ein Inhalt Personendaten (z. B. Freitext), liegt es in der Verantwortung des Mandanten; ein Hinweis erscheint vor der ersten Nutzung. Die Funktion ist je Mandant aktivierbar und standardmäßig aus. **KI-Anbieter ist Claude (Anthropic)** über die Programmierschnittstelle. Anthropic ist ein Anbieter außerhalb des Hostings bei Strato; vor Aktivierung sind Auftragsverarbeitungsvertrag, Drittlandübermittlung, Speicherung/Aufbewahrung der Anfragen und die Nutzungsbedingungen zu prüfen und im Verzeichnis der Verarbeitungstätigkeiten zu dokumentieren.
- **Betrieb:** Claude über die Anthropic-API, Modell je Installation konfigurierbar (für Übersetzungen ein schnelles, kostengünstiges Modell), Anbieter hinter einer Schnittstelle (Provider-Adapter) austauschbar, Zugangsschlüssel nur serverseitig in der Konfiguration, Kontingent je Mandant, Protokoll jeder Anforderung (Benutzer, Zeit, Sprachpaar, Textumfang – ohne Textinhalt), Fehlerbehandlung ohne Datenverlust.
- Die Funktion ist optional: Das System ist ohne KI-Anbindung vollständig nutzbar; Oberfläche bleibt in allen vier Sprachen verfügbar.

### 17.5 Datenschutz und Datensicherheit (neu)

- Verarbeitet werden personenbezogene Daten von Benutzern, Mitarbeitern, Technikern und Ansprechpartnern. Es gilt das Prinzip der Datenminimierung. Eine Datenschutz-Folgenabschätzung und das Verzeichnis von Verarbeitungstätigkeiten sind vor Pilotbetrieb zu erstellen; Auftragsverarbeitung zwischen Plattformbetreiber und Mandanten ist vertraglich zu regeln.
- **Keine Patienten- oder Behandlungsdaten:** Hinweistexte an Foto-/Anhang-Uploads und im Service-Formular; Meldefunktion „enthält personenbezogene Daten Dritter" mit Sperrung/Löschung des Anhangs. Technisch kann dies nicht vollständig verhindert werden; es handelt sich um eine organisatorisch-technische Maßnahme.
- Aufbewahrung und Löschung: konfigurierbare Aufbewahrungsfristen je Dokumenten- und Ereignisart; Löschkonzept mit Sperrvermerk statt sofortiger Löschung bei laufenden Fristen.
- Audit-Log: nur anfügbar (append-only), keine Änderung oder Löschung durch Anwendungsbenutzer; relevante Lesezugriffe (Dokumentendownload, Support-Zugriff, Export) werden protokolliert.
- Verschlüsselung: TLS durchgehend; Ablage und Backups verschlüsselt; Geheimnisse außerhalb des Codes.
- Sicherheitstests: Penetrationstest vor Release Candidate.

### 17.6 Hosting und Betrieb (neu)

- **Hosting:** Strato, Rechenzentrum in Deutschland. Die Anwendung benötigt Hintergrundprozesse (Queue-Worker, Cron), einen Virenscanner, ausgehende HTTPS-Verbindungen (KI-Anbindung, E-Mail, Bizzify) und frei konfigurierbares PHP 8.3+. Das setzt einen **VPS, vServer oder Root-Server** mit Root-Zugriff voraus; klassisches Shared Webhosting reicht dafür voraussichtlich nicht (ClamAV, dauerhaft laufende Worker, Ressourcen). Das konkrete Strato-Produkt ist zu bestätigen (Frage 21.4).
- **Umgebungen:** getrennte Produktiv- und Testumgebung (ggf. zwei Server oder getrennte Instanzen); Test ohne echte Kundendaten.
- **Backup:** tägliche Datenbank- und Dateisicherung an einen vom Produktivserver getrennten Ort, verschlüsselt, mit regelmäßigem Restore-Test; Sicherungen verbleiben in Deutschland.
- **Sicherheit:** TLS, Firewall, automatische Sicherheitsupdates, Zugriff nur per SSH-Schlüssel, Monitoring von Speicherplatz, Queue und Zertifikaten, E-Mail-Versand mit SPF/DKIM/DMARC.
- **Skalierung:** Zunächst ein Server; bei wachsender Last Trennung von Datenbank und Anwendung. Dateiablage über die Abstraktionsschicht (22.2), damit Speicher später ausgelagert werden kann.
- **Auftragsverarbeitung:** Mit Strato ist ein Auftragsverarbeitungsvertrag abzuschließen.

## 18. Entwicklungsmeilensteine und Aufwand (konkretisiert)

### 18.1 Annahmen

- Die Entwicklung erfolgt KI-gestützt (Claude Code schreibt den Code, Tests und Übersetzungen der Systemtexte); ein Produktverantwortlicher entscheidet, prüft die Ergebnisse und gibt Meilensteine frei.
- Der Produktverantwortliche steht mindestens wöchentlich für Rückfragen und Abnahmen zur Verfügung; eine fachliche Person für ALVI-Daten und Vorlagenfreigabe ist anteilig verfügbar.
- Zielumgebung Strato (VPS/Root-Server) steht ab Phase 0 bereit; Anthropic-Datenschutzprüfung ist vor Beta 1 abgeschlossen.
- Die Wochenangaben sind **Kalenderwochen** und eine **grobe Annahme ohne Messgrundlage**. Sie werden nach Alpha 1 anhand der tatsächlichen Geschwindigkeit überprüft und angepasst. Ein Puffer von rund 20 % ist am Ende gesondert ausgewiesen.

### 18.2 Parallele Spuren

| Spur | Inhalt | Zeitraum |
| --- | --- | --- |
| Fachdaten | ALVI-Modelle, Herstellerunterlagen, Wartungs-/Prüfvorlagen erfassen und fachlich freigeben | ab Alpha 2 bis Release Candidate |
| Design-System | Design-Tokens, Komponenten, Hell/Dunkel, Mehrsprachigkeit im Layout (Grundlage: UI-Prototyp) | Phase 0 bis Alpha 2, danach laufend |
| Systemtexte | Deutsch als Quelle; Englisch, Russisch, Türkisch durch die Entwicklungs-KI im selben Arbeitsschritt (17.4) | laufend |
| Qualität | Automatische Tests, Isolationstestsuite, CI-Pipeline, Barrierefreiheitsprüfung | laufend |
| Datenschutz/Recht | DSFA, Verarbeitungsverzeichnis, AV-Verträge Strato und Anthropic, Lösch- und Aufbewahrungskonzept | Phase 0 bis Beta 1 |

### 18.3 Meilensteine

| Meilenstein | Entwicklungsumfang | Ergebnis / Abnahme | Wochen |
| --- | --- | --- | --- |
| Phase 0 – Vorbereitung | Strato-Server, Repository, CI/CD, Staging; Laravel-Grundgerüst, Design-System-Grundlage; technischer Spike (Mandanten-/Organisationsfilter, JSON-Feldmodell mit 50.000 Testgeräten, PDF, QR); Prüfung der Bizzify-API und Festlegung der Schnittstellenpunkte | Lauffähige leere Anwendung auf Staging; Spike-Ergebnisse und Entscheidung zum Feldmodell dokumentiert | 3–4 |
| 1.0 Alpha 1 | Systemkern: Mandanten, Kundenorganisationen, Benutzer, Rollen, Berechtigungen, Policy-Schicht, MFA, Audit-Log, Job-Queue, Modulverwaltung, Oberflächensprachen und Benutzerprofil, Kundenverwaltung der Serviceorganisation | Zwei Testmandanten und Kundenorganisationen laufen, Isolationstestsuite grün, Anmeldung mit MFA, Sprachumschaltung | 6–8 |
| 1.0 Alpha 2 | Standorte und Räume, Gerätekatalog (global und mandanteneigen), Gerätetyp-Designer mit Typversionen und Feldtypen, Fristenregel-Modell, Beginn ALVI-Datenerfassung | Ein neuer Gerätetyp ohne Codeänderung anlegbar; ALVI-Modell im Katalog | 5–7 |
| 1.0 Alpha 3 | Geräteakte mit Registern, Komponenten, Statusmodell (Frist/Betrieb), QR-Codes und Etiketten, Document Center mit Virenscan und Versionen, CSV-Import/-Export, Übergabe-Assistent | Gerät importieren, identifizieren, per QR öffnen, Dokumente ablegen, Gerät an anderen Kunden übergeben | 6–8 |
| 1.0 Beta 1 | Maintenance und Inspection Center: Checklisten mit Versionen, Durchführung, Messwerte, Messmittel, Fristberechnung, PDF-Protokolle, Gerätesperre und Freigabe, erste ALVI-Vorlagen im Entwurf | Wartung und Prüfung vollständig dokumentieren und als PDF ausgeben; Fristen korrekt (zeit- und zählerbasiert) | 8–10 |
| 1.0 Beta 2 | Service Desk mit Statusübergängen und Nachrichten, Garantieverwaltung, Notification Center (E-Mail, In-App), Kundenportal, PWA mit QR-Scan, Berichte, KI-Übersetzung eingegebener Inhalte, Bizzify-Anbindung für Eastcon | Servicefall von Anfrage bis Abschlussbericht am richtigen Gerät; Portal als PWA installierbar | 8–10 |
| 1.0 Release Candidate | Freigabe der ALVI-Vorlagen durch Fachperson, Pilotbetrieb mit Pilotkunden und Technikern, Sicherheits- und Funktionstests, Pentest, Restore-Test, Performance-Test, Behebung der Befunde | Alle Abnahmekriterien (Kap. 19) bis auf Produktivsetzung erfüllt | 6–8 |
| 1.0 Release | Abnahme, Behebung freigaberelevanter Fehler, Produktivsetzung, Übergabe, Betriebsdokumentation | Produktiv nutzbare Version | 2–4 |
| **Summe** | | **ca. 44–59 Wochen (rund 10–14 Monate)**, zuzüglich Puffer von ca. 20 % für Unvorhergesehenes | |

### 18.4 Kritischer Pfad und Abhängigkeiten

1. **Entscheidung zum Feldmodell** (Phase 0, Spike) bestimmt Datenmodell und Designer; ein Fehler hier wirkt in allen späteren Meilensteinen.
2. **Mandanten- und Organisationsfilter** (Alpha 1) ist Grundlage jeder weiteren Funktion; keine Fachmodule vor bestandener Isolationstestsuite.
3. **ALVI-Daten und Vorlagenfreigabe** (Fachspur) müssen für Beta 1 im Entwurf und für den Release Candidate freigegeben vorliegen; Verzögerungen dort verschieben den Release unmittelbar.
4. **Datenschutzfreigabe Anthropic** wird für die KI-Übersetzung in Beta 2 benötigt; ohne Freigabe bleibt die Funktion abgeschaltet und verzögert den Release nicht.
5. **Bizzify-Schnittstellenpunkte** müssen bis Alpha 2 festgelegt sein; die Umsetzung erfolgt in Beta 2.
6. **Pilotkunden und Techniker** müssen für den Release Candidate feststehen (Frage 21.6).

### 18.5 Reihenfolge innerhalb der Meilensteine

Jeder Meilenstein wird in Iterationen von zwei Wochen umgesetzt; jede Iteration endet mit lauffähigem, getestetem Stand auf Staging und einer kurzen Vorführung. Ein Meilenstein gilt als erreicht, wenn seine Abnahme (Spalte „Ergebnis / Abnahme") durch den Produktverantwortlichen bestätigt ist.

## 19. Abnahmekriterien für Version 1.0

**Funktional**

- [ ] Zwei voneinander getrennte Testmandanten können Geräte, Benutzer und Standorte verwalten; fremde Daten sind auch über direkte IDs, Suche, Berichte, Exporte und Downloads nicht erreichbar (automatisierter Test über alle API-Endpunkte).
- [ ] Innerhalb eines Mandanten sieht ein Kundenbenutzer von Kunde A keine Daten von Kunde B (inkl. direkter IDs, Suche, Berichte, Exporte, Downloads); interne Notizen und Dokumente der Serviceorganisation sind für Kundenbenutzer unsichtbar.
- [ ] Servicemitarbeiter sehen nur die ihnen zugewiesenen Kunden; ein befristeter Prüferzugang endet zum Ablaufdatum und bei Widerruf sofort.
- [ ] Die Serviceorganisation kann ein Gerät mit dem Übergabe-Assistenten einem anderen Kunden zuweisen: Der neue Kunde sieht die freigegebene Historie, nicht die ausgeschlossenen Kategorien; der Vorbesitzer verliert den Zugriff und behält eine Archivkopie; der QR-Code wird neu ausgestellt; Kundenbenutzer können die Übergabe nicht auslösen. Der Wechsel zu einer anderen Serviceorganisation ist über Export und Import möglich.
- [ ] Ein zusätzlicher Gerätetyp kann mit eigenen Feldern, Fristenregeln und Vorlagen ohne Änderung des Programmcodes eingerichtet werden; eine neue Typversion lässt bestehende Geräte unverändert.
- [ ] ALVI-Modell und mindestens ein branchenfremdes Referenzgerät können erfasst, gesucht und verwaltet werden.
- [ ] Ein Gerät mit Komponenten kann importiert (inkl. Probelauf und Fehlerbericht), eindeutig identifiziert, einem Standort zugewiesen und mit Dokumenten ergänzt werden.
- [ ] Ein QR-Code öffnet nach Anmeldung und Berechtigungsprüfung die richtige Geräteakte; ohne Berechtigung werden keine Gerätedaten preisgegeben.
- [ ] Wartungen und Prüfungen können anhand freigegebener, versionierter Vorlagen dokumentiert und als PDF ausgegeben werden.
- [ ] Fristberechnung (zeit- und zählerbasiert), Erinnerungen, Fristüberschreitung und ein geplanter Termin sind nachvollziehbar und getrennt abgebildet; Fristenstatus und Betriebsstatus sind getrennte Felder.
- [ ] Ein Servicefall kann von der Kundenanfrage bis zum Abschlussbericht am richtigen Gerät verfolgt werden; nur erlaubte Statusübergänge sind möglich.
- [ ] Garantielaufzeiten, Komponenten-Garantien sowie Ablaufhinweise funktionieren; Benachrichtigungen werden nicht doppelt versendet.
- [ ] Geräte- und Dokumentendaten können exportiert werden.
- [ ] Abgeschlossene Dokumente werden nachvollziehbar versioniert; Änderungen und relevante Zugriffe (inkl. Support-Zugriff) sind im Audit-Log protokolliert.
- [ ] ALVI-Vorlagen sind durch die zuständigen Fachpersonen vor dem Echtbetrieb freigegeben und dokumentiert.
- [ ] Alle festen Systemtexte (Oberfläche, E-Mails, PDF-Vorlagen) liegen vollständig in Deutsch, Englisch, Russisch und Türkisch vor; kyrillische und türkische Sonderzeichen werden in Anzeige, Suche, Sortierung und PDF korrekt behandelt; jeder Benutzer kann seine Oberflächensprache selbst einstellen.
- [ ] Eingegebene Inhalte lassen sich auf Anforderung per KI in die Sprache des Benutzers übersetzen; die Übersetzung ist gekennzeichnet, das Original bleibt maßgeblich, es werden keine Dateien gesendet, und die Funktion ist je Mandant deaktivierbar. Ohne Anforderung findet keine Übersetzung statt.
- [ ] Die Bizzify-Anbindung funktioniert für den Eastcon-Mandanten (inkl. Fehlerwiederholung) und ist für Kundenmandanten nicht verfügbar; DeviceBook arbeitet ohne Bizzify vollständig.

**Nicht-funktional**

- [ ] Performance: Geräteliste mit Filter und Suche antwortet bei 50.000 Geräten und 20 gleichzeitigen Benutzern im Median unter 500 ms (Zielwert, vor Beta festzuschreiben).
- [ ] PWA, Desktop-Ansicht und Berechtigungen sind auf definierten Zielgeräten/-browsern getestet (Testmatrix).
- [ ] Barrierefreiheit: Kernabläufe erfüllen WCAG 2.1 AA (Stichprobenprüfung).
- [ ] Backup und Wiederherstellung sind in einem dokumentierten Restore-Test erfolgreich durchgeführt; Zielwerte RPO/RTO sind festgelegt.
- [ ] Penetrationstest ohne offene kritische/hohe Befunde; MFA, Sitzungsverwaltung und Dateiprüfung geprüft.
- [ ] Datenschutz: Verzeichnis der Verarbeitungstätigkeiten, Löschkonzept und Auftragsverarbeitungsvertrag liegen vor.
- [ ] Mindestens ein Pilotkunde und ein Techniker haben den Release Candidate in einem dokumentierten Pilot abgenommen.

## 20. Abgrenzung und weitere Roadmap

| Zielversion | Erweiterungen |
| --- | --- |
| 1.1 | Serviceverträge und SLAs, Angebote, kaufmännische Auftragsverwaltung, Bizzify-Anbindung |
| 1.2 | Herstellerportal und Seriennummernimport |
| 1.3 | Erweiterte Techniker-App, Zeiterfassung und Ersatzteilverwaltung |
| 1.4 | Geräteausleihe, Vermietung, Leasing und Kostenmanagement |
| 1.5 | Offline-Modus, NFC und unterstützte Typenschilderkennung |
| 2.0 | IoT-Anbindung, Gerätelemetrie und vorausschauende Wartung |

Die Versionen stellen einen geplanten Entwicklungspfad dar; Detailumfang, technische Abhängigkeiten und Termine sind vor Beauftragung des jeweiligen Releases zu bestätigen. Da Techniker im Außeneinsatz häufig ohne stabile Verbindung arbeiten, ist zu prüfen, ob ein einfacher Offline-Zwischenspeicher (Entwürfe lokal sichern, später senden) bereits in 1.0 für Checklisten nötig ist (Frage 21.8).

## 21. Offene Entscheidungen vor dem Entwicklungsstart

1. ~~Wiederverwendung des Eastcon-Kerns~~ – **entschieden:** Neuentwicklung auf der grünen Wiese. Offen: Welche Bizzify-Schnittstellenpunkte (17.3) werden in 1.0 konkret umgesetzt, und welche Bizzify-API-Version/Funktionen stehen dafür zur Verfügung?
2. Welche ALVI-Modelle, Seriennummern und Herstellerunterlagen stehen für das erste Branchenpaket zur Verfügung, und bis wann?
3. Wer gibt Wartungs- und Prüfvorlagen fachlich frei (Name/Funktion, Freigabeprozess)?
4. Welches Unternehmen betreibt die Plattform, und welche Datenschutz-, Aufbewahrungs-, Lösch- und Zugriffsregeln gelten (inkl. Auslaufphase bei Vertragsende)? ~~Hosting~~ – **entschieden:** Strato, Deutschland. Offen: Welches Strato-Produkt (VPS, vServer, Root-Server) wird gebucht, und ist es für Virenscanner, Worker und die vorgesehene Last ausreichend?
5. Welche Funktionen werden im ersten Tarif- und Lizenzmodell freigeschaltet?
6. Welche Pilotkunden und Techniker nehmen den Release Candidate ab?
7. ~~Sprachen~~ – **entschieden:** Feste Systemtexte in Deutsch, Englisch, Russisch, Türkisch, übersetzt durch die Entwicklungs-KI bei der Codeerstellung; Oberfläche je Benutzer einstellbar; eingegebene Inhalte werden auf Anforderung per KI übersetzt (17.4.1). Keine zusätzliche Prüfung durch Muttersprachler (entschieden). ~~Länderscope~~ – **entschieden:** DACH als Zielregion, Version 1.0 nur Deutschland (1.3). Offen: Welche deutschen Rechts- und Normbezüge gelten für das ALVI-Paket (z. B. Anforderungen an Kosmetiklaser, Betreiberpflichten), und wer bestätigt sie fachlich?
8. Reicht ein Online-only-Betrieb für Techniker in 1.0, oder wird ein einfacher Offline-Zwischenspeicher benötigt?
9. ~~Mehrere Serviceorganisationen je Kunde~~ – **entschieden:** nicht vorgesehen. ~~Übergabe-Umfang, Garantieübertragung, Sonderfälle~~ – **entschieden:** technische Historie und Garantien gehen auf den neuen Kunden über, Kaufmännisches und Personenbezogenes nicht; keine Sonderfälle (auch bei Leasing ist der jeweilige Kunde für den Service zuständig).
10. Welche Zielgrößen gelten für Geräte-, Benutzer- und Mandantenzahlen sowie Verfügbarkeit (Grundlage für Performance- und Betriebsanforderungen)?
11. ~~KI-Anbieter~~ – **entschieden:** Claude (Anthropic API). Offen: Wer trägt die Kosten (Plattform, Mandant, Kontingent), und ist die Auftragsverarbeitung/Drittlandübermittlung mit Anthropic datenschutzrechtlich freigegeben?

## 22. Umsetzungskonzept (neu)

Dieses Kapitel beschreibt einen möglichen Weg zur Umsetzung. Es sind Empfehlungen für eine Neuentwicklung ohne Wiederverwendung bestehender Eastcon-Kerne.

### 22.1 Grundprinzipien

1. **Modularer Monolith statt Microservices:** Ein Deployment, ein Datenbankschema, klar getrennte Module mit definierten Schnittstellen. Geringer Betriebsaufwand, passend zu PHP/MySQL und einem kleinen Team; spätere Auslagerung bleibt möglich.
2. **Mandantensicherheit zentral, nicht pro Feature:** Alle Zugriffe laufen durch eine gemeinsame Policy-Schicht und einen mandantenbezogenen Datenzugriff (22.4).
3. **Konfiguration vor Code:** Gerätetypen, Felder, Vorlagen und Fristenregeln sind Daten (versioniert), nicht Programmcode.
4. **Ereignisbasiert:** Zustandsänderungen erzeugen Domänenereignisse (z. B. `MaintenanceCompleted`), auf die Fristen, Benachrichtigungen, Audit-Log und spätere Integrationen reagieren.
5. **API zuerst:** Web-App, PWA und spätere Techniker-App nutzen dieselbe versionierte API.

### 22.2 Empfohlener Technologie-Stack

| Bereich | Empfehlung | Begründung |
| --- | --- | --- |
| Backend-Framework | **Laravel** (entschieden) mit Sanctum für API-Authentifizierung | Bewährte Bausteine für Auth, Queue, Migrationen, Validierung, Tests, Mehrsprachigkeit; weit verbreitet und gut dokumentiert. Mandantentrennung (zwei Ebenen) wird selbst gebaut, nicht über ein Fremdpaket |
| Datenbank | MySQL 8 / MariaDB 10.11 | Vorgabe; JSON-Spalten für dynamische Feldwerte |
| Frontend | **Vue 3 + TypeScript + Vite**, Pinia, Tailwind CSS, eigenes Design-System mit ungestylter Komponentenbibliothek (z. B. shadcn-vue/Reka UI) | Eigenständige App über die REST-API; eigenes Erscheinungsbild statt Standard-Vorlagen von Laravel; Tastatur- und Screenreader-Unterstützung durch bewährte Bausteine |
| PWA | Service Worker (Workbox), Web-App-Manifest, Kamera-Zugriff für QR-Scan | Installierbar; Offline vorbereitet |
| Queue/Jobs | Datenbank-Queue mit dauerhaft laufendem Worker (Supervisor/systemd) und Cron (später Redis) | Läuft auf einem einzelnen Strato-Server ohne Zusatzdienste |
| PDF | Serverseitige HTML-zu-PDF-Erzeugung (z. B. mPDF/Dompdf oder Headless-Chromium) | Versionierte Protokollvorlagen |
| QR | Bibliothek zur QR-Erzeugung (SVG/PNG), Etiketten als PDF | |
| KI-Übersetzung | Provider-Adapter für einen KI-Dienst, nur auf Anforderung, Zwischenspeicher, Quoten und Protokoll (17.4.1) | Übersetzung eingegebener Inhalte; Systemtexte sind fest und nicht betroffen |
| Dateiprüfung | ClamAV-Scan im Job nach Upload (Datei in Quarantäne bis Freigabe), MIME-Prüfung | Erfüllt „Schadcodeprüfung" |
| Dateiablage | Abstraktionsschicht (lokal außerhalb Webroot, später S3-kompatibel), Prüfsummen | |
| Suche | Anfangs MySQL (indizierte Spalten + Volltext); bei Bedarf später dedizierte Suche | Weniger Betriebsaufwand |
| Authentifizierung | E-Mail/Passwort + TOTP-MFA, eigene Benutzerverwaltung; Auth-Schicht austauschbar (OIDC später möglich) | Keine Abhängigkeit von anderen Eastcon-Produkten |
| Tests | PHPUnit/Pest, Playwright (E2E), Mandantenisolations-Testsuite | |
| CI/CD | Automatisierte Pipeline: Lint, Tests, statische Analyse, Build, Staging-Deployment | |
| Betrieb | Strato (Deutschland), VPS/Root-Server (17.6); Staging und Produktion getrennt, tägliche Backups mit Restore-Test, Monitoring/Alerting | |

### 22.3 Modulstruktur und Code-Layout

```text
/app
  /Core            Mandanten, Benutzer, Policies, Audit, Events, Jobs, Settings
  /Modules
    /Organization  Mandanten, Kundenorganisationen, Standorte, Zuständigkeiten
    /Catalog       Hersteller, Modelle, Typversionen
    /Designer      Felddefinitionen, Fristenregeln
    /Devices       Geräte, Komponenten, Übergänge, Status
    /Documents
    /Maintenance
    /Inspection
    /ServiceDesk
    /Warranty
    /Notifications
    /Reports
    /Portal        API-Endpunkte und Ansichten für Kunden
  /Packs           Branchenpakete als Daten (z. B. alvi, it-reference)
/frontend          Vue-App (Admin- und Kundenportal, PWA)
/docs              API (OpenAPI), Architekturentscheidungen (ADR), Module
```

Jedes Modul hat ein **Modul-Manifest** (Name, Version, Abhängigkeiten, Berechtigungen, Migrationen, Ereignisse). Die Modulverwaltung prüft Abhängigkeiten beim Aktivieren und führt Migrationen aus. Module dürfen nur über öffentliche Schnittstellen (Services/Ereignisse) aufeinander zugreifen, nicht auf fremde Tabellen.

### 22.4 Mandantentrennung und Berechtigungen

- **Jede mandantenbezogene Tabelle** hat `tenant_id`. Der Datenzugriff läuft über eine Basisschicht, die `tenant_id` des angemeldeten Kontexts automatisch einsetzt (Global Scope); Zugriff ohne Mandantenkontext ist nur im Systemkontext möglich und wird protokolliert.
- **Policy-Schicht:** Jede Aktion auf ein Objekt wird durch eine Policy geprüft: (1) Gehört das Objekt zum Mandanten des Benutzers? (2) Gehört es zu einer Kundenorganisation, auf die der Benutzer Zugriff hat (eigene Organisation oder Zuständigkeit), und passt die Sichtbarkeitsstufe? (3) Hat die Rolle die Berechtigung für Modul und Aktion? (4) Passt der Objektbezug (Standort, Zuweisung)? Ein Zugriff ohne Policy-Prüfung ist per Code-Review-Regel und statischer Analyse zu verhindern.
- **Dateien und QR:** Auslieferung nur über Endpunkte, die dieselbe Policy nutzen; QR-Token wird erst nach Anmeldung in eine Geräte-ID aufgelöst.
- **Zweite Ebene:** Alle kundenbezogenen Tabellen (Geräte, Standorte, Dokumente, Serviceanfragen, Fristen) tragen zusätzlich `organization_id`. Die Basisschicht filtert für Kundenbenutzer automatisch auf deren Organisation; Servicemitarbeiter auf die ihnen zugewiesenen Organisationen.
- **Testsuite zur Isolation:** Automatisiert wird für jeden Endpunkt geprüft, dass ein Benutzer von Mandant B mit IDs von Mandant A keine Daten sieht, ändert oder herunterlädt, und dass ein Kundenbenutzer von Kunde A keine Daten von Kunde B im selben Mandanten erreicht (Abnahmekriterien 1 und 2).
- **Support-Zugriff:** Eigene, zeitlich begrenzte Sitzung mit Kennzeichnung und Audit (5.3).

### 22.5 Dynamische Felder – Datenhaltung

Empfehlung: **Hybridmodell.**

- Feste, häufig gefilterte Stammdaten (Seriennummer, Standort, Status, Fristen) als normale Spalten.
- Gerätetypspezifische Felder als **JSON-Dokument** je Gerät (`custom_fields`) mit Verweis auf `device_type_version_id`; Validierung gegen die Felddefinitionen im Backend.
- Für Felder, die als „durchsuchbar/filterbar" markiert sind, werden generierte Spalten bzw. eine Index-Tabelle (`device_field_index`: Gerät, Feld, Wert normalisiert) gepflegt.
- CSV-Import und -Export arbeiten über die Felddefinitionen (Feldzuordnung).

Dies vermeidet die Performance- und Komplexitätsprobleme eines reinen EAV-Modells und erhält die Konfigurierbarkeit. Alternative (reines EAV) bleibt bei sehr heterogenen Berichtsanforderungen zu prüfen; Entscheidung per Prototyp in Alpha 2.

### 22.6 Fristen, Benachrichtigungen und Hintergrundjobs

- **Fristberechnung:** Bei jedem relevanten Ereignis (Durchführung abgeschlossen, Zählerstand erfasst, Regel geändert) wird die zugehörige `due_date` neu berechnet und gespeichert (nicht nur zur Laufzeit). Ein täglicher Job (und ein Job je Zählerstand) bewertet den Fristenstatus.
- **Benachrichtigungen:** Ein Job erzeugt Benachrichtigungen für erreichte Schwellen (z. B. 90/30/7 Tage). Ein eindeutiger Schlüssel (`due_date_id` + Schwelle + Empfänger) verhindert Doppelversand. Versand über E-Mail mit Wiederholung bei Fehlern; Protokoll in `notification_log`.
- **PDF/Export/Virenscan:** asynchrone Jobs mit Status, Wiederholung und Fehlerprotokoll; Benutzer sehen den Fortschritt.
- Ausfallsicherheit: Idempotente Jobs, Überwachung der Queue-Länge, Alarm bei Rückstau.

### 22.7 Versionierung von Vorlagen und Protokollen

- Checklisten, Typen, Regeln und Protokollvorlagen werden als **unveränderliche Versionen** gespeichert; ein Entwurf wird durch Freigabe zur neuen Version.
- Eine Durchführung referenziert die verwendete Version; Messwerte und Ergebnisse werden als Datensatz plus erzeugtem PDF mit Hash festgehalten.
- Nachträgliche Korrekturen erzeugen eine neue Fassung mit Verweis und Begründung; die Vorgängerfassung bleibt abrufbar.

### 22.8 Frontend und PWA

- **Design-System:** Eigene Design-Tokens (Farben, Typografie, Abstände, Radien, Schatten), helles und dunkles Design, einheitliche Komponenten für Tabellen, Formulare, Dialoge, Statusanzeigen (Fristenstatus getrennt vom Betriebsstatus) und Karten. Layouts müssen die längeren russischen und deutschen Texte ohne Abschneiden aufnehmen. Die Standard-Starter-Vorlagen von Laravel werden nicht verwendet. Grundlage ist der UI-Prototyp (Dashboard, Geräteakte, mobile QR-Ansicht).
- Zwei Oberflächenbereiche in einer Codebasis: **Verwaltung** (Desktop-optimiert, Tabellen, Designer) und **Portal/Mobil** (Karten, große Bedienelemente, QR-Scan).
- QR-Scan über Kamera-API mit Fallback auf manuelle Eingabe.
- Installierbare PWA mit App-Shell-Cache; Formulardaten (Störungsmeldung, Checkliste) werden als lokaler Entwurf zwischengespeichert, solange das Absenden nicht möglich ist (einfacher Offline-Schutz, kein vollständiger Offline-Modus).
- Barrierefreiheit (WCAG 2.1 AA), Mehrsprachigkeit über Textressourcen, keine festen Texte im Code.

### 22.9 Vorgehen, Team und Aufwandsorientierung

- **Rollen:** Entwicklung durch eine programmierende KI; ein Produktverantwortlicher (Entscheidungen, Abnahmen, Fachwissen); eine fachliche Person für ALVI-Daten und Vorlagenfreigabe (anteilig); Strato-Betrieb und Datenschutz je nach Verfügbarkeit intern oder extern.
- **Vorgehen:** Iterationen von zwei Wochen; jede endet mit getestetem Stand auf Staging. Architekturentscheidungen als kurze ADR-Dokumente im Repository. Automatische Tests sind Pflicht für jede Funktion; Code wird nur nach grünem Testlauf übernommen.
- **Grenzen der KI-Entwicklung (Hinweis):** Fachliche Inhalte (ALVI-Vorlagen, Prüfintervalle, Rechtsbezüge), Sicherheitsfreigaben und die Abnahme der Bedienbarkeit bleiben Aufgabe von Menschen. Ein unabhängiger Penetrationstest vor dem Release Candidate ist vorgesehen (18.3).
- **Aufwandsorientierung:** Die Planung in 18.3 ergibt rund 44–59 Wochen, zuzüglich etwa 20 % Puffer. Es handelt sich um eine Annahme ohne Messgrundlage; sie wird nach Alpha 1 anhand der real gemessenen Geschwindigkeit überarbeitet. Größte Unsicherheiten: Umfang und Verfügbarkeit der ALVI-Fachdaten, Datenschutzfreigaben, Reaktionszeit bei Entscheidungen und Pilotbereitschaft.

### 22.10 Erste Schritte (entspricht Phase 0 in 18.3)

1. Klärung der offenen Entscheidungen 21.1, 21.4, 21.7 (Bizzify-Schnittstellenpunkte, Strato-Produkt und Datenschutz, Kosten der KI-Übersetzung).
2. Bestandsaufnahme der Bizzify-API (Kontakte, Seriennummern, Authentifizierung) und Festlegung der Schnittstellenpunkte für 1.0.
3. Technischer Spike (1–2 Wochen): Mandantenisolation mit Policy-Schicht, JSON-Feldmodell mit Filter auf 50.000 Testgeräten, PDF-Erzeugung, QR-Fluss.
4. Festlegung Qualitätsstandards: Code-Review, CI-Pipeline, Teststrategie, Definition of Done.
5. Aufsetzen von Repository, CI/CD, Staging-Umgebung, Backup- und Monitoring-Grundlage.
6. Start der ALVI-Datenerfassung (Modellliste, Unterlagen, Ansprechpartner für Vorlagenfreigabe).

### 22.11 Hauptrisiken und Gegenmaßnahmen

| Risiko | Gegenmaßnahme |
| --- | --- |
| Datenleck zwischen Mandanten | Zentrale Policy-Schicht, Isolationstestsuite in CI, Pentest, Code-Review-Pflicht |
| Zu großer Umfang für 1.0 | Strikte Abgrenzung (Kap. 20), Priorisierung nach Meilensteinen, Referenzpaket statt vieler Branchenpakete |
| ALVI-Daten/Freigaben kommen zu spät | Parallele Datenerfassung ab Alpha 2, benannter Fachverantwortlicher, Entwurfsstatus zulässig bis RC |
| Dynamisches Feldmodell zu langsam oder komplex | Hybridmodell, Prototyp in Alpha 2 mit Lasttest |
| Rechtliche Fehlannahmen in Vorlagen | Quellen- und Freigabepflicht, kein pauschaler Konformitätsanspruch, fachliche Validierung vor Echtbetrieb |
| Datenschutzverstöße durch Uploads | Hinweise, Meldefunktion, Löschkonzept, Auftragsverarbeitung |
| Akzeptanz bei Technikern ohne Offline | Lokaler Entwurfsspeicher in 1.0, Offline-Modus in 1.5, Pilot mit Technikern |
| Abhängigkeit von Bizzify | DeviceBook läuft ohne Bizzify; Anbindung entkoppelt über API/Ereignisse mit Wiederholung; Prüfung der Bizzify-API vor Alpha 2 |
| Qualität der Systemtexte (ru, tr) | Übersetzung durch die Entwicklungs-KI mit verbindlichem Fachglossar; automatische Prüfung auf fehlende Schlüssel und Platzhalter im Build; bewusst keine zusätzliche Prüfung durch Muttersprachler (Restrisiko akzeptiert, Korrektur über Fehlermeldungen im Betrieb) |
| Fehlübersetzung eingegebener Inhalte durch KI | Kennzeichnung „maschinell übersetzt“, Original bleibt maßgeblich, Dokumentation immer gegen das Original, keine Übernahme in PDF ohne ausdrückliche Wahl |
| Datenschutz/Kosten der KI-Anbindung | Opt-in je Mandant, nur angeforderter Text, Hinweis auf Personendaten, Quoten, Protokoll, austauschbarer Anbieter |

## 23. Zusammenfassung

Eastcon DeviceBook 1.0 ist ein eigenständiges, mandantenfähiges Gerätebuch mit dynamischem Gerätetyp-Designer, digitaler Geräteakte, QR-Gerätepass, Dokumentenverwaltung, Wartungs- und Prüfmanagement, Garantieverwaltung, Service Desk und Kundenportal. Die Serviceorganisation ist der Mandant; ihre Kunden sind darin als getrennte Organisationen geführt.

Eastcon Aesthetic Service ist der erste operative Anwender. ALVI Prague ist das erste Herstellerpaket. Der branchenneutrale Systemkern ermöglicht die spätere Ausweitung auf weitere Hersteller, Gerätearten und Branchen ohne grundlegende Änderung der Architektur.

Die Anwendung ist kein medizinisches Behandlungssystem und keine Steuerung von Geräten. Patienten- und Behandlungsdaten sind nicht Bestandteil von Version 1.0.
