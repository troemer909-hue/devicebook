<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Aufbewahrungsfrist des Audit-Logs (DB-018)
Schedule::command('audit:purge')->dailyAt('03:30');
