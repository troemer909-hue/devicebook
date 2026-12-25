<?php

namespace App\Audit;

use App\Models\UserOrganization;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Mandant (und bei Kundenbenutzern Organisation) aus dem Kontext. Plattformeinträge (tenant_id null)
 * sieht nur der Systemkontext. Ohne Kontext: nichts (fail-closed).
 *
 * Beschränkte Betrachter (zugewiesene Kunden) sehen Einträge ihrer Organisationen sowie Einträge von
 * Benutzern, die ausschließlich in ihren Organisationen arbeiten (z. B. deren Anmeldungen).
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

        $orgIds = $ctx->organizationIds();
        if ($orgIds === null) {
            return;
        }
        $inside = UserOrganization::query()->whereIn('organization_id', $orgIds)->select('user_id');
        $outside = UserOrganization::query()->whereNotIn('organization_id', $orgIds)->select('user_id');
        $builder->where(function (Builder $q) use ($model, $orgIds, $inside, $outside) {
            $q->whereIn($model->qualifyColumn('organization_id'), $orgIds)
                ->orWhere(fn (Builder $u) => $u->whereIn($model->qualifyColumn('user_id'), $inside)->whereNotIn($model->qualifyColumn('user_id'), $outside));
        });
    }
}
