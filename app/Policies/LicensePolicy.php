<?php

namespace App\Policies;

class LicensePolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'settings';
    }
}
