<?php

namespace App\Deadlines;

use DateTimeImmutable;

/**
 * Ereignisse und Stände, aus denen eine Frist berechnet wird. Daten sind Kalenderdaten (Y-m-d) in der Zeitzone des Standorts.
 * Ein geplanter Termin (`plannedDate`) wird absichtlich ignoriert: Er verlängert keine Frist (Konzept 6.3).
 */
final class DeadlineInput
{
    public function __construct(
        public readonly DateTimeImmutable $now,
        public readonly string $timezone = 'Europe/Berlin',
        public readonly ?string $lastDoneDate = null,
        public readonly ?float $lastDoneCounter = null,
        public readonly ?string $gridAnchorDate = null, // Fälligkeitstermin der letzten abgeschlossenen Durchführung (feste Raster)
        public readonly ?string $commissioningDate = null,
        public readonly ?float $commissioningCounter = null,
        public readonly ?float $currentCounter = null,
        public readonly ?string $plannedDate = null,
    ) {}
}
