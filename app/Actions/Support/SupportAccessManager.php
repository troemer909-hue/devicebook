<?php

namespace App\Actions\Support;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\SupportAccessStatus;
use App\Enums\UserStatus;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Notifications\SupportAccessRequested;
use App\Tenancy\SupportAccessContext;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Support-Zugriff (DB-026): Die Plattformverwaltung fragt an, der Mandantenadministrator gibt zeitlich begrenzt frei,
 * der Plattformadministrator betritt die Freigabe. Während des Zugriffs gilt nur das Leserecht, jede Anfrage wird im
 * Protokoll des Mandanten vermerkt (SetTenantContext). Alle Zustandswechsel sind protokolliert.
 */
class SupportAccessManager
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit, private readonly SupportAccessContext $supportContext) {}

    /** @return Collection<int, SupportAccessGrant> */
    public function listForTenant(Tenant $tenant): Collection
    {
        return $this->context->runForTenant($tenant->id, fn () => SupportAccessGrant::query()->latest('requested_at')->get());
    }

    public function request(User $actor, Tenant $tenant, string $reason, ?string $ticket, int $minutes): SupportAccessGrant
    {
        if ($tenant->status->value !== 'active') {
            throw ValidationException::withMessages(['tenant' => __('support.tenant_inactive')]);
        }

        return $this->context->runForTenant($tenant->id, function () use ($actor, $tenant, $reason, $ticket, $minutes) {
            if ($minutes > $this->maxMinutes()) {
                throw ValidationException::withMessages(['duration_minutes' => __('support.duration_too_long', ['max' => $this->maxMinutes()])]);
            }
            $open = SupportAccessGrant::query()->where('requested_by_user_id', $actor->id)
                ->whereIn('status', [SupportAccessStatus::Requested->value, SupportAccessStatus::Approved->value])->get()
                ->contains(fn (SupportAccessGrant $g) => $g->status === SupportAccessStatus::Requested || $g->isActive());
            if ($open) {
                throw ValidationException::withMessages(['reason' => __('support.already_open')]);
            }

            $grant = SupportAccessGrant::query()->create([
                'requested_by_user_id' => $actor->id,
                'requested_by_name' => $actor->name,
                'reason' => trim($reason),
                'ticket' => $ticket !== null && trim($ticket) !== '' ? trim($ticket) : null,
                'status' => SupportAccessStatus::Requested,
                'duration_minutes' => $minutes,
                'requested_at' => now(),
            ]);
            $this->audit->record(AuditEventType::SupportRequested, $grant, ['minutes' => $minutes, 'ticket' => $grant->ticket], $actor, $tenant->id);
            $this->notifyApprovers($grant);

            return $grant;
        });
    }

    public function approve(User $actor, SupportAccessGrant $grant, ?int $minutes = null): SupportAccessGrant
    {
        $this->assertOpen($grant);
        $minutes ??= $grant->duration_minutes;
        if ($minutes < 1 || $minutes > min($grant->duration_minutes, $this->maxMinutes())) {
            throw ValidationException::withMessages(['duration_minutes' => __('support.duration_too_long', ['max' => min($grant->duration_minutes, $this->maxMinutes())])]);
        }
        $grant->update(['status' => SupportAccessStatus::Approved, 'decided_by_user_id' => $actor->id, 'decided_at' => now(), 'expires_at' => now()->addMinutes($minutes)]);
        $this->audit->record(AuditEventType::SupportApproved, $grant, ['minutes' => $minutes, 'until' => $grant->expires_at->toIso8601String()], $actor);

        return $grant;
    }

    public function deny(User $actor, SupportAccessGrant $grant): SupportAccessGrant
    {
        $this->assertOpen($grant);
        $grant->update(['status' => SupportAccessStatus::Denied, 'decided_by_user_id' => $actor->id, 'decided_at' => now(), 'ended_at' => now()]);
        $this->audit->record(AuditEventType::SupportDenied, $grant, [], $actor);

        return $grant;
    }

    /** Zieht eine offene Anfrage zurück oder beendet eine laufende Freigabe sofort; eingetretene Plattformadministratoren verlieren den Zugriff. */
    public function revoke(User $actor, SupportAccessGrant $grant): SupportAccessGrant
    {
        if (! ($grant->status === SupportAccessStatus::Requested || $grant->isActive())) {
            throw ValidationException::withMessages(['grant' => __('support.not_open')]);
        }
        $grant->update(['status' => SupportAccessStatus::Revoked, 'decided_by_user_id' => $actor->id, 'decided_at' => now(), 'ended_at' => now()]);
        $this->releaseUsers($grant);
        $this->audit->record(AuditEventType::SupportRevoked, $grant, [], $actor);

        return $grant;
    }

    /** Plattformadministrator betritt eine freigegebene Anfrage, die er selbst gestellt hat. */
    public function enter(User $actor, string $tenantId, string $grantId): SupportAccessGrant
    {
        return $this->context->runForTenant($tenantId, function () use ($actor, $tenantId, $grantId) {
            $grant = SupportAccessGrant::query()->whereKey($grantId)->where('requested_by_user_id', $actor->id)->first();
            if ($grant === null || ! $grant->isActive()) {
                throw ValidationException::withMessages(['grant_id' => __('support.not_available')]);
            }
            $this->setEntered($actor, $grant->id);
            $this->audit->record(AuditEventType::SupportEntered, $grant, ['until' => $grant->expires_at->toIso8601String()], $actor, $tenantId);

            return $grant;
        });
    }

    public function leave(User $actor): void
    {
        $grantId = $actor->active_support_grant_id;
        $this->setEntered($actor, null);
        $this->supportContext->clear();
        $actor->forgetPermissionCache();
        if ($grantId !== null) {
            $tenantId = $this->context->runAsSystem('support.leave', fn () => SupportAccessGrant::query()->whereKey($grantId)->value('tenant_id'));
            if ($tenantId !== null) {
                $this->audit->record(AuditEventType::SupportLeft, null, ['grant' => $grantId], $actor, $tenantId);
            }
        }
    }

    /** Beendet abgelaufene Freigaben und alte unbeantwortete Anfragen; läuft jede Minute (support:expire) und bei Bedarf in der Middleware. */
    public function expireDue(): int
    {
        return $this->context->runAsSystem('support.expire', function () {
            $count = 0;
            $ttl = now()->subDays((int) config('security.support_request_ttl_days', 7));
            $due = SupportAccessGrant::query()->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', SupportAccessStatus::Approved->value)->where('expires_at', '<=', now()))
                ->orWhere(fn ($q) => $q->where('status', SupportAccessStatus::Requested->value)->where('requested_at', '<=', $ttl)))->get();
            foreach ($due as $grant) {
                $grant->update(['status' => SupportAccessStatus::Expired, 'ended_at' => now()]);
                $this->releaseUsers($grant);
                $this->audit->record(AuditEventType::SupportExpired, $grant, [], null, $grant->tenant_id);
                $count++;
            }

            return $count;
        });
    }

    private function assertOpen(SupportAccessGrant $grant): void
    {
        if ($grant->status !== SupportAccessStatus::Requested) {
            throw ValidationException::withMessages(['grant' => __('support.not_open')]);
        }
    }

    private function maxMinutes(): int
    {
        return (int) (TenantSetting::query()->where('key', 'support.max_duration_minutes')->value('value') ?? config('tenant.defaults')['support.max_duration_minutes'] ?? 480);
    }

    private function setEntered(User $actor, ?string $grantId): void
    {
        $this->context->runAsSystem('support.enter', fn () => User::query()->whereKey($actor->id)->update(['active_support_grant_id' => $grantId]));
        $actor->forceFill(['active_support_grant_id' => $grantId])->syncOriginal();
    }

    private function releaseUsers(SupportAccessGrant $grant): void
    {
        $this->context->runAsSystem('support.release', fn () => User::query()->where('active_support_grant_id', $grant->id)->update(['active_support_grant_id' => null]));
    }

    private function notifyApprovers(SupportAccessGrant $grant): void
    {
        User::query()->where('status', UserStatus::Active->value)->get()
            ->filter(fn (User $u) => $u->hasPermission('support.grant'))
            ->each(fn (User $u) => $u->notify((new SupportAccessRequested($grant->reason, $grant->ticket, $grant->duration_minutes))->locale($u->locale->value)));
    }
}
