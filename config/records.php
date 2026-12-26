<?php

/*
| Nachweise am Gerät (DB-063). Löschkonzept für Personenbezogenes in Einweisungen: Teilnehmer- und Einweisername werden nach Ablauf der Frist
| automatisch anonymisiert (Befehl trainings:anonymize) oder auf Anforderung sofort. Datum, Thema und Nachweisdokumente bleiben erhalten.
| Der Standardwert ist ein Platzhalter; die Frist legt der Betreiber fachlich fest.
*/
return [
    'training_retention_years' => (int) env('TRAINING_RETENTION_YEARS', 5),
    'anonymized_label' => '[anonymisiert]',
];
