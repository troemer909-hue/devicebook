<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Geräte: Modul „devices“. Standortbezug wie bei Standorten (sites.view_all oder verantwortlich). Außer Betrieb nehmen ist eine eigene Berechtigung. */
class DevicePolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'devices';
    }

    protected function permissionFor(string $ability): string
    {
        return $ability === 'decommission' ? 'decommission' : parent::permissionFor($ability);
    }

    public function decommission(User $user, Model $model): bool
    {
        return $this->allows($user, 'decommission', $model);
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        if ($user->hasPermission('sites.view_all')) {
            return true;
        }

        return $model->getAttribute('site_id') !== null
            && $model->site()->visibleTo($user)->exists();
    }
}
