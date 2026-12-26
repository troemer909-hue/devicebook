<?php

namespace App\Console\Commands;

use App\Actions\Users\TemporaryAccessManager;
use Illuminate\Console\Command;

class AccessExpireTemporary extends Command
{
    protected $signature = 'access:expire-temporary';

    protected $description = 'Abgelaufene zeitlich begrenzte Zugänge externer Prüfer beenden (Benutzer sperren, Sitzungen beenden)';

    public function handle(TemporaryAccessManager $manager): int
    {
        $this->info('Beendet: '.$manager->expireDue());

        return self::SUCCESS;
    }
}
