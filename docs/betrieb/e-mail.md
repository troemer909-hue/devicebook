# E-Mail-Versand (DB-032)

## Prinzip
- Versand **immer über die Queue** (`TemplatedMail` implementiert `ShouldQueue`); ein hängender Mailserver blockiert keine Anfrage. Ein laufender Worker ist Voraussetzung (`docs/entwicklung/jobs.md`).
- Sprache: die des **Empfängers** (`->locale($user->locale->value)`), nicht die des Auslösers.
- Vorlagen: Markdown-Layout in `resources/views/vendor/mail` (Kopf mit App-Name, Fußzeile mit Hinweis „automatisch versendet“), Texte in `lang/<Sprache>/mail.php` (Layout) und je Funktion (z. B. `auth.mail.*`).
- Neue Vorlage = Klasse von `App\Notifications\TemplatedMail` mit `sample()`. `MailTemplatesTest` findet sie selbst und prüft sie in allen vier Sprachen.
- **Versandprotokoll** (`mail_logs`): Vorlage, Benutzer-ID, Sprache, Ergebnis (`sent`/`failed`), gekürzter Fehler ohne Adressen. Keine Adressen, keine Inhalte, keine Token. Anzeige: `php artisan mail:log [--failed]`. Fehlgeschlagene Mails stehen zusätzlich in `failed_jobs` (`php artisan jobs:failed`, `queue:retry`).

## SMTP konfigurieren (nur Umgebung, nie im Repository)
```
MAIL_MAILER=smtp
MAIL_HOST=<SMTP-Server des Anbieters>
MAIL_PORT=465            # 465 = TLS von Beginn an (MAIL_SCHEME=smtps), 587 = STARTTLS
MAIL_SCHEME=smtps
MAIL_USERNAME=<Postfach>
MAIL_PASSWORD=<Kennwort>
MAIL_FROM_ADDRESS=noreply@<eigene-domain>
MAIL_FROM_NAME="DeviceBook"
```
Strato bietet SMTP für Postfächer der eigenen Domain; Servername und Ports stehen in der Strato-Kundenverwaltung (vor Inbetriebnahme dort prüfen). Der Absender muss eine Adresse der **eigenen Domain** sein, damit die Prüfungen unten greifen. Für Produktion `MAIL_MAILER` nicht auf `log` lassen.

## SPF, DKIM, DMARC (DNS der Absender-Domain)
Ohne diese Einträge landen Einladungen und Passwort-Mails häufig im Spam. Werte vom Mailanbieter verwenden, hier nur die Form:

| Eintrag | Ort | Inhalt (Beispiel) |
| --- | --- | --- |
| SPF | TXT auf `<domain>` | `v=spf1 include:<spf-domain-des-anbieters> -all` – genau **ein** SPF-Eintrag je Domain |
| DKIM | TXT auf `<selector>._domainkey.<domain>` | öffentlicher Schlüssel; Selector und Schlüssel liefert der Anbieter, Signatur im Postfach-Dienst aktivieren |
| DMARC | TXT auf `_dmarc.<domain>` | Start: `v=DMARC1; p=none; rua=mailto:dmarc@<domain>`; nach einigen Wochen ohne Beanstandung auf `p=quarantine`, später `p=reject` |

Prüfung: Testmail an ein externes Postfach, Kopfzeilen auf `spf=pass`, `dkim=pass`, `dmarc=pass` ansehen.

## Checkliste vor Produktivbetrieb
1. Worker und Scheduler laufen (`jobs:health` meldet 0).
2. Testeinladung an ein externes Postfach in jeder Sprache; Link führt auf die Produktions-URL (`APP_URL`).
3. SPF/DKIM/DMARC bestehen.
4. Rückläufer (Bounces) gehen an ein beobachtetes Postfach; `mail:log --failed` regelmäßig ansehen.
