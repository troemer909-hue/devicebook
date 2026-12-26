<?php

namespace App\Events;

use App\Models\CounterReading;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ein neuer Zählerstand wurde gespeichert. Auslöser der Fristneuberechnung: Zählerbasierte Fristen (DB-043) werden anhand des aktuellen
 * Zählerstands bewertet. Die Hörer (Fristen der Wartung und Prüfung, DB-067/DB-072) hängen sich an dieses Ereignis.
 */
final class CounterReadingRecorded
{
    use Dispatchable;

    public function __construct(public readonly CounterReading $reading) {}
}
