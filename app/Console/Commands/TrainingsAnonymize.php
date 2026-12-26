<?php

namespace App\Console\Commands;

use App\Actions\Devices\RecordManager;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class TrainingsAnonymize extends Command
{
    protected $signature = 'trainings:anonymize';

    protected $description = 'Personenbezogene Angaben in Einweisungen nach Ablauf der Aufbewahrungsfrist anonymisieren';

    public function handle(RecordManager $records, TenantContext $context): int
    {
        $n = $context->runAsSystem('trainings.anonymize', fn () => $records->anonymizeExpired());
        $this->info("Anonymisiert: $n");

        return self::SUCCESS;
    }
}
