<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Für Tabellen, deren Zeilen entweder einem Mandanten gehören oder global (tenant_id = null) sind,
 * z. B. Standardrollen. Ohne Mandantenkontext sind nur die globalen Zeilen sichtbar (kein Fehler,
 * da sie nicht vertraulich sind). Globale Zeilen sind nur im Systemkontext veränderbar.
 */
trait BelongsToTenantOrGlobal
{
    public static function bootBelongsToTenantOrGlobal(): void
    {
        static::addGlobalScope(new class implements Scope
        {
            public function apply(Builder $builder, Model $model): void
            {
                $ctx = app(TenantContext::class);
                if ($ctx->isSystem()) {
                    return;
                }
                $col = $model->qualifyColumn('tenant_id');
                if ($ctx->hasTenant()) {
                    $builder->where(fn ($q) => $q->where($col, $ctx->tenantId())->orWhereNull($col));
                } else {
                    $builder->whereNull($col);
                }
            }
        });

        static::creating(function ($model) {
            $ctx = app(TenantContext::class);
            if ($ctx->isSystem()) {
                return;
            }
            if ($model->tenant_id === null) {
                $model->tenant_id = $ctx->tenantId(); // globale Zeilen nur im Systemkontext
            } elseif ($model->tenant_id !== $ctx->tenantId()) {
                throw new TenantViolation('Fremder Mandant beim Anlegen.');
            }
        });

        static::saving(function ($model) {
            $ctx = app(TenantContext::class);
            if ($ctx->isSystem()) {
                return;
            }
            if ($model->exists && $model->isDirty('tenant_id')) {
                throw new TenantViolation('tenant_id darf nicht geändert werden.');
            }
            if ($model->exists && $model->getOriginal('tenant_id') === null) {
                throw new TenantViolation('Globale Datensätze sind schreibgeschützt.');
            }
        });

        static::deleting(function ($model) {
            if ($model->tenant_id === null && ! app(TenantContext::class)->isSystem()) {
                throw new TenantViolation('Globale Datensätze sind schreibgeschützt.');
            }
        });
    }

    public function newEloquentBuilder($query): Builder
    {
        return new TenantAwareBuilder($query);
    }
}
