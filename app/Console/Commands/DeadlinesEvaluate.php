<?php

namespace App\Console\Commands;

use App\DueDates\DeadlineEvaluator;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class DeadlinesEvaluate extends Command
{
    protected $signature = 'deadlines:evaluate';

    protected $description = 'Fristenstatus aller Wartungs-/Prüfpläne und Messmittel neu bewerten und speichern (idempotent, Zeitzone je Standort)';

    public function handle(DeadlineEvaluator $evaluator, TenantContext $context): int
    {
        $r = $context->runAsSystem('deadlines.evaluate', fn () => $evaluator->evaluateAll());
        $this->info("Pläne: {$r['plans']}, Messmittel: {$r['instruments']}, Garantien: {$r['warranties']}, entfernt: {$r['removed']}");

        return self::SUCCESS;
    }
}
