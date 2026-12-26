<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Der Fristenstatus eines Plans oder Messmittels hat sich geändert (Grundlage für Benachrichtigungen). */
class DeadlineStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly ?string $deviceId,
        public readonly string $kind,
        public readonly ?string $from,
        public readonly string $to,
        public readonly ?string $dueOn,
    ) {}
}
