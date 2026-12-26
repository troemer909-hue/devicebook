<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Nachweise am Gerät: Modul „devices“; wer nicht alle Standorte sieht, braucht ein für ihn sichtbares Gerät. */
class TrainingPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'devices';
    }

    protected function permissionFor(string $ability): string
    {
        return $ability === 'release' ? 'release' : parent::permissionFor($ability);
    }

    public function release(User $user, Model $model): bool
    {
        return $this->allows($user, 'release', $model);
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $user->hasPermission('sites.view_all') || Device::query()->visibleTo($user)->whereKey($model->getAttribute('device_id'))->exists();
    }
}
