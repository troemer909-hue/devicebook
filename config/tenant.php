<?php

/*
| Standardeinstellungen, die beim Anlegen eines Mandanten übernommen werden (DB-024).
| Der Mandantenadministrator kann sie später ändern. Fachliche Werte (z. B. Fristen) sind Platzhalter,
| bis die Fachmodule und Konzept-Kapitel 21 sie festlegen.
*/
return [
    'defaults' => [
        'ui.theme' => 'system',            // system | light | dark
        'deadlines.due_soon_days' => 30,   // „bald fällig“ (Konzept 7.4); Platzhalter bis zur fachlichen Festlegung
        'support.max_duration_minutes' => 480,
        'service.four_eyes' => true,       // Abschlussprüfung: abschließen darf nicht, wer sie angestoßen hat (Konzept 12.2)
    ],

    // Länder, in denen Standorte angelegt werden können (1.0: nur Deutschland; DACH folgt durch Ergänzen, Konzept 2)
    'countries' => ['DE'],

    // Feiertagskalender (Länderkürzel, Bundesländer nach ISO 3166-2)
    'holiday_calendars' => ['DE', 'DE-BW', 'DE-BY', 'DE-BE', 'DE-BB', 'DE-HB', 'DE-HH', 'DE-HE', 'DE-MV', 'DE-NI', 'DE-NW', 'DE-RP', 'DE-SL', 'DE-SN', 'DE-ST', 'DE-SH', 'DE-TH'],
];
