<?php

namespace App\Policies;

use App\Enums\OrganizationType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class OrganizationPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'organizations';
    }

    protected function organizationIdOf(Model $model): ?string
    {
        return $model->getKey(); // eine Organisation ist ihr eigener Kundenbezug
    }

    /** „Eigener Betrieb“ ist fester Bestandteil des Mandanten und nicht löschbar. */
    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return ! ($ability === 'delete' && $model->type === OrganizationType::OwnOperation);
    }
}
