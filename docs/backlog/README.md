# Backlog

Alle Aufgaben als GitHub-Issues (`DB-nnn`, Nummer = Issue-Nummer). Reihenfolge ist abhängigkeitsgerecht.


## Phase 0 – Vorbereitung

Server, Pipeline, Spikes und Design-System-Grundlage. Ergebnis: lauffähige leere Anwendung auf Staging.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #1 | Strato-Server bereitstellen und absichern | ops | M |
| #2 | Deployment-Pipeline für Staging | ops | M |
| #3 | Backup und Restore umsetzen | ops | M |
| #4 | CI gegen MariaDB testen | ops | S |
| #5 | Spike: Feldmodell für dynamische Gerätefelder | backend | M |
| #6 | Spike: Mandanten- und Organisationsfilter | backend | M |
| #7 | Spike: PDF-Erzeugung mit vier Sprachen | backend | S |
| #8 | Bizzify-API analysieren und Schnittstellenpunkte festlegen | docs | M |
| #9 | Design-System: Komponentenbibliothek | frontend | L |
| #10 | Datenschutzdokumente vorbereiten | docs | S |

## Alpha 1 – Systemkern

Mandanten, Kundenorganisationen, Benutzer, Rollen, Sicherheit, Audit, Jobs, Modulverwaltung.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #11 | Datenmodell Mandanten und Kundenorganisationen | backend | M |
| #12 | Basisschicht für Mandanten- und Organisationsfilter | backend | L |
| #13 | Benutzer, Anmeldung und Sitzungen (Sanctum) | backend | L |
| #14 | Zwei-Faktor-Authentifizierung (TOTP) | backend | M |
| #15 | Rollen und Berechtigungen (Datenmodell und Standardrollen) | backend | L |
| #16 | Zentrale Policy-Schicht | backend | L |
| #17 | Isolationstestsuite | qa | M |
| #18 | Audit-Log (Backend) | backend | M |
| #19 | Frontend: Anmeldung und App-Shell mit rollenbasierter Navigation | frontend | L |
| #20 | Audit-Log-Ansicht | frontend | M |
| #21 | Job-Queue und Worker-Betrieb | backend | M |
| #22 | Modulverwaltung (Manifest, Aktivierung, Abhängigkeiten) | backend | M |
| #23 | Lizenz- und Funktionsfreischaltung | backend | M |
| #24 | Mandantenverwaltung durch die Plattformadministration | backend | M |
| #25 | Kundenorganisationen und Zuständigkeiten (Backend) | backend | M |
| #26 | Support-Zugriff der Plattformadministration | backend | M |
| #27 | Benutzerprofil (Sprache, Darstellung, MFA) | frontend | S |
| #28 | Benutzerverwaltung (Oberfläche) | frontend | M |
| #29 | Kundenverwaltung (Oberfläche) | frontend | M |
| #30 | Backend-Mehrsprachigkeit (Laravel lang, Locale je Benutzer) | backend | S |
| #31 | Sicherheits-Grundkonfiguration | security | M |
| #32 | E-Mail-Versand und Mailvorlagen-Grundlage | backend | M |

## Alpha 2 – Kataloge und Designer

Standorte, Gerätekatalog, Gerätetyp-Designer, Fristenregeln.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #33 | Standorte, Räume, Abteilungen (Backend) | backend | M |
| #34 | Standorte (Oberfläche) | frontend | M |
| #35 | Hersteller, Marken und Kategorien | backend | M |
| #36 | Gerätetypen mit Typversionen | backend | L |
| #37 | Felddefinitionen und Validierung | backend | L |
| #38 | Gerätetyp-Designer (Oberfläche) | frontend | L |
| #39 | Dynamisches Gerätefeld-Formular und Anzeige (Frontend-Baustein) | frontend | M |
| #40 | Modelle, Varianten, Revisionen und Herstellerdokumente | backend | L |
| #41 | Gerätekatalog (Oberfläche) | frontend | M |
| #42 | Fristenregel-Modell | backend | M |
| #43 | Fristberechnung (reiner Dienst) | backend | L |
| #44 | Migration von Geräten auf neue Typversion | backend | M |
| #45 | Eingabesprache je Textinhalt | backend | S |
| #46 | ALVI-Herstellerpaket: Importformat und Entwurfsdaten | data | M |

## Alpha 3 – Geräteakte

Geräte, Komponenten, QR, Dokumente, CSV-Import, Übergabe.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #47 | Geräte: Datenmodell und API | backend | L |
| #48 | Geräteliste (Oberfläche) | frontend | M |
| #49 | Geräteakte: Rahmen und Register Übersicht, Stammdaten, Technische Daten | frontend | L |
| #50 | Komponenten und Zubehör | backend | M |
| #51 | Betriebsstatus und Gerätesperre | backend | M |
| #52 | QR-Token-Modell und Auflösung | backend | M |
| #53 | QR-Etiketten als PDF | backend | M |
| #54 | QR-Scan in der Web-App | frontend | M |
| #55 | Document Center (Backend) | backend | L |
| #56 | Virenscan und Quarantäne | backend | M |
| #57 | Dokumente in der Geräteakte (Oberfläche) | frontend | M |
| #58 | CSV-Import von Gerätebeständen | backend | L |
| #59 | CSV-Import (Oberfläche) | frontend | M |
| #60 | CSV-Export und Gerätelisten-Berichte | backend | S |
| #61 | Übergabe-Assistent (Backend) | backend | L |
| #62 | Übergabe-Assistent (Oberfläche) | frontend | M |
| #63 | Installation und Einweisung | backend | S |

## Beta 1 – Wartung und Prüfung

Checklisten, Wartung, Prüfung, Messmittel, Fristen, PDF-Protokolle, Dashboard.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #64 | Checklisten-Modell mit Versionen | backend | L |
| #65 | Checklisten-Editor | frontend | M |
| #66 | Zählerstände (Betriebsstunden) | backend | S |
| #67 | Wartungsplan und Wartungsaufgaben | backend | L |
| #68 | Messmittel und Kalibrierung | backend | M |
| #69 | Prüfarten und Prüfaufgaben | backend | L |
| #70 | Sperrung und Freigabe nach Prüfung | backend | M |
| #71 | Wartung und Prüfung durchführen (Oberfläche) | frontend | L |
| #72 | Täglicher Fristen- und Statusjob | backend | M |
| #73 | PDF-Protokoll-Engine | backend | L |
| #74 | Wartungsprotokoll (PDF) | backend | M |
| #75 | Prüfprotokoll (PDF) | backend | M |
| #76 | Wartungs- und Prüfkalender (Oberfläche) | frontend | M |
| #77 | Dashboard-Kennzahlen (Backend) | backend | M |
| #78 | Dashboard (Oberfläche) | frontend | M |
| #79 | ALVI-Wartungs- und Prüfvorlagen (Entwurf) erfassen | data | L |

## Beta 2 – Service und Portal

Service Desk, Garantie, Benachrichtigungen, Kundenportal, PWA, KI-Übersetzung, Bizzify.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #80 | Service Desk: Datenmodell und Statusautomat | backend | L |
| #81 | Nachrichten und Anhänge im Vorgang | backend | M |
| #82 | Serviceanfrage erfassen (Kundenportal und QR) | frontend | L |
| #83 | Service Desk (Oberfläche für Service) | frontend | L |
| #84 | Termine und Kalender im Service | backend | M |
| #85 | Abschlussbericht Service (PDF) | backend | M |
| #86 | Garantieverwaltung | backend | L |
| #87 | Garantie (Oberfläche) | frontend | M |
| #88 | Notification Center (Backend) | backend | L |
| #89 | E-Mail-Vorlagen für Benachrichtigungen (vier Sprachen) | backend | M |
| #90 | In-App-Benachrichtigungen und Einstellungen | frontend | M |
| #91 | Kundenportal (Oberfläche) | frontend | L |
| #92 | PWA: Installierbarkeit, Service Worker, Entwurfsspeicher | frontend | M |
| #93 | Report Center und Geräteakte-Export | backend | L |
| #94 | Report Center (Oberfläche) | frontend | M |
| #95 | KI-Übersetzung: Backend (Claude) | backend | L |
| #96 | KI-Übersetzung: Oberfläche | frontend | M |
| #97 | Bizzify-Anbindung: Konfiguration und Kontaktabgleich | backend | M |
| #98 | Bizzify-Anbindung: Seriennummernimport und Rückmeldung Service | backend | M |
| #99 | Externe Prüfer mit befristetem Zugang | backend | M |
| #100 | Mandanteneinstellungen | frontend | M |

## Release Candidate

Fachfreigabe, Pilot, Sicherheits-, Performance- und Restore-Tests.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #101 | Aufbewahrungs- und Löschkonzept umsetzen | backend | L |
| #102 | Ende-zu-Ende-Tests der Kernabläufe | qa | L |
| #103 | Performance- und Lasttest | qa | M |
| #104 | Barrierefreiheitsprüfung (WCAG 2.1 AA) | qa | M |
| #105 | Monitoring und Alarmierung | ops | M |
| #106 | Restore-Test mit Produktionsdaten-Nachbildung | ops | S |
| #107 | Penetrationstest vorbereiten und Befunde beheben | security | L |
| #108 | ALVI-Katalog: Fachfreigabe und finaler Import | data | L |
| #109 | Pilotbetrieb planen, begleiten und auswerten | docs | M |
| #110 | Datenschutzdokumente finalisieren | docs | M |

## Release 1.0

Abnahme und Produktivsetzung.

| Issue | Titel | Bereich | Aufwand |
| --- | --- | --- | --- |
| #111 | Benutzer- und Betriebsdokumentation | docs | M |
| #112 | Produktivsetzung | ops | M |
| #113 | Abnahme nach Kapitel 19 | qa | S |
