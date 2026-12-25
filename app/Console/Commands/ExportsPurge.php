<?php

namespace App\Console\Commands;

use App\Exports\ExportManager;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class ExportsPurge extends Command
{
    protected $signature = 'exports:purge';

    protected $description = 'Abgelaufene Export-Dateien löschen';

    public function handle(ExportManager $exports, TenantContext $context): int
    {
        $n = $context->runAsSystem('exports.purge', fn () => $exports->removeExpiredFiles());
        $this->info("Gelöscht: $n");

        return self::SUCCESS;
    }
}
