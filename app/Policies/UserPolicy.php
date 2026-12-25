<?php

namespace App\Policies;

use App\Enums\OrganizationScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'users';
    }

    /** Benutzer ohne Organisationsbezug (alle Kunden) sind nur mit Zugriff auf alle Kunden verwaltbar. */
    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        if ($model->getKey() === $user->getKey()) {
            return true;
        }
        if ($user->contextOrganizationIds() === null) {
            return true;
        }
        if ($model->organization_scope === OrganizationScope::All) {
            return false;
        }

        $assigned = $model->assignedOrganizationIds();

        // Ohne Kundenzuordnung verwaltbar nur mit Zugriff auf alle Kunden (siehe oben)
        return $assigned !== [] && array_diff($assigned, $user->contextOrganizationIds()) === [];
    }
}
