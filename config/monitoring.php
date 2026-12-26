<?php

return [
    // Speicher: Alarm, wenn auf dem Datenträger der Ablage weniger als dieser Anteil frei ist
    'disk_min_free_percent' => (float) env('MONITOR_DISK_MIN_FREE_PERCENT', 15),
    // Scheduler: Herzschlag wird jede Minute geschrieben; Alarm, wenn er älter ist
    'heartbeat_max_minutes' => (int) env('MONITOR_HEARTBEAT_MAX_MINUTES', 5),
    // Fehlerrate: Alarm ab so vielen ERROR-Einträgen in der letzten Stunde im Anwendungsprotokoll
    'errors_per_hour' => (int) env('MONITOR_ERRORS_PER_HOUR', 50),
    // Zertifikat: Hostname (leer = Prüfung aus) und Warnung vor Ablauf in Tagen
    'tls_host' => env('MONITOR_TLS_HOST'),
    'tls_warn_days' => (int) env('MONITOR_TLS_WARN_DAYS', 21),
    // Alarmweg: E-Mail an diese Adresse (leer = nur Protokoll); gleicher Alarm höchstens einmal je Zeitraum
    'alert_email' => env('MONITOR_ALERT_EMAIL'),
    'alert_repeat_minutes' => (int) env('MONITOR_ALERT_REPEAT_MINUTES', 60),
];
