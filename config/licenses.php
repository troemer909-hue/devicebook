<?php

/*
| Lizenzpakete (Konzept 17.1, 21.5). Ein Paket nennt die optionalen Module, die es freischaltet; '*' = alle.
| Kernmodule (Benutzer, Rollen, Protokoll, Einstellungen, ...) sind immer enthalten.
| Preise und Paketzuschnitt sind eine offene Entscheidung (Konzept 21.5); hier nur die technische Zuordnung.
*/
return [
    'plans' => [
        'basis' => ['modules' => []],
        'voll' => ['modules' => ['*']],
    ],
];
