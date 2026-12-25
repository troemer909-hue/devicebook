<?php

namespace App\Policies;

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
}
