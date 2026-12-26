<?php

namespace App\Policies;

/** Mängel: Modul „maintenance“; Erledigen setzt die Berechtigung zur Durchführung voraus. */
class FindingPolicy extends MaintenancePlanPolicy
{
    protected function permissionFor(string $ability): string
    {
        return $ability === 'update' ? 'perform' : parent::permissionFor($ability);
    }
}
