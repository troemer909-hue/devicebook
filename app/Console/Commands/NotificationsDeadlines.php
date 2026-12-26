<?php

namespace App\Console\Commands;

use App\Notifications\Center\DeadlineNotifier;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class NotificationsDeadlines extends Command
{
    protected $signature = 'notifications:deadlines';

    protected $description = 'Fristerinnerungen (90/30/7 Tage, überfällig) zustellen; je Frist und Empfänger genau einmal';

    public function handle(DeadlineNotifier $notifier, TenantContext $context): int
    {
        $r = $context->runAsSystem('notifications.deadlines', fn () => $notifier->run());
        $this->info("Fristen geprüft: {$r['checked']}, zugestellt: {$r['delivered']}");

        return self::SUCCESS;
    }
}
