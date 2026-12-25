<?php

namespace App\Audit;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Mandant (und bei Kundenbenutzern Organisation) aus dem Kontext. Plattformeinträge (tenant_id null)
 * sieht nur der Systemkontext. Ohne Kontext: nichts (fail-closed).
 */
class AuditScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $ctx = app(TenantContext::class);
        if ($ctx->isSystem()) {
            return;
        }
        if (! $ctx->hasTenant()) {
            $builder->whereRaw('1 = 0');

            return;
        }
        $builder->where($model->qualifyColumn('tenant_id'), $ctx->tenantId());
        if ($ctx->organizationIds() !== null) {
            $builder->whereIn($model->qualifyColumn('organization_id'), $ctx->organizationIds());
        }
    }
}
