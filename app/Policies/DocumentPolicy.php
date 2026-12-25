<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Dokumente: Modul „documents“. Sichtbarkeit (intern/kundensichtbar) und Kundenorganisation regelt BasePolicy.
 * Objektbezug: Wer nicht alle Standorte sieht, sieht nur Dokumente, die an ein für ihn sichtbares Gerät gebunden sind.
 */
class DocumentPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'documents';
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        if ($user->hasPermission('sites.view_all')) {
            return true;
        }
        $deviceIds = $model instanceof Document ? $model->links()->where('linkable_type', 'device')->pluck('linkable_id') : collect();

        return $deviceIds->isNotEmpty() && Device::query()->visibleTo($user)->whereIn('id', $deviceIds)->exists();
    }
}
