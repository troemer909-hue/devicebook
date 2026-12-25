<?php

return [
    // Sperre nach Fehlversuchen bei der Anmeldung
    'lockout' => [
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'minutes' => (int) env('LOGIN_LOCKOUT_MINUTES', 15),
    ],
    // Zweiter Faktor (Konzept 17.1): Standardrollen mit Pflicht; mandanteneigene Rollen setzen requires_mfa selbst.
    'mfa' => [
        'required_roles' => ['system_admin', 'tenant_admin', 'customer_admin', 'service_lead', 'technician', 'external_inspector'],
        'issuer' => env('MFA_ISSUER', 'DeviceBook'),
        'pending_minutes' => 10,   // so lange darf eine angefangene Anmeldung auf den Code warten
        'recovery_codes' => 10,
        'max_attempts' => 5,       // Fehlversuche je angefangener Anmeldung
    ],
    // Passwortregeln (Konzept 17.1)
    'password' => [
        'min_length' => 12,
    ],
];
