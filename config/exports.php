<?php

/* CSV-Exporte (DB-060). */
return [
    'max_rows' => (int) env('EXPORT_MAX_ROWS', 50000),
    'retention_hours' => (int) env('EXPORT_RETENTION_HOURS', 24),
];
