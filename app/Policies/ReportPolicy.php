<?php

namespace App\Policies;

/** Protokollaufträge: Modul „maintenance“; erzeugen darf, wer Wartungen und Prüfungen durchführen darf. Gerätebezug wie bei den Plänen. */
class ReportPolicy extends MaintenancePlanPolicy
{
    protected function permissionFor(string $ability): string
    {
        return $ability === 'create' ? 'perform' : parent::permissionFor($ability);
    }
}
