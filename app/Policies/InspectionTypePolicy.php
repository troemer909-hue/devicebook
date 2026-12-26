<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Prüfarten: Regeln siehe MaintenancePlanPolicy (ohne Gerätebezug). */
class InspectionTypePolicy extends MaintenancePlanPolicy
{
    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return true;
    }
}
