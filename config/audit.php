<?php

return [
    // Aufbewahrungsfrist in Tagen; ältere Einträge löscht ausschließlich `php artisan audit:purge`.
    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 3650),
    // Feldnamen (Teilstrings), deren Werte nie protokolliert werden.
    'redact' => ['password', 'token', 'secret', 'remember', 'authorization'],
];
