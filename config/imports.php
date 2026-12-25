<?php

/* CSV-Import von Geräten (DB-058). */
return [
    'max_size_kb' => (int) env('IMPORT_MAX_KB', 10240),
    'max_rows' => (int) env('IMPORT_MAX_ROWS', 20000),
];
