<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;

/**
 * Für jede Tabelle mit Spalte tenant_id. Siehe docs/entwicklung/mandantentrennung.md.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model) {
            $ctx = app(TenantContext::class);
            if ($ctx->isSystem()) {
                return;
            }
            if (empty($model->tenant_id)) {
                $model->tenant_id = $ctx->tenantId();
            } elseif ($model->tenant_id !== $ctx->tenantId()) {
                throw new TenantViolation('Fremder Mandant beim Anlegen.');
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('tenant_id') && ! app(TenantContext::class)->isSystem()) {
                throw new TenantViolation('tenant_id darf nicht geändert werden.');
            }
        });
    }

    public function newEloquentBuilder($query): Builder
    {
        return new TenantAwareBuilder($query);
    }
}
