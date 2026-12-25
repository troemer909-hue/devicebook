<?php

namespace App\Policies;

/** Support-Freigaben verwalten nur Mandantenadministratoren (Recht support.grant). */
class SupportAccessGrantPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'support';
    }

    protected function permissionFor(string $ability): string
    {
        return 'grant';
    }
}
