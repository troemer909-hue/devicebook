<?php

namespace App\Policies;

class TenantModulePolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'settings';
    }
}
