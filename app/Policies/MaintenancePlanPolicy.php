<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Wartungspläne und -aufgaben: Modul „maintenance“; wer nicht alle Standorte sieht, braucht ein für ihn sichtbares Gerät. Durchführen ist eine eigene Berechtigung. */
class MaintenancePlanPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'maintenance';
    }

    protected function permissionFor(string $ability): string
    {
        return $ability === 'complete' ? 'perform' : parent::permissionFor($ability);
    }

    public function complete(User $user, Model $model): bool
    {
        return $this->allows($user, 'complete', $model);
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $user->hasPermission('sites.view_all') || Device::query()->visibleTo($user)->whereKey($model->getAttribute('device_id'))->exists();
    }
}
