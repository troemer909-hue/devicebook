<?php

/* Hintergrundjobs (Konzept 22.6): Wiederholung und Überwachung. */
return [
    'tries' => (int) env('JOBS_TRIES', 4),
    // Wartezeit in Sekunden vor dem 2., 3., ... Versuch
    'backoff' => [30, 120, 600],
    // Grenzwerte für jobs:health (Rückstau und Fehler)
    'health' => [
        'max_pending' => (int) env('JOBS_HEALTH_MAX_PENDING', 200),
        'max_age_minutes' => (int) env('JOBS_HEALTH_MAX_AGE_MINUTES', 15),   // ältester wartender Job
        'max_failed' => (int) env('JOBS_HEALTH_MAX_FAILED', 0),
    ],
    // Fehlgeschlagene Jobs werden nach dieser Zeit endgültig entfernt
    'prune_failed_hours' => (int) env('JOBS_PRUNE_FAILED_HOURS', 24 * 30),
];
