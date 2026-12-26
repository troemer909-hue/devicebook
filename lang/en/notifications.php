<?php

return [
    'categories' => [
        'deadline' => 'Deadlines',
        'service' => 'Service',
        'appointment' => 'Appointments',
    ],
    'channels' => [
        'in_app' => 'In the app',
        'email' => 'Email',
    ],
    'events' => [
        'deadline_soon' => 'Deadline due soon: :device (:kind) on :due_on, :days days left.',
        'deadline_overdue' => 'Deadline overdue: :device (:kind) since :due_on.',
        'service_created' => 'New service request :reference.',
        'service_status' => 'Service request :reference is now “:status”.',
        'service_assigned' => 'Service request :reference was assigned to you.',
        'service_reply' => 'New message on service request :reference.',
        'appointment_proposed' => 'Appointment proposed for :reference on :starts_at.',
        'appointment_rescheduled' => 'Appointment for :reference moved to :starts_at.',
        'appointment_confirmed' => 'Appointment for :reference on :starts_at confirmed.',
        'appointment_cancelled' => 'Appointment for :reference cancelled.',
    ],
    'read_all_done' => 'All marked as read.',
    'kinds' => [
        'maintenance' => 'Maintenance',
        'inspection' => 'Inspection',
        'calibration' => 'Calibration',
        'warranty' => 'Warranty',
    ],
    'statuses' => [
        'new' => 'New',
        'in_progress' => 'In progress',
        'query' => 'Query',
        'scheduled' => 'Scheduled',
        'awaiting_parts' => 'Awaiting parts',
        'in_work' => 'In work',
        'review' => 'In review',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ],
];
