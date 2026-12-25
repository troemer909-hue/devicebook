<?php

namespace App\Handover\Categories;

use App\Handover\HandoverCategory;
use App\Handover\HandoverContext;
use App\Models\Device;

/**
 * Personenbezogenes und Kundennotizen (Verantwortliche, Kontakte, Einweisungsnachweise des Vorbesitzers). Voreinstellung: nicht übernommen.
 * Solange diese Daten am Gerät noch nicht geführt werden (DB-063 ff.), gibt es nichts zu übertragen; die Kategorie ist bereits wählbar,
 * damit Auswahl und Protokoll unverändert bleiben, wenn Module sie füllen.
 */
class Personal implements HandoverCategory
{
    public function key(): string
    {
        return 'personal';
    }

    public function default(): bool
    {
        return false;
    }

    public function mandatory(): bool
    {
        return false;
    }

    public function count(Device $device): int
    {
        return 0;
    }

    public function apply(HandoverContext $context, bool $carried): void {}
}
