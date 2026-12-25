<?php

namespace Tests\Isolation;

use App\Enums\OrganizationScope;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;

/**
 * Wie die Probe an echte Objekte von Mandant A / Kunde A kommt: Pfadparametername → Erzeuger.
 * Neue Routen mit {parameter} brauchen hier einen Eintrag, sonst schlägt IsolationSuiteTest fehl.
 * Der Erzeuger bekommt Mandant, Kundenorganisation und gibt die ID des Objekts zurück.
 */
final class IsolationFixtures
{
    /** @return array<string, callable(Tenant, Organization): array{id: string, marker: string}> */
    public static function creators(): array
    {
        return [
            'organization' => fn ($tenant, $org) => ['id' => $org->id, 'marker' => $org->name],
            'tenant' => fn ($tenant, $org) => ['id' => $tenant->id, 'marker' => $tenant->name],
            'user' => function ($tenant, $org) {
                $u = User::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Geheimer Name '.uniqid(), 'organization_scope' => OrganizationScope::Assigned]);
                UserOrganization::create(['user_id' => $u->id, 'organization_id' => $org->id]);

                return ['id' => $u->id, 'marker' => $u->email];
            },
        ];
    }
}
