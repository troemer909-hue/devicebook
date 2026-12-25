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
    ],
];
