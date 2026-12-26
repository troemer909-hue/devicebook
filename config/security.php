<?php

return [
    // Sperre nach Fehlversuchen bei der Anmeldung
    'lockout' => [
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'minutes' => (int) env('LOGIN_LOCKOUT_MINUTES', 15),
    ],
    // Zweiter Faktor (Konzept 17.1): Standardrollen mit Pflicht; mandanteneigene Rollen setzen requires_mfa selbst.
    'mfa' => [
        // Externe Prüfer (DB-099): längste erlaubte Laufzeit eines zeitlich begrenzten Zugangs in Tagen
        'temporary_access_max_days' => 90,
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
    // Ratenbegrenzung je Minute (Konzept 17.1). Treffer liefern HTTP 429 mit Retry-After.
    'rate_limits' => [
        'login' => (int) env('RATE_LIMIT_LOGIN', 10),               // je E-Mail-Adresse und IP
        'password_reset' => (int) env('RATE_LIMIT_PASSWORD_RESET', 5), // je IP
        'mfa' => (int) env('RATE_LIMIT_MFA', 10),                   // je Sitzung und IP
        'api' => (int) env('RATE_LIMIT_API', 120),                  // je Benutzer (sonst IP), alle /api/v1-Routen
        'qr' => (int) env('RATE_LIMIT_QR', 30),                     // QR-Auflösung je IP (Route folgt mit dem Gerätemodul)
    ],
    // HTTP-Sicherheitsheader (nur HSTS ist umgebungsabhängig)
    'headers' => [
        'hsts' => (bool) env('SECURITY_HSTS', env('APP_ENV') === 'production'),
        'hsts_max_age' => 31536000,
    ],
    // Erlaubte fremde Ursprünge für API-Aufrufe (leer = nur gleicher Ursprung, die SPA wird vom selben Server ausgeliefert)
    'cors_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    // Unbeantwortete Support-Anfragen verfallen nach dieser Zeit (Tage)
    'support_request_ttl_days' => (int) env('SUPPORT_REQUEST_TTL_DAYS', 7),
];
