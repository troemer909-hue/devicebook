<?php

namespace App\Notifications\Center;

use App\Models\User;

/** E-Mail-Kanal der Benachrichtigungen. Die Vorlagen und der Versand folgen mit DB-089; bis dahin bleibt der Kanal ohne Wirkung. */
class EmailChannel
{
    /** @param  array<string, mixed>  $params */
    public function send(User $user, string $event, string $category, array $params, string $frequency): void
    {
        // DB-089
    }
}
