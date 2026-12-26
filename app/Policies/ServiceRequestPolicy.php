<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Serviceanfragen: Modul „service“. Antworten und Stornieren (reply) dürfen auch Kundenbenutzer; Zuweisen, Wiedereröffnen (manage) und
 * Arbeiten dokumentieren (work) nur der Service. Welcher Statusübergang erlaubt ist, entscheidet der Statusautomat im ServiceRequestManager.
 * Wer nicht alle Standorte sieht, braucht ein für ihn sichtbares Gerät.
 */
class ServiceRequestPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'service';
    }

    protected function permissionFor(string $ability): string
    {
        return match ($ability) {
            'viewAny', 'view' => 'view',
            'create' => 'create',
            'transition', 'reply' => 'reply',
            'work' => 'work',
            default => 'manage', // assign, reopen
        };
    }

    public function transition(User $user, Model $model): bool
    {
        return $this->allows($user, 'transition', $model);
    }

    public function reply(User $user, Model $model): bool
    {
        return $this->allows($user, 'reply', $model);
    }

    public function assign(User $user, Model $model): bool
    {
        return $this->allows($user, 'assign', $model);
    }

    public function reopen(User $user, Model $model): bool
    {
        return $this->allows($user, 'reopen', $model);
    }

    public function work(User $user, Model $model): bool
    {
        return $this->allows($user, 'work', $model);
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $user->hasPermission('sites.view_all') || Device::query()->visibleTo($user)->whereKey($model->getAttribute('device_id'))->exists();
    }
}
