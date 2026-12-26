<?php

namespace App\Policies;

/** Messmittel gehören dem Servicebetrieb: Modul „instruments“, kein Kundenbezug. */
class MeasuringInstrumentPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'instruments';
    }
}
