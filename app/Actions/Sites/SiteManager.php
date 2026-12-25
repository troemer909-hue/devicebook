<?php

namespace App\Actions\Sites;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\OrganizationScope;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Site;
use App\Models\SiteRoom;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Standorte, Räume, Abteilungen und verantwortliche Personen. Der Zugriff läuft über die Basisschicht (Mandant, Kunde). */
class SiteManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Site
    {
        // Abfrage läuft über die Basisschicht: nur Kunden des eigenen Mandanten und der eigenen Zuordnung
        $organization = Organization::query()->find($data['organization_id'])
            ?? throw ValidationException::withMessages(['organization_id' => __('sites.organization_unknown')]);
        $this->assertCodeFree($organization->id, $data['code'] ?? null);

        return Site::query()->create([...$data, 'tenant_id' => $organization->tenant_id, 'organization_id' => $organization->id])->refresh();
    }

    /** @param  array<string, mixed>  $data */
    public function update(Site $site, array $data): Site
    {
        if (array_key_exists('code', $data)) {
            $this->assertCodeFree($site->organization_id, $data['code'], $site->id);
        }
        $site->update($data);

        return $site;
    }

    /** Löscht den Standort samt Räumen und Abteilungen (weich). Spätere Module ergänzen Sperren, etwa vorhandene Geräte. */
    public function delete(Site $site): void
    {
        DB::transaction(function () use ($site) {
            $site->rooms()->delete();
            $site->departments()->delete();
            $site->delete();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function addChild(Site $site, string $class, array $data): Model
    {
        /** @var class-string<SiteRoom|Department> $class */
        return $class::query()->create([...$data, 'tenant_id' => $site->tenant_id, 'organization_id' => $site->organization_id, 'site_id' => $site->id])->refresh();
    }

    /**
     * Setzt die verantwortlichen Personen. Nur Benutzer des Mandanten, die Zugriff auf den Kunden des Standorts haben
     * (alle Kunden oder diesem Kunden zugewiesen).
     *
     * @param  string[]  $userIds
     */
    public function setResponsibles(User $actor, Site $site, array $userIds): Site
    {
        $userIds = array_values(array_unique($userIds));
        $users = User::query()->whereIn('id', $userIds)->get();
        $allowedIds = UserOrganization::query()->where('organization_id', $site->organization_id)->pluck('user_id')->all();
        $valid = $users->every(fn (User $u) => $u->organization_scope === OrganizationScope::All || in_array($u->id, $allowedIds, true));
        if ($users->count() !== count($userIds) || ! $valid) {
            throw ValidationException::withMessages(['user_ids' => __('sites.user_not_assignable')]);
        }
        $old = $site->responsibles()->pluck('users.id')->sort()->values()->all();
        $site->responsibles()->sync($userIds);
        $new = collect($userIds)->sort()->values()->all();
        if ($old !== $new) {
            $this->audit->record(AuditEventType::SiteResponsiblesChanged, $site, ['old' => $old, 'new' => $new], $actor);
        }

        return $site;
    }

    private function assertCodeFree(string $organizationId, ?string $code, ?string $exceptId = null): void
    {
        if ($code === null || $code === '') {
            return;
        }
        $taken = Site::query()->where('organization_id', $organizationId)->where('code', $code)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['code' => __('sites.code_taken')]);
        }
    }
}
