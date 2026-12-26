<?php

namespace App\Console\Commands;

use App\Maintenance\MaintenanceManager;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class MaintenanceGenerate extends Command
{
    protected $signature = 'maintenance:generate';

    protected $description = 'Wartungsaufgaben aus den Fristregeln aller aktiven Pläne erzeugen oder aktualisieren (idempotent)';

    public function handle(MaintenanceManager $maintenance, TenantContext $context): int
    {
        $n = $context->runAsSystem('maintenance.generate', fn () => $maintenance->generateAll());
        $this->info("Offene Aufgaben: $n");

        return self::SUCCESS;
    }
}
