<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Katalogeinträge (Hersteller, Marken, Kategorien): Globale Einträge sieht jeder mit catalog.view, ändern kann sie nur der Systemkontext.
 * Mandanteneigene Einträge ändert und löscht nur der eigene Mandant; „copy“ (Kopie ableiten) steht für globale und eigene Einträge offen.
 */
class CatalogPolicy extends BasePolicy
{
    protected function module(): string
    {
        return 'catalog';
    }

    protected function permissionFor(string $ability): string
    {
        return $ability === 'copy' ? 'manage' : parent::permissionFor($ability);
    }

    public function copy(User $user, Model $model): bool
    {
        return $this->allows($user, 'copy', $model);
    }

    /** Freigeben, zurückziehen und Version ableiten sind Pflegeaktionen; globale Einträge sind ausgenommen (Systemkontext). */
    public function approve(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    public function derive(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    protected function sameTenant(User $user, Model $model): bool
    {
        return $model->getAttribute('tenant_id') === null || parent::sameTenant($user, $model);
    }

    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return ! in_array($ability, ['update', 'delete'], true) || $model->getAttribute('tenant_id') !== null;
    }
}
