<?php

namespace App\Actions\Organizations;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\OrganizationScope;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Zuständigkeit eines Benutzers für Kunden: „alle Kunden“ oder eine Auswahl.
 * Regeln: Wer nicht auf alle Kunden zugreift, kann auch nicht „alle“ vergeben, und gewählte Kunden müssen für den
 * Vergebenden sichtbar sein (die Abfrage läuft über die Basisschicht: Mandant und eigene Zuweisung).
 */
class AssignResponsibilities
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  string[]  $organizationIds */
    public function handle(User $actor, User $target, OrganizationScope $scope, array $organizationIds): User
    {
        $organizationIds = array_values(array_unique($organizationIds));
        if ($scope === OrganizationScope::All) {
            if ($actor->contextOrganizationIds() !== null) {
                throw ValidationException::withMessages(['scope' => __('organizations.scope_all_forbidden')]);
            }
            $organizationIds = [];
        } elseif ($organizationIds !== [] && Organization::query()->whereIn('id', $organizationIds)->count() !== count($organizationIds)) {
            throw ValidationException::withMessages(['organization_ids' => __('organizations.invalid_selection')]);
        }

        $old = ['scope' => $target->organization_scope->value, 'organization_ids' => $target->assignedOrganizationIds()];
        DB::transaction(function () use ($target, $scope, $organizationIds) {
            UserOrganization::query()->where('user_id', $target->id)->delete();
            foreach ($organizationIds as $id) {
                UserOrganization::query()->create(['user_id' => $target->id, 'organization_id' => $id]);
            }
            $target->update(['organization_scope' => $scope]);
        });
        sort($old['organization_ids']);
        $new = ['scope' => $scope->value, 'organization_ids' => $organizationIds];
        sort($new['organization_ids']);
        if ($old !== $new) {
            $this->audit->record(AuditEventType::ResponsibilityChanged, $target, ['old' => $old, 'new' => $new], $actor);
        }

        return $target->refresh();
    }
}
