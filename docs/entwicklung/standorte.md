# Standorte, Räume, Abteilungen und Eingabesprache (DB-033, DB-034, DB-045)

## Datenmodell
- `sites` (je Kundenorganisation): Name, Kürzel (je Kunde eindeutig), Anschrift, **Land** (Standard `DE`), **Zeitzone** (Standard `Europe/Berlin`), **Feiertagskalender** (z. B. `DE-BY`), Eingabesprache.
- `site_rooms` und `departments` hängen an einem Standort und erben Mandant und Kunde.
- `site_responsibles`: verantwortliche Personen. Zugewiesen werden können nur Benutzer des Mandanten, die auf den Kunden des Standorts zugreifen dürfen (alle Kunden oder diesem Kunden zugeordnet).
- Alle drei Modelle nutzen `BelongsToTenant` und `BelongsToOrganization`; Löschen ist weich. Löscht man einen Standort, gehen Räume und Abteilungen mit.
- Länder und Kalender sind in `config/tenant.php` hinterlegt (1.0: nur Deutschland; DACH folgt durch Ergänzen). Die Zeitzone wird gegen die PHP-Liste geprüft.

## Berechtigungen (Modul `sites`)
| Recht | Bedeutung |
| --- | --- |
| `sites.view` | Standorte ansehen |
| `sites.manage` | Standort ändern, Räume und Abteilungen pflegen |
| `sites.view_all` | alle Standorte der zugänglichen Kunden sehen; Voraussetzung für Anlegen, Löschen und Verantwortliche ändern |

Der **Standortleiter** hat `view` und `manage`, aber nicht `view_all`: Er sieht und ändert nur Standorte, für die er als verantwortlich eingetragen ist (Liste über `Site::visibleTo`, Objektprüfung in `SitePolicy`). Räume und Abteilungen folgen der Policy ihres Standorts.

## API
`/api/v1/sites` (Liste, Anlegen), `/sites/{site}` (Anzeigen, Ändern, Löschen), `PUT /sites/{site}/responsibles`, `/sites/{site}/rooms`, `/sites/{site}/departments`, `/rooms/{room}`, `/departments/{department}`. Der Kunde eines Standorts lässt sich nach dem Anlegen nicht ändern. Änderungen der Verantwortlichen erzeugen das Ereignis `site.responsibles_changed`; alle Änderungen an Standorten stehen im Protokoll.

## Eingabesprache (DB-045)
Trait `App\Concerns\HasContentLanguage`: Neue Datensätze erhalten `content_language` automatisch aus der aktuellen Sprache des Benutzers (Standard `de`), eine Angabe in der Anfrage überschreibt das. `contentLanguage()` liefert die Sprache. Sie ist die Grundlage der Übersetzung auf Anforderung; es wird nie automatisch übersetzt. Weitere übersetzbare Modelle (Gerätetypen, Kataloge …) binden den Trait ein.

## Oberfläche (`/standorte`)
Liste (nach Kundenumschalter gefiltert), Anlegen und Bearbeiten, Details mit Räumen, Abteilungen und Verantwortlichen, Löschen mit Bestätigung. Ohne `view_all` gibt es keine Schaltflächen zum Anlegen, Löschen und Zuweisen.
