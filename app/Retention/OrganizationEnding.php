<?php

namespace App\Retention;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\OrganizationType;
use App\Enums\UserStatus;
use App\Models\Device;
use App\Models\DocumentVersion;
use App\Models\ErasureLog;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\UserMfa;
use App\Models\UserOrganization;
use App\Models\UserRole;
use App\Models\UserSession;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Tenancy\RowEraser;
use App\Warranty\WarrantyManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Vertragsende und Löschung eines Kunden (DB-101, Konzept 17.5): Auslaufphase mit Lese- und Exportzugriff (Schreiben gesperrt),
 * Sperrvermerk bei laufenden Fristen, Löschung nie automatisch, nur nach Ablauf der Frist und mit Bestätigung des Namens. Nachweis ohne Inhalte im `erasure_log`.
 */
class OrganizationEnding
{
    public function __construct(private readonly AuditLogger $audit, private readonly WarrantyManager $warranties) {}

    public function begin(User $actor, Organization $organization, ?int $graceDays): Organization
    {
        $this->guard($organization);
        $cfg = (array) config('retention.grace_days');
        $days = $graceDays ?? (int) $cfg['default'];
        if ($days < (int) $cfg['min'] || $days > (int) $cfg['max']) {
            throw ValidationException::withMessages(['grace_days' => __('retention.grace_range', ['min' => $cfg['min'], 'max' => $cfg['max']])]);
        }
        if ($organization->ended_at !== null) {
            throw ValidationException::withMessages(['organization' => __('retention.already_ending')]);
        }
        $organization->forceFill(['ended_at' => now(), 'erase_after' => now()->addDays($days)])->save();
        $this->audit->record(AuditEventType::OrganizationEnding, $organization, ['grace_days' => $days], $actor);

        return $organization->refresh();
    }

    public function cancel(User $actor, Organization $organization): Organization
    {
        if ($organization->ended_at === null) {
            return $organization; // nichts zurückzunehmen
        }
        $organization->forceFill(['ended_at' => null, 'erase_after' => null])->save();
        $this->audit->record(AuditEventType::OrganizationEndingCancelled, $organization, [], $actor);

        return $organization->refresh();
    }

    /**
     * Sperrvermerke: was die Löschung verhindert (Anzahl je Grund). Leer = löschbar.
     *
     * @return array<string, int>
     */
    public function blockers(Organization $organization): array
    {
        $open = ServiceRequest::query()->where('organization_id', $organization->id)->whereNotIn('status', ['completed', 'cancelled'])->count();
        $claims = WarrantyClaim::query()->where('organization_id', $organization->id)->whereIn('status', ['open', 'accepted'])->count();
        $running = Warranty::query()->where('organization_id', $organization->id)->get()
            ->filter(fn (Warranty $w) => $this->warranties->status($w)['status'] !== 'overdue')->count();
        $devices = Device::query()->where('organization_id', $organization->id)->whereNull('decommissioned_on')->count();

        return array_filter(['open_service_requests' => $open, 'open_warranty_claims' => $claims, 'running_warranties' => $running, 'active_devices' => $devices]);
    }

    /** @return array{summary: array<string, int>} */
    public function erase(User $actor, Organization $organization, string $confirmName): array
    {
        $this->guard($organization);
        if ($actor->contextOrganizationIds() !== null) {
            throw ValidationException::withMessages(['organization' => __('retention.needs_all_customers')]);
        }
        if ($organization->ended_at === null || $organization->erase_after === null) {
            throw ValidationException::withMessages(['organization' => __('retention.not_ending')]);
        }
        if ($organization->erase_after->isFuture()) {
            throw ValidationException::withMessages(['organization' => __('retention.grace_running', ['date' => $organization->erase_after->toDateString()])]);
        }
        if (trim($confirmName) !== $organization->name) {
            throw ValidationException::withMessages(['confirm_name' => __('retention.confirm_mismatch')]);
        }
        if ($this->blockers($organization) !== []) {
            throw ValidationException::withMessages(['organization' => __('retention.blocked')]);
        }

        $name = $organization->name;
        $tenantId = $organization->tenant_id;
        $id = $organization->id;
        $assigned = UserOrganization::query()->where('organization_id', $id)->pluck('user_id')->all();

        $files = [];
        $summary = DB::transaction(function () use ($id, $assigned, &$files) {
            $eraser = new RowEraser([function (string $table, array $ids) use (&$files) {
                if ($table === 'document_versions') {
                    foreach (DocumentVersion::query()->whereIn('id', $ids)->whereNotNull('storage_path')->pluck('storage_path') as $path) {
                        $files[] = $path;
                    }
                }
            }]);
            $counts = $eraser->eraseWhere('organizations', 'id', [$id]);
            $counts['users_anonymized'] = $this->anonymizeOrphans($assigned);

            return $counts;
        });
        foreach ($files as $path) {
            Storage::disk('local')->delete($path); // erst nach erfolgreicher Transaktion
        }

        ErasureLog::query()->create(['tenant_id' => $tenantId, 'subject_type' => 'organization', 'subject_id' => $id, 'subject_name' => $name, 'summary' => $summary, 'performed_by_name' => $actor->name, 'performed_at' => now()]);
        $this->audit->record(AuditEventType::OrganizationErased, null, ['organization_id' => $id, 'rows' => array_sum($summary)], $actor, $tenantId);

        return ['summary' => $summary];
    }

    private function guard(Organization $organization): void
    {
        if ($organization->type === OrganizationType::OwnOperation) {
            throw ValidationException::withMessages(['organization' => __('organizations.cannot_delete_own')]);
        }
    }

    /**
     * Benutzer, die nur diesem Kunden zugeordnet waren, werden unkenntlich gemacht und gesperrt (Namen stehen in Protokollen anderer Kunden nicht).
     *
     * @param  list<string>  $userIds
     */
    private function anonymizeOrphans(array $userIds): int
    {
        $n = 0;
        foreach (User::query()->whereIn('id', $userIds)->get() as $user) {
            if (UserOrganization::query()->where('user_id', $user->id)->exists()) {
                continue; // weiterhin anderen Kunden zugeordnet
            }
            if ($user->organization_scope->value !== 'assigned') {
                continue; // Zugriff auf alle Kunden: gehört zum Servicepersonal, nicht zum Kunden
            }
            $user->forceFill(['name' => __('retention.deleted_user'), 'email' => 'erased-'.Str::lower((string) Str::ulid()).'@erased.invalid', 'password' => Hash::make(Str::random(48)), 'status' => UserStatus::Disabled])->save();
            UserRole::query()->where('user_id', $user->id)->delete();
            UserSession::query()->where('user_id', $user->id)->delete();
            UserMfa::query()->where('user_id', $user->id)->delete();
            $n++;
        }

        return $n;
    }
}
