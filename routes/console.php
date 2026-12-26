<?php

use App\Monitoring\HealthChecks;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Aufbewahrungsfrist des Audit-Logs (DB-018)
Schedule::command('audit:purge')->dailyAt('03:30');

// Hintergrundjobs (DB-021): Überwachung und Aufräumen. Der Scheduler selbst läuft minütlich per Cron (docs/entwicklung/jobs.md).
Schedule::command('support:expire')->everyMinute();
Schedule::command('jobs:health --log')->everyFiveMinutes();
Schedule::command('queue:prune-failed --hours='.config('jobs.prune_failed_hours'))->dailyAt('04:00');
Schedule::command('queue:prune-batches --hours=48')->dailyAt('04:10');

// QR-Etiketten (DB-053): abgelaufene PDFs löschen
Schedule::command('labels:purge')->hourly();

// Dokumentenzentrum (DB-056): offene oder fehlgeschlagene Virenscans wiederholen
Schedule::command('documents:rescan')->everyFiveMinutes();

// CSV-Exporte (DB-060): abgelaufene Dateien löschen
Schedule::command('exports:purge')->hourly();

// Einweisungen (DB-063): Personenbezogenes nach Ablauf der Frist anonymisieren
Schedule::command('trainings:anonymize')->daily();

// Wartung (DB-067): Aufgaben aus den Fristregeln erzeugen und Fälligkeiten nachführen
Schedule::command('maintenance:generate')->dailyAt('03:30');

// Fristenstatus (DB-072): stündlich neu bewerten, damit der Tageswechsel in der Zeitzone jedes Standorts greift (idempotent)
Schedule::command('deadlines:evaluate')->hourly()->withoutOverlapping();

// Benachrichtigungen (DB-088): Fristerinnerungen nach der stündlichen Bewertung; Dubletten schließt der eindeutige Schlüssel aus
Schedule::command('notifications:deadlines')->hourlyAt(20)->withoutOverlapping();

// Tägliche Zusammenfassung (DB-089)
Schedule::command('notifications:digest')->dailyAt('07:10');

// Bizzify (DB-097/098): nur für den Eastcon-Mandanten; ohne Konfiguration ohne Wirkung
Schedule::command('integrations:bizzify --pull')->hourly();
Schedule::command('integrations:bizzify --outbox')->everyTenMinutes();

// Externe Prüfer (DB-099): abgelaufene Zugänge beenden; die Middleware sperrt zusätzlich bei jeder Anfrage sofort
Schedule::command('access:expire-temporary')->everyMinute();

// Aufbewahrung (DB-101): Betriebsdaten nach Fristen löschen, täglich nachts
Schedule::command('retention:run')->dailyAt('03:30');

// Betrieb (DB-105): Herzschlag des Schedulers und Prüfung mit Alarm
Schedule::call(fn () => Cache::forever(HealthChecks::HEARTBEAT_KEY, time()))->name('monitoring.heartbeat')->everyMinute();
Schedule::command('monitor:check --alert')->everyFiveMinutes();
