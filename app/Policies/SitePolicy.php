<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Standorte: Wer sites.view_all besitzt, sieht alle Standorte seiner Kunden. Andere (Standortleiter) sehen und ändern nur
 * Standorte, für die sie verantwortlich sind. Anlegen, Löschen und die Verantwortlichen ändern bleibt Rollen mit view_all vorbehalten.
 */
class SitePolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'sites';
    }

    public function create(User $user): bool
    {
        return parent::create($user) && $user->hasPermission('sites.view_all');
    }

    public function delete(User $user, Model $model): bool
    {
        return parent::delete($user, $model) && $user->hasPermission('sites.view_all');
    }

    /** Verantwortliche festlegen: wie Anlegen. */
    public function assign(User $user, Model $model): bool
    {
        return $this->update($user, $model) && $user->hasPermission('sites.view_all');
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return $user->hasPermission('sites.view_all') || $this->isResponsible($user, $this->siteOf($model));
    }

    protected function siteOf(Model $model): Model
    {
        return $model;
    }

    private function isResponsible(User $user, Model $site): bool
    {
        return $site->responsibles()->where('users.id', $user->id)->exists();
    }
}
