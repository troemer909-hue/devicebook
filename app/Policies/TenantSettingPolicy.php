<?php

namespace App\Policies;

class TenantSettingPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'settings';
    }
}
