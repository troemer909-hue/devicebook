<?php

namespace App\Console\Commands;

use App\Notifications\Center\EmailChannel;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

class NotificationsDigest extends Command
{
    protected $signature = 'notifications:digest';

    protected $description = 'Tägliche E-Mail-Zusammenfassungen der Benachrichtigungen versenden';

    public function handle(EmailChannel $email, TenantContext $context): int
    {
        $n = $context->runAsSystem('notifications.digest', fn () => $email->sendDigests());
        $this->info("Zusammenfassungen versendet: $n");

        return self::SUCCESS;
    }
}
