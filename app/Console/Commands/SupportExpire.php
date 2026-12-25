<?php

namespace App\Console\Commands;

use App\Actions\Support\SupportAccessManager;
use Illuminate\Console\Command;

class SupportExpire extends Command
{
    protected $signature = 'support:expire';

    protected $description = 'Abgelaufene Support-Freigaben beenden und alte unbeantwortete Anfragen schließen';

    public function handle(SupportAccessManager $support): int
    {
        $this->info($support->expireDue().' Freigabe(n) beendet.');

        return self::SUCCESS;
    }
}
