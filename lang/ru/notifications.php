<?php

return [
    'categories' => [
        'deadline' => 'Сроки',
        'service' => 'Сервис',
        'appointment' => 'Встречи',
    ],
    'channels' => [
        'in_app' => 'В приложении',
        'email' => 'Эл. почта',
    ],
    'events' => [
        'deadline_soon' => 'Скоро срок: :device (:kind) — :due_on, осталось дней: :days.',
        'deadline_overdue' => 'Срок просрочен: :device (:kind) с :due_on.',
        'service_created' => 'Новая сервисная заявка :reference.',
        'service_status' => 'Статус сервисной заявки :reference: «:status».',
        'service_assigned' => 'Сервисная заявка :reference назначена вам.',
        'service_reply' => 'Новое сообщение по сервисной заявке :reference.',
        'appointment_proposed' => 'Предложена встреча по :reference на :starts_at.',
        'appointment_rescheduled' => 'Встреча по :reference перенесена на :starts_at.',
        'appointment_confirmed' => 'Встреча по :reference на :starts_at подтверждена.',
        'appointment_cancelled' => 'Встреча по :reference отменена.',
    ],
    'read_all_done' => 'Все отмечены как прочитанные.',
    'kinds' => [
        'maintenance' => 'Обслуживание',
        'inspection' => 'Проверка',
        'calibration' => 'Калибровка',
        'warranty' => 'Гарантия',
    ],
    'statuses' => [
        'new' => 'Новая',
        'in_progress' => 'В обработке',
        'query' => 'Уточнение',
        'scheduled' => 'Запланирована',
        'awaiting_parts' => 'Ожидание запчастей',
        'in_work' => 'В работе',
        'review' => 'На проверке',
        'completed' => 'Завершена',
        'cancelled' => 'Отменена',
    ],
];
