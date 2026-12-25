<?php

namespace App\Http\Resources;

use App\Auth\Mfa\MfaService;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\ModuleManager;
use App\Tenancy\SupportAccessContext;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale->value,
            'tenant' => $this->tenant_id ? ['id' => $this->tenant_id, 'name' => $this->tenant?->name, 'operating_mode' => $this->tenant?->operating_mode->value] : null,
            'modules' => $this->tenant_id ? app(ModuleManager::class)->enabledModules($this->tenant_id) : [],
            'organization_scope' => $this->organization_scope->value,
            'organization_ids' => $this->organization_scope->value === 'all' ? null : $this->assignedOrganizationIds(),
            'is_platform_admin' => $this->is_platform_admin,
            'mfa_enabled' => app(MfaService::class)->isEnabled($this->resource),
            'mfa_required' => $this->requiresMfa(),
            'permissions' => $this->permissionKeys(),
            'support_access' => $this->supportAccess(),
        ];
    }

    /** Nur für Plattformadministratoren im freigegebenen Support-Zugriff. */
    private function supportAccess(): ?array
    {
        $grant = app(SupportAccessContext::class)->activeFor($this->resource);
        if ($grant === null) {
            return null;
        }

        return [
            'grant_id' => $grant->id,
            'until' => $grant->expires_at->toIso8601String(),
            'reason' => $grant->reason,
            'tenant' => ['id' => $grant->tenant_id, 'name' => app(TenantContext::class)->runAsSystem('support.me', fn () => Tenant::query()->whereKey($grant->tenant_id)->value('name'))],
        ];
    }
}
