<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Exporte: Modul „devices“, Aktion „export“. Abrufen darf, wer den Export erstellt hat, sowie die Serviceleitung (devices.release). */
class ExportPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'devices';
    }

    protected function permissionFor(string $ability): string
    {
        return 'export';
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $model->getAttribute('created_by') === $user->id || $user->hasPermission('devices.release');
    }
}
