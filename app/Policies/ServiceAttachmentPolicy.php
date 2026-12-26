<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Anhänge von Serviceanfragen: gleiche Regeln wie die Serviceanfrage (Melden gehört zu „reply“). */
class ServiceAttachmentPolicy extends ServiceRequestPolicy
{
    protected function permissionFor(string $ability): string
    {
        return $ability === 'report' ? 'reply' : parent::permissionFor($ability);
    }

    public function report(User $user, Model $model): bool
    {
        return $this->allows($user, 'report', $model);
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $user->hasPermission('sites.view_all') || Device::query()->visibleTo($user)->whereKey(ServiceRequest::query()->whereKey($model->getAttribute('service_request_id'))->value('device_id'))->exists();
    }
}
