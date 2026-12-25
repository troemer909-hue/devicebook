<?php

namespace App\Enums;

/** Betriebsart eines Mandanten (Konzept 4.1, 17.1). */
enum OperatingMode: string
{
    /** Serviceorganisation: verwaltet Kunden und deren Geräte. */
    case Service = 'service';

    /** Eigenbetrieb: betreibt die Geräte selbst; Service-Funktionen sind ausgeblendet. */
    case OwnOperation = 'own_operation';
}
