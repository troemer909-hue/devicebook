<?php

return [
    'categories' => [
        'deadline' => 'Fristen',
        'service' => 'Service',
        'appointment' => 'Termine',
    ],
    'channels' => [
        'in_app' => 'In der App',
        'email' => 'E-Mail',
    ],
    'events' => [
        'deadline_soon' => 'Frist bald fällig: :device (:kind) am :due_on, noch :days Tage.',
        'deadline_overdue' => 'Frist überfällig: :device (:kind) seit :due_on.',
        'service_created' => 'Neue Serviceanfrage :reference.',
        'service_status' => 'Serviceanfrage :reference hat jetzt den Status „:status“.',
        'service_assigned' => 'Serviceanfrage :reference wurde Ihnen zugewiesen.',
        'service_reply' => 'Neue Nachricht zur Serviceanfrage :reference.',
        'appointment_proposed' => 'Terminvorschlag zu :reference am :starts_at.',
        'appointment_rescheduled' => 'Termin zu :reference verschoben auf :starts_at.',
        'appointment_confirmed' => 'Termin zu :reference am :starts_at bestätigt.',
        'appointment_cancelled' => 'Termin zu :reference abgesagt.',
    ],
    'read_all_done' => 'Alle als gelesen markiert.',
    'kinds' => [
        'maintenance' => 'Wartung',
        'inspection' => 'Prüfung',
        'calibration' => 'Kalibrierung',
        'warranty' => 'Garantie',
    ],
    'statuses' => [
        'new' => 'Neu',
        'in_progress' => 'In Bearbeitung',
        'query' => 'Rückfrage',
        'scheduled' => 'Termin geplant',
        'awaiting_parts' => 'Warten auf Teile',
        'in_work' => 'In Arbeit',
        'review' => 'In Prüfung',
        'completed' => 'Abgeschlossen',
        'cancelled' => 'Storniert',
    ],
];
