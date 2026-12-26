<?php

/*
| Anbindungen an Fremdsysteme (DB-097/098). Bizzify gibt es in 1.0 nur für den Eastcon-Mandanten (Konzept 17.3): `tenant_id` nennt ihn
| (Umgebung); für jeden anderen Mandanten ist die Anbindung nicht verfügbar. Zugangsdaten nur aus der Umgebung, nie im Repository.
|
| Die Pfade und Felder entsprechen dem in docs/entwicklung/bizzify.md festgehaltenen, noch mit der Bizzify-API abzugleichenden Vertrag
| und sind deshalb konfigurierbar.
*/
return [
    'bizzify' => [
        'tenant_id' => env('BIZZIFY_TENANT_ID'),
        'base_url' => env('BIZZIFY_BASE_URL'),
        'token' => env('BIZZIFY_TOKEN'),
        'timeout' => (int) env('BIZZIFY_TIMEOUT', 10),
        'attempts' => 3,
        'backoff_ms' => [200, 1000],
        'outbox_backoff_minutes' => [5, 30, 180, 720],
        'outbox_max_attempts' => 5,
        'paths' => [
            'contacts' => env('BIZZIFY_PATH_CONTACTS', '/contacts'),
            'serial_numbers' => env('BIZZIFY_PATH_SERIALS', '/serial-numbers'),
            'service_feedback' => env('BIZZIFY_PATH_FEEDBACK', '/service-feedback'),
        ],
    ],
];
