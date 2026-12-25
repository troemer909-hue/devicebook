<?php

namespace App\Enums;

enum OrganizationType: string
{
    /** Kunde einer Serviceorganisation. */
    case Customer = 'customer';

    /** Selbstbetreiber: Der Mandant betreibt die Geräte selbst („Eigener Betrieb“). */
    case OwnOperation = 'own_operation';
}
