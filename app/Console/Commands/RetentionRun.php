<?php

namespace App\Console\Commands;

use App\Retention\RetentionRunner;
use Illuminate\Console\Command;

class RetentionRun extends Command
{
    protected $signature = 'retention:run';

    protected $description = 'Betriebsdaten nach den konfigurierten Aufbewahrungsfristen löschen (protokolliert)';

    public function handle(RetentionRunner $runner): int
    {
        foreach ($runner->run() as $kind => $n) {
            $this->line("$kind: $n");
        }

        return self::SUCCESS;
    }
}
