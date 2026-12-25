<?php

namespace App\Console\Commands;

use App\Labels\LabelManager;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class LabelsPurge extends Command
{
    protected $signature = 'labels:purge';

    protected $description = 'Abgelaufene Etiketten-PDFs löschen';

    public function handle(LabelManager $labels, TenantContext $context): int
    {
        $total = 0;
        $context->runAsSystem('labels.purge', function () use ($labels, &$total) {
            $total = $labels->removeExpiredFiles();
        });
        $this->info("Gelöscht: $total");

        return self::SUCCESS;
    }
}
