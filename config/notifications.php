<?php

/*
| Benachrichtigungen (DB-088)
| - categories: Gruppen, für die Benutzer Kanäle einstellen können (Name = Schlüssel in lang/<sprache>/notifications.php).
| - channels: in_app (Glocke) und email (Vorlagen, DB-089).
| - deadline_thresholds: Tage vor Fälligkeit, ab denen erinnert wird; „überfällig“ kommt immer dazu.
*/
return [
    'categories' => ['deadline', 'service', 'appointment'],
    'channels' => ['in_app', 'email'],
    'defaults' => ['in_app' => true, 'email' => true],
    'deadline_thresholds' => [90, 30, 7],
    'list_limit' => 100,
];
