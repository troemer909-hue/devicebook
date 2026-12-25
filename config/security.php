<?php

return [
    // Sperre nach Fehlversuchen bei der Anmeldung
    'lockout' => [
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'minutes' => (int) env('LOGIN_LOCKOUT_MINUTES', 15),
    ],
    // Passwortregeln (Konzept 17.1)
    'password' => [
        'min_length' => 12,
    ],
];
