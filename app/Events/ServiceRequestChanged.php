<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Etwas im Vorgang hat sich geändert (Grundlage der Benachrichtigungen, DB-088). `ref` kennzeichnet das einzelne Ereignis (z. B. Nachrichten-ID). */
class ServiceRequestChanged
{
    use Dispatchable;

    /** @param  string  $change  created|status|assigned|reply */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $serviceRequestId,
        public readonly string $change,
        public readonly ?string $actorId,
        public readonly string $ref,
        public readonly ?string $status = null,
        public readonly string $visibility = 'customer',
    ) {}
}
