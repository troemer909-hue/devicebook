<?php

/*
| KI-Übersetzung (DB-095). Standardmäßig AUS. Die Funktion ist erst nutzbar, wenn alle Bedingungen gelten:
| 1. global freigegeben (AI_TRANSLATION_ENABLED) und datenschutzrechtlich freigegeben (AI_TRANSLATION_PRIVACY_APPROVED, Konzept 21.11),
| 2. der Mandant hat die Funktion lizenziert (Lizenzmerkmal „ai_translation“),
| 3. der Mandantenadministrator hat ausdrücklich zugestimmt (Einstellung).
| Zugangsdaten nur aus der Umgebung, nie im Repository.
*/
return [
    'translation' => [
        'enabled' => (bool) env('AI_TRANSLATION_ENABLED', false),
        'privacy_approved' => (bool) env('AI_TRANSLATION_PRIVACY_APPROVED', false),
        'provider' => env('AI_TRANSLATION_PROVIDER', 'anthropic'),
        'feature' => 'ai_translation',
        'consent_notice_version' => '1',
        'max_chars' => 8000,                                   // je Anforderung
        'monthly_quota_chars' => (int) env('AI_TRANSLATION_QUOTA_CHARS', 200000),
        'languages' => ['de', 'en', 'ru', 'tr'],
    ],
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com/v1/messages'),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 20),
        'version' => '2023-06-01',
    ],
];
