<?php

namespace App\Console\Commands;

use App\Monitoring\HealthChecks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Betriebsprüfung (DB-105). Exitcode 0 = alles in Ordnung, 1 = mindestens ein Alarm (für externe Überwachung).
 * Mit --alert wird ein Alarm ins Protokoll geschrieben und, wenn MONITOR_ALERT_EMAIL gesetzt ist, gemailt (derselbe Alarm höchstens einmal je Zeitraum).
 */
class MonitorCheck extends Command
{
    protected $signature = 'monitor:check {--alert : Alarm ins Protokoll schreiben und per E-Mail melden}';

    protected $description = 'Betrieb prüfen: Datenbank, Speicher, Warteschlange/Worker, Scheduler, Zertifikat, Fehlerrate';

    public function handle(HealthChecks $checks): int
    {
        $alarms = [];
        foreach ($checks->all() as $c) {
            $this->line(sprintf('%-12s %-8s %s', $c['name'], $c['status'], $c['detail']));
            if ($c['status'] === 'alarm') {
                $alarms[] = $c;
            }
        }
        if ($alarms !== [] && $this->option('alert')) {
            $this->raiseAlarm($alarms);
        }

        return $alarms === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param  list<array{name: string, status: string, detail: string}>  $alarms */
    private function raiseAlarm(array $alarms): void
    {
        $text = implode("\n", array_map(fn ($a) => $a['name'].': '.$a['detail'], $alarms));
        Log::error('monitor.alarm', ['alarms' => $alarms]);
        $to = config('monitoring.alert_email');
        if (! $to) {
            return;
        }
        $key = 'monitoring.alert.'.sha1($text);
        if (! Cache::add($key, 1, now()->addMinutes((int) config('monitoring.alert_repeat_minutes')))) {
            return; // gleicher Alarm wurde kürzlich gemeldet
        }
        Mail::raw("DeviceBook Betriebsalarm\n\n$text\n\nAnleitung: docs/betrieb/runbook.md", fn ($m) => $m->to($to)->subject('DeviceBook: Betriebsalarm'));
    }
}
