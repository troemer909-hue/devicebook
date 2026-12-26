<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Termine: ansehen/bestätigen/absagen wie „antworten“ (auch Kunden), vorschlagen und verschieben nur der Service (service.work). */
class AppointmentPolicy extends ServiceRequestPolicy
{
    protected function permissionFor(string $ability): string
    {
        return match ($ability) {
            'confirm', 'cancel' => 'reply',
            'update' => 'work',
            default => parent::permissionFor($ability),
        };
    }

    public function confirm(User $user, Model $model): bool
    {
        return $this->allows($user, 'confirm', $model);
    }

    public function cancel(User $user, Model $model): bool
    {
        return $this->allows($user, 'cancel', $model);
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $user->hasPermission('sites.view_all') || Device::query()->visibleTo($user)->whereKey($model->getAttribute('device_id'))->exists();
    }
}
