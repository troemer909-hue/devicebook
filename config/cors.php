<?php

/*
| Die SPA wird vom selben Server ausgeliefert (gleicher Ursprung); fremde Ursprünge sind nicht erlaubt,
| solange CORS_ALLOWED_ORIGINS leer ist. Cookies (Sitzung) nur für ausdrücklich genannte Ursprünge.
*/
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => config('security.cors_origins', []) ?: [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'Accept', 'Accept-Language', 'X-Requested-With', 'X-XSRF-TOKEN'],
    'exposed_headers' => ['Retry-After'],
    'max_age' => 600,
    'supports_credentials' => true,
];
