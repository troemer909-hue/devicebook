<?php

/** Support-Zugriff (DB-026). */
return [
    'read_only' => 'Im Support-Zugriff sind nur lesende Anfragen erlaubt.',
    'not_open' => 'Diese Anfrage ist nicht mehr offen.',
    'already_open' => 'Es gibt bereits eine offene Anfrage oder Freigabe von Ihnen für diesen Mandanten.',
    'duration_too_long' => 'Die Dauer darf höchstens :max Minuten betragen.',
    'not_available' => 'Diese Freigabe ist nicht verfügbar oder abgelaufen.',
    'tenant_inactive' => 'Für einen gesperrten Mandanten kann kein Support-Zugriff angefragt werden.',
    'mail' => [
        'subject' => 'Anfrage: Support-Zugriff auf Ihren Mandanten',
        'line' => 'Die Plattformverwaltung bittet um zeitlich begrenzten, lesenden Zugriff auf Ihren Mandanten.',
        'reason' => 'Grund: :reason',
        'ticket' => 'Ticket: :ticket',
        'duration' => 'Gewünschte Dauer: :minutes Minuten',
        'hint' => 'Es erfolgt nichts ohne Ihre Freigabe. Jeder Zugriff wird in Ihrem Protokoll vermerkt, und Sie können die Freigabe jederzeit widerrufen.',
        'action' => 'Anfrage prüfen',
    ],
];
