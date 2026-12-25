<?php

namespace App\Policies;

use App\Models\User;

/**
 * Mandanten verwaltet nur die Plattformverwaltung (Berechtigung platform.manage_tenants).
 * Der Mandant selbst ist keine mandantengebundene Zeile; deshalb keine BasePolicy.
 */
class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_platform_admin && $user->hasPermission('platform.manage_tenants');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user): bool
    {
        return $this->viewAny($user);
    }
}
