# Aufbewahrung und Löschung (DB-101, Konzept 17.5)

**Wichtig:** Alle Fristen sind konfigurierbare Voreinstellungen (`config/retention.php`), keine rechtliche Festlegung. Fristen für Fachunterlagen (Berichte, Nachweise, Dokumente, Wartungs- und Prüfhistorie) legt der Betreiber gemeinsam mit dem Datenschutzbeauftragten fest (DB-110); bis dahin werden sie nicht automatisch gelöscht.

## 1. Betriebsdaten (automatisch)
`php artisan retention:run` (täglich 03:30) löscht je Mandant mit dessen Fristen und protokolliert jeden Lauf mit Zählern in `retention_log`:

| Art | Voreinstellung | Grenzen (Tage) |
| --- | --- | --- |
| Benachrichtigungen (Glocke) | 90 | 30–730 |
| Versandprotokoll Benachrichtigungen | 180 | 30–730 |
| Integrationsprotokoll | 180 | 30–730 |
| Übersetzungs-Zwischenspeicher | 365 | 30–1825 |
| Beendete Zeitzugänge externer Prüfer | 365 | 30–1825 |
| Abgeschlossene Serviceanfragen (mit Nachrichten und Anhängen) | **aus** | 365–7300 |

Mandanten ändern die Fristen unter `GET|PUT /api/v1/settings/retention` (`settings.view|manage`, Änderungen im Änderungsprotokoll). Sperrvermerk: Eine Serviceanfrage mit offenem Garantiefall wird nicht gelöscht (sie wird als „gesperrt“ gezählt).

## 2. Kunde: Vertragsende, Auslaufphase, Löschung
1. `POST /organizations/{id}/end-contract {grace_days}` (Recht `organizations.end`, nur Mandantenadministrator): Auslaufphase 30–365 Tage (Standard 90). Ab jetzt ist der Kunde **schreibgeschützt** (Policy-Sperre für Ändern/Löschen, Modellsperre für Neuanlage); Lesen und Export (Berichtscenter) bleiben. `POST …/cancel-end` nimmt das Vertragsende zurück.
2. `GET …/erasure-check` zeigt die **Sperrvermerke**: offene Serviceanfragen, offene Garantiefälle, laufende Garantien, aktive Geräte (zuvor übergeben oder außer Betrieb nehmen).
3. `POST /organizations/{id}/erase {confirm_name}`: nur nach Ablauf der Auslaufphase, ohne Sperrvermerk, mit dem eingegebenen Kundennamen und mit Zugriff auf alle Kunden. Gelöscht wird nie automatisch.

Die Löschung (`App\Tenancy\RowEraser`) folgt den Fremdschlüsseln, löscht abhängige Zeilen zuerst, entfernt abgelegte Dateien nach erfolgreicher Transaktion und macht Benutzer, die nur diesem Kunden zugeordnet waren, unkenntlich (gesperrt, Name und E-Mail ersetzt, Rollen, Sitzungen, zweiter Faktor entfernt). Das Änderungsprotokoll (nur anfügbar) bleibt unberührt; `erasure_log` hält einen Nachweis mit Zählern (Kundenname, Zeitpunkt, ausführende Person, Zeilen je Tabelle) ohne Fachinhalte.

Die bisherige Kundenlöschung (`DELETE /organizations/{id}`, ausblenden) beachtet dieselben Sperrvermerke.

## Grenzen
- **Löschung eines ganzen Mandanten** ist nicht als Endpunkt umgesetzt (organisatorischer Vorgang des Betreibers; `RowEraser` kann es technisch, `tenants` als Wurzel).
- Übergabedatensätze anderer Kunden, die auf den gelöschten Kunden zeigen, werden mitgelöscht (der Verlauf beim Empfänger verliert diesen Eintrag).
- **Backups** enthalten gelöschte Daten bis zum Ablauf ihrer Aufbewahrung (DB-003/DB-106); das ist im Löschkonzept (DB-110) auszuweisen.
- Fristenbestimmung für Fachunterlagen und Oberfläche für Fristen/Vertragsende fehlen noch.
- Sperre bei Neuanlage greift über das Modell; Aufträge im Systemkontext (z. B. Fristenberechnung) bleiben bewusst unberührt.
