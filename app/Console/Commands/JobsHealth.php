<?php

namespace App\Console\Commands;

use App\Tenancy\QueueInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Überwachung der Warteschlange für Monitoring (Exitcode 0 = in Ordnung, 1 = Alarm).
 * Aufruf z. B. minütlich aus dem Monitoring oder über den Scheduler (schreibt dann ins Log).
 */
class JobsHealth extends Command
{
    protected $signature = 'jobs:health {--log : Alarm zusätzlich ins Log schreiben}';

    protected $description = 'Warteschlange prüfen: Rückstau, Alter des ältesten Jobs und fehlgeschlagene Jobs';

    public function handle(QueueInspector $queue): int
    {
        $limits = config('jobs.health');
        $pending = $queue->pending();
        $ageMinutes = $queue->oldestPendingMinutes();
        $failed = $queue->failedCount();

        $problems = [];
        if ($pending > $limits['max_pending']) {
            $problems[] = "Rückstau: $pending wartende Jobs (Grenze {$limits['max_pending']})";
        }
        if ($ageMinutes > $limits['max_age_minutes']) {
            $problems[] = "Ältester Job wartet seit $ageMinutes Minuten (Grenze {$limits['max_age_minutes']}); läuft der Worker?";
        }
        if ($failed > $limits['max_failed']) {
            $problems[] = "$failed fehlgeschlagene Jobs (Grenze {$limits['max_failed']}); siehe jobs:failed";
        }

        $this->line("pending=$pending oldest_minutes=$ageMinutes failed=$failed");
        foreach ($problems as $problem) {
            $this->error($problem);
        }
        if ($problems !== [] && $this->option('log')) {
            Log::error('jobs.health', ['problems' => $problems, 'pending' => $pending, 'failed' => $failed]);
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
