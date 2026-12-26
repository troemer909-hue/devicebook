<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Garantien, Verlängerungen und Garantiefälle: Modul „warranties“; wer nicht alle Standorte sieht, braucht ein für ihn sichtbares Gerät. */
class WarrantyPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'warranties';
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $user->hasPermission('sites.view_all') || Device::query()->visibleTo($user)->whereKey($model->getAttribute('device_id'))->exists();
    }
}
