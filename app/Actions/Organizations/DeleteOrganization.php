<?php

namespace App\Actions\Organizations;

use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\UserOrganization;
use App\Retention\OrganizationEnding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteOrganization
{
    /** Löscht (soft) den Kunden und entzieht allen Benutzern die Zuordnung. Spätere Module ergänzen hier ihre Sperrbedingungen (z. B. vorhandene Geräte). */
    public function handle(Organization $organization): void
    {
        if ($organization->type === OrganizationType::OwnOperation) {
            throw ValidationException::withMessages(['organization' => __('organizations.cannot_delete_own')]);
        }
        $blockers = app(OrganizationEnding::class)->blockers($organization);
        if ($blockers !== []) {
            throw ValidationException::withMessages(['organization' => __('retention.blocked')]);
        }
        DB::transaction(function () use ($organization) {
            UserOrganization::query()->where('organization_id', $organization->id)->delete();
            $organization->delete();
        });
    }
}
