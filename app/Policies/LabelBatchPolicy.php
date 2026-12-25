<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Etikettenaufträge sieht, wer sie erstellt hat, sowie wer Sperren freigeben darf (Leitung); das PDF enthält Klartext-Token. Recht: Modul „devices“. */
class LabelBatchPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'devices';
    }

    protected function permissionFor(string $ability): string
    {
        return 'manage';
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $model->getAttribute('created_by') === $user->id || $user->hasPermission('devices.release');
    }
}
