<?php

/** Modulverwaltung (DB-022/023). */
return [
    'attribute' => 'Modul',
    'unknown' => 'Dieses Modul gibt es nicht.',
    'core' => 'Kernmodule sind immer aktiv und können nicht geändert werden.',
    'not_licensed' => 'Das Modul „:module“ ist durch Ihre Lizenz nicht abgedeckt oder die Lizenz ist abgelaufen.',
    'service_only' => 'Dieses Modul ist nur für Serviceorganisationen verfügbar, nicht im Eigenbetrieb.',
    'missing_dependencies' => 'Zuerst müssen diese Module aktiviert werden: :modules.',
    'has_dependents' => 'Das Modul wird noch gebraucht von: :modules. Bitte zuerst diese deaktivieren.',
    'names' => [
        'users' => 'Benutzer',
        'organizations' => 'Kunden',
        'roles' => 'Rollen',
        'audit' => 'Protokoll',
        'settings' => 'Einstellungen',
        'content' => 'Inhalte',
        'support' => 'Support-Zugriff',
        'platform' => 'Plattformverwaltung',
    ],
    'reasons' => [
        'not_licensed' => 'Nicht lizenziert',
        'service_only' => 'Nur für Serviceorganisationen',
        'missing_dependencies' => 'Abhängigkeiten fehlen',
    ],
];
