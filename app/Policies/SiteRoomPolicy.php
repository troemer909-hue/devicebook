<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Räume folgen den Regeln ihres Standorts. */
class SiteRoomPolicy extends SitePolicy
{
    protected function siteOf(Model $model): Model
    {
        return $model->site;
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->allows($user, 'delete', $model);
    }
}
