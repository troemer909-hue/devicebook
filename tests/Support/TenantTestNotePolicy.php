<?php

namespace Tests\Support;

use App\Policies\BasePolicy;

class TenantTestNotePolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'organizations'; // vorhandene Berechtigung genügt für den Test
    }
}
