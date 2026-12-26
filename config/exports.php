<?php

/* CSV-Exporte (DB-060). */
return [
    'max_rows' => (int) env('EXPORT_MAX_ROWS', 50000),
    'max_devices' => (int) env('EXPORT_MAX_DEVICES', 200), // Geräteakte als ZIP: Geräte je Auftrag
    'retention_hours' => (int) env('EXPORT_RETENTION_HOURS', 24),
];
