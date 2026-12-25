<?php

namespace App\Tenancy;

/**
 * Für Tabellen mit Spalte organization_id (zusätzlich zu BelongsToTenant).
 * Begrenzt auf die dem Benutzer zugewiesenen Kundenorganisationen.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function ($model) {
            $ctx = app(TenantContext::class);
            $allowed = $ctx->organizationIds();
            if ($ctx->isSystem() || $allowed === null) {
                return;
            }
            if (! in_array($model->organization_id, $allowed, true)) {
                throw new TenantViolation('Organisation nicht zugewiesen.');
            }
        });
    }
}
