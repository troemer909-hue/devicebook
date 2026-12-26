<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Ein Termin wurde vorgeschlagen, verschoben, bestätigt oder abgesagt (Grundlage für Benachrichtigungen, DB-088). */
class ServiceAppointmentChanged
{
    use Dispatchable;

    /** @param  string  $change  proposed|rescheduled|confirmed|cancelled */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $serviceRequestId,
        public readonly string $appointmentId,
        public readonly string $change,
        public readonly ?string $actorId,
    ) {}
}
