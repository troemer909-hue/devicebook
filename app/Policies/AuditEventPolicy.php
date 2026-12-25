<?php

namespace App\Policies;

class AuditEventPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'audit';
    }
}
