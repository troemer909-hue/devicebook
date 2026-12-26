<?php

return [
    'categories' => [
        'deadline' => 'Süreler',
        'service' => 'Servis',
        'appointment' => 'Randevular',
    ],
    'channels' => [
        'in_app' => 'Uygulamada',
        'email' => 'E-posta',
    ],
    'events' => [
        'deadline_soon' => 'Süre yaklaşıyor: :device (:kind), :due_on, :days gün kaldı.',
        'deadline_overdue' => 'Süre geçti: :device (:kind), :due_on tarihinden beri.',
        'service_created' => 'Yeni servis talebi :reference.',
        'service_status' => 'Servis talebi :reference şimdi “:status” durumunda.',
        'service_assigned' => 'Servis talebi :reference size atandı.',
        'service_reply' => 'Servis talebi :reference için yeni mesaj.',
        'appointment_proposed' => ':reference için :starts_at tarihinde randevu önerildi.',
        'appointment_rescheduled' => ':reference randevusu :starts_at tarihine ertelendi.',
        'appointment_confirmed' => ':reference randevusu :starts_at için onaylandı.',
        'appointment_cancelled' => ':reference randevusu iptal edildi.',
    ],
    'read_all_done' => 'Tümü okundu olarak işaretlendi.',
    'kinds' => [
        'maintenance' => 'Bakım',
        'inspection' => 'Muayene',
        'calibration' => 'Kalibrasyon',
        'warranty' => 'Garanti',
    ],
    'statuses' => [
        'new' => 'Yeni',
        'in_progress' => 'İşlemde',
        'query' => 'Soru',
        'scheduled' => 'Planlandı',
        'awaiting_parts' => 'Parça bekleniyor',
        'in_work' => 'Çalışılıyor',
        'review' => 'İncelemede',
        'completed' => 'Tamamlandı',
        'cancelled' => 'İptal edildi',
    ],
];
