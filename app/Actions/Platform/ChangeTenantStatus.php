<?php

namespace App\Actions\Platform;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserSession;
use App\Tenancy\TenantContext;

/** Sperren und Entsperren eines Mandanten. Beim Sperren enden alle Sitzungen seiner Benutzer. */
class ChangeTenantStatus
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function suspend(?User $actor, Tenant $tenant): Tenant
    {
        if ($tenant->status === TenantStatus::Suspended) {
            return $tenant;
        }
        $tenant->update(['status' => TenantStatus::Suspended]);
        $userIds = $this->context->runForTenant($tenant->id, fn () => User::query()->pluck('id')->all());
        UserSession::query()->whereIn('user_id', $userIds)->delete();
        $this->audit->record(AuditEventType::TenantSuspended, $tenant, ['sessions_ended' => true], $actor, $tenant->id);

        return $tenant;
    }

    public function activate(?User $actor, Tenant $tenant): Tenant
    {
        if ($tenant->status === TenantStatus::Active) {
            return $tenant;
        }
        $tenant->update(['status' => TenantStatus::Active]);
        $this->audit->record(AuditEventType::TenantActivated, $tenant, [], $actor, $tenant->id);

        return $tenant;
    }
}
