<?php

use App\Handover\Categories\Commercial;
use App\Handover\Categories\Components;
use App\Handover\Categories\CoreData;
use App\Handover\Categories\ManufacturerDocuments;
use App\Handover\Categories\Personal;
use App\Handover\Categories\ServiceDocuments;

/*
| Geräteübergabe (DB-061, Konzept 5.2). Die Kategorien stehen in der Reihenfolge ihrer Ausführung. Weitere Module (Garantien, Wartung,
| Serviceverlauf) tragen ihre Kategorie und ihre „offenen Vorgänge“ hier ein.
*/
return [
    'reasons' => ['sale', 'move', 'other'],

    'categories' => [
        CoreData::class,
        Components::class,
        ManufacturerDocuments::class,
        ServiceDocuments::class,
        Commercial::class,
        Personal::class,
    ],

    /* Klassen, die HandoverBlocker umsetzen (offene Serviceanfragen, geplante Wartungen und Prüfungen). Bis diese Module bestehen: leer. */
    'blockers' => [],

    /* Dokumenttypen je Kategorie; alle übrigen Typen zählen zum Service-/Prüfverlauf. */
    'document_types' => [
        'manufacturer_documents' => ['manual', 'certificate'],
        'commercial' => ['invoice', 'delivery_note'],
        'personal' => ['training_proof'],
    ],
];
