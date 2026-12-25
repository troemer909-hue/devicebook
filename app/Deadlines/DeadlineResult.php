<?php

namespace App\Deadlines;

/** Ergebnis der Fristenberechnung. `driver` nennt den maßgeblichen Teil („time“ oder „counter“). */
final class DeadlineResult
{
    public function __construct(
        public readonly DeadlineStatus $status,
        public readonly ?string $dueDate = null, // Y-m-d
        public readonly ?int $daysRemaining = null, // negativ = Tage seit Fälligkeit
        public readonly ?float $dueCounter = null,
        public readonly ?float $counterRemaining = null,
        public readonly ?string $driver = null,
        public readonly ?string $reason = null, // bei „nicht bewertbar“: no_rule, no_reference_date, no_baseline_counter, no_current_counter
        public readonly ?string $overdueFrom = null, // erster Tag der Überfälligkeit (Fälligkeit plus Toleranz)
    ) {}
}
