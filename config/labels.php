<?php

/*
| QR-Etiketten (DB-053). Maße in Millimetern. 'per_page' > 1: Bogen mit Raster (Seite A4), sonst ein Etikett je Seite.
| Mandanten wählen Layout und Inhalte in den Einstellungen (Schlüssel „labels“).
*/
return [
    'layouts' => [
        'small' => ['width' => 50, 'height' => 25, 'qr' => 20, 'font' => 6],
        'standard' => ['width' => 70, 'height' => 40, 'qr' => 30, 'font' => 8],
        'sheet' => ['page' => 'a4', 'cols' => 3, 'rows' => 8, 'width' => 70, 'height' => 35, 'qr' => 26, 'font' => 8],
    ],
    'defaults' => ['layout' => 'standard', 'show_name' => true, 'show_serial' => true, 'show_site' => false, 'footer' => null],
    'max_batch' => (int) env('LABELS_MAX_BATCH', 500),
    'retention_hours' => (int) env('LABELS_RETENTION_HOURS', 24),
];
