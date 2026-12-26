# ADR 0004: Statusautomat des Service Desk

**Status:** vorgeschlagen (DB-080) · **Konzept:** 12.2

## Entscheidung
- Der Statusautomat ist eine reine Tabelle (`App\Service\ServiceWorkflow`) mit drei Akteursklassen: Kunde (ohne interne Sicht), Techniker (`service.work`), Serviceleitung (`service.manage`). Die Policy prüft nur das Recht an der Aktion, die Tabelle entscheidet über den Übergang.
- Wo das Konzept offen lässt, gilt die engere Auslegung: Kunden stornieren nur aus „neu“ und „Rückfrage“ und antworten nur auf eine Rückfrage; die Abschlussprüfung führt allein die Serviceleitung weiter.
- Vier-Augen-Prinzip als Mandanteneinstellung `service.four_eyes` (Standard an): der Anstoßende schließt nicht selbst ab.
- Wiedereröffnung ist immer ein neuer Vorgang mit Verweis; abgeschlossene Vorgänge werden nie verändert (Regel 8 sinngemäß).
- Laufende Nummer je Mandant aus einem eigenen Zähler, nicht aus `max(number)`, weil die Abfrage sonst auf den Kundenbereich des Benutzers beschränkt wäre.

## Folgen
- Die Geräteübergabe (ADR 0003) muss offene Serviceanfragen als `HandoverBlocker` melden; das ist noch nicht verdrahtet.
- Zusätzliche Übergänge oder Akteure sind eine Änderung an einer Tabelle plus Testmatrix (`ServiceWorkflowTest`).
