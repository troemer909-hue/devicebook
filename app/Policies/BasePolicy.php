<?php

namespace App\Policies;

use App\Enums\Visibility;
use App\Models\User;
use App\Retention\ReadOnlyGuard;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis-Policy mit den vier Prüfschritten aus Konzept 22.4:
 *  1. Mandant: gehört das Objekt zum Mandanten des Benutzers?
 *  2. Kundenorganisation und Sichtbarkeitsstufe
 *  3. Berechtigung der Rolle für Modul und Aktion
 *  4. Objektbezug (Standort, Zuweisung) – pro Policy überschreibbar
 * Jede Policy erbt davon und nennt nur ihr Modul. Abweichungen sind die Ausnahme und gehören ins Review.
 */
abstract class BasePolicy
{
    /** Modulname der Berechtigungen, z. B. "users" (→ users.view, users.manage). */
    abstract protected function module(): string;

    /** Zuordnung Aktion → Berechtigungsaktion. Unbekannte Aktionen gelten als "manage". */
    protected function permissionFor(string $ability): string
    {
        return match ($ability) {
            'viewAny', 'view' => 'view',
            default => 'manage',
        };
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'viewAny');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->allows($user, 'view', $model);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->allows($user, 'update', $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->allows($user, 'delete', $model);
    }

    /** Schritt 3 (immer) plus die Schritte 1, 2 und 4, sobald ein Objekt vorliegt. */
    final protected function allows(User $user, string $ability, ?Model $model = null): bool
    {
        if (! $user->hasPermission($this->module().'.'.$this->permissionFor($ability))) {
            return false;
        }
        if ($model === null) {
            return true;
        }

        return $this->sameTenant($user, $model)
            && $this->writableOrganization($model, $ability)
            && $this->organizationAllowed($user, $model)
            && $this->visibilityAllowed($user, $model)
            && $this->objectRelation($user, $model, $ability);
    }

    /** Schritt 1 */
    protected function sameTenant(User $user, Model $model): bool
    {
        $tenantId = $user->effectiveTenantId();

        return $tenantId !== null && $model->getAttribute('tenant_id') === $tenantId;
    }

    /** Auslaufphase (DB-101): Ändern und Löschen sind für Objekte eines Kunden mit gemeldetem Vertragsende gesperrt; Lesen bleibt. */
    protected function writableOrganization(Model $model, string $ability): bool
    {
        if (in_array($ability, ['view', 'viewAny'], true)) {
            return true;
        }

        return ! ReadOnlyGuard::ended($this->organizationIdOf($model));
    }

    /** Schritt 2a: Kundenorganisation */
    protected function organizationAllowed(User $user, Model $model): bool
    {
        $orgIds = $user->contextOrganizationIds();
        $organizationId = $this->organizationIdOf($model);
        if ($orgIds === null || $organizationId === null) {
            return true; // Zugriff auf alle Kunden bzw. Objekt ohne Kundenbezug
        }

        return in_array($organizationId, $orgIds, true);
    }

    /** Schritt 2b: Sichtbarkeitsstufe */
    protected function visibilityAllowed(User $user, Model $model): bool
    {
        $visibility = $model->getAttribute('visibility');
        if (! $visibility instanceof Visibility || $visibility === Visibility::CustomerVisible) {
            return true;
        }

        return $user->hasPermission('content.view_internal');
    }

    /** Schritt 4: Standard erlaubt; Policies mit Standort-/Zuweisungsbezug überschreiben. */
    protected function objectRelation(User $user, Model $model, string $ability): bool
    {
        return true;
    }

    protected function organizationIdOf(Model $model): ?string
    {
        return $model->getAttribute('organization_id');
    }
}
