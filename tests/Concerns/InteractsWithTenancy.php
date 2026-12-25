<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Tenancy\TenantContext;

trait InteractsWithTenancy
{
    protected function context(): TenantContext
    {
        return app(TenantContext::class);
    }

    /** Setzt den Kontext auf einen Mandanten (und optional erlaubte Organisationen). */
    protected function actingInTenant(Tenant|string $tenant, ?array $organizationIds = null): void
    {
        $this->context()->leaveSystem();
        $this->context()->set($tenant instanceof Tenant ? $tenant->id : $tenant, $organizationIds);
    }

    /** Systemkontext für Testdaten-Aufbau. */
    protected function actingAsSystem(): void
    {
        $this->context()->clear();
        $this->context()->enterSystem('test');
    }
}
