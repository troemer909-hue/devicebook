<?php

namespace App\Service;

/** Status einer Serviceanfrage (Konzept 12.2). */
enum ServiceStatus: string
{
    case New = 'new';
    case Query = 'query';
    case InProgress = 'in_progress';
    case Scheduled = 'scheduled';
    case InWork = 'in_work';
    case AwaitingParts = 'awaiting_parts';
    case Review = 'review';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }
}
