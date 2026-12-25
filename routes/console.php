<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Aufbewahrungsfrist des Audit-Logs (DB-018)
\Illuminate\Support\Facades\Schedule::command('audit:purge')->dailyAt('03:30');
