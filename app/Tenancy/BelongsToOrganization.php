<?php

namespace App\Tenancy;

use App\Retention\ReadOnlyGuard;
use Illuminate\Validation\ValidationException;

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
            // Auslaufphase eines Kunden: keine neuen Daten (DB-101)
            if (! $ctx->isSystem() && ReadOnlyGuard::ended($model->organization_id)) {
                throw ValidationException::withMessages(['organization' => __('retention.read_only')]);
            }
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
