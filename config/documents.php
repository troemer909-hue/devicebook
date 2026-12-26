<?php

/*
| Dokumentenzentrum (DB-055/056). Dateien liegen auf dem privaten Datenträger „local“ (außerhalb des Webverzeichnisses) unter
| zufälligen Namen. Neue Dateien liegen zuerst in der Quarantäne und werden erst nach sauberem Scan ausgeliefert.
*/
return [
    'max_size_kb' => (int) env('DOCUMENTS_MAX_KB', 25600),

    /* Erlaubte Inhalte: per Inhaltserkennung festgestellter Typ => zulässige Dateiendungen. Die Endung allein genügt nie. */
    'allowed' => [
        'application/pdf' => ['pdf'],
        'image/png' => ['png'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/webp' => ['webp'],
        'text/plain' => ['txt', 'csv'],
        'text/csv' => ['csv'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/zip' => ['docx', 'xlsx'], // je nach Erkennung werden Office-Dateien als ZIP gemeldet
    ],

    /* Nur diese Typen dürfen im Browser angezeigt werden (Vorschau); alles andere wird als Download ausgeliefert. */
    'previewable' => ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'],

    'types' => ['manual', 'certificate', 'report', 'invoice', 'delivery_note', 'photo', 'installation_proof', 'training_proof', 'other'],

    /* Virenscanner: 'signature' (nur EICAR-Testsignatur, für Entwicklung/Tests), 'clamav' (Betrieb). Fehler beim Scan sperren die Datei. */
    'scanner' => env('DOCUMENTS_SCANNER', 'signature'),
    'clamav' => [
        'host' => env('CLAMAV_HOST', '127.0.0.1'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'socket' => env('CLAMAV_SOCKET'),
        'timeout' => 30,
    ],
];
