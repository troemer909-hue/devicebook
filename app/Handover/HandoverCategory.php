<?php

namespace App\Handover;

use App\Models\Device;

/** Eine Datenkategorie der Geräteübergabe. „Übernommen“ geht an den neuen Kunden, sonst bleibt sie beim Vorbesitzer (Archivkopie). */
interface HandoverCategory
{
    public function key(): string;

    /** Voreinstellung nach der Regel „technische Historie ja, kaufmännisch und personenbezogen nein“. */
    public function default(): bool;

    /** Pflichtkategorien werden immer übernommen (Stammdaten). */
    public function mandatory(): bool;

    /** Anzahl der Datensätze des Geräts in dieser Kategorie (für die Vorschau). */
    public function count(Device $device): int;

    public function apply(HandoverContext $context, bool $carried): void;
}
