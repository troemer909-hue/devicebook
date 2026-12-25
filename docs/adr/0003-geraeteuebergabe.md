# ADR 0003: Geräteübergabe und Archivkopie

**Status:** vorgeschlagen (DB-061) · **Konzept:** 5.2

## Entscheidung
- Die Übergabe ändert `organization_id` am Gerät und an den übernommenen Datensätzen (Statusverlauf, Dokumente, Komponentenverknüpfungen). Die Geräte-ID bleibt.
- Was **nicht** übernommen wird, bleibt beim Vorbesitzer: Datensätze behalten dessen `organization_id`, Dokumente werden vom Gerät gelöst und an die **Archivkopie** (`device_handovers`, Verknüpfungsart `handover`) gehängt. Der Datensatz enthält einen unveränderlichen JSON-Schnappschuss (Stammdaten, Werte, Zuordnungs- und Statushistorie, zurückbehaltene Dokumente); er wird nie geändert oder gelöscht.
- Datenkategorien sind Klassen (`App\Handover\Categories`, Interface `HandoverCategory`), eingetragen in `config/handover.php`; Module für Garantien, Wartung und Service registrieren dort ihre Kategorie und ihre `HandoverBlocker` (offene Vorgänge). Pflichtkategorie ist nur `core`.
- Der Vorbesitzer erfährt nicht, wer das Gerät übernommen hat; der Übernehmer sieht die Archivkopie nicht. Die Serviceorganisation (Recht `devices.handover`) sieht beides.
- Eine Übergabe ist nicht rückgängig zu machen; die Korrektur ist eine neue Übergabe (eigene Archivkopie für den jeweiligen Vorbesitzer).

## Folgen
- Garantien, Wartungen und Serviceanfragen (DB-0xx) müssen eine Kategorie und einen Blocker nachrüsten; bis dahin ist `blockers` leer.
- Die Kategorie „personenbezogen“ ist wählbar, hat aber noch keine Daten.
