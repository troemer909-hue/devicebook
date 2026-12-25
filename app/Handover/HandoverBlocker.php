<?php

namespace App\Handover;

use App\Models\Device;
use App\Models\Organization;

/** Offene Vorgänge eines Geräts (Serviceanfragen, geplante Wartungen/Prüfungen), die eine Übergabe blockieren oder mit übergeben werden. */
interface HandoverBlocker
{
    public function key(): string;

    public function open(Device $device): int;

    /** Offene Vorgänge dem neuen Kunden zuordnen. */
    public function transfer(Device $device, Organization $to): void;
}
