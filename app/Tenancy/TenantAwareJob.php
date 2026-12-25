<?php

namespace App\Tenancy;

use Closure;

/**
 * Für Queue-Jobs: captureTenant() beim Absenden aufrufen; die Job-Middleware stellt den Kontext
 * beim Ausführen wieder her und räumt danach auf. Ohne erfassten Kontext scheitert der Job beim
 * ersten Datenzugriff (MissingTenantContext), statt Daten zu lesen.
 */
trait TenantAwareJob
{
    public array $tenantSnapshot = [];

    public function captureTenant(): static
    {
        $this->tenantSnapshot = app(TenantContext::class)->snapshot();

        return $this;
    }

    public function middleware(): array
    {
        return [function ($job, Closure $next) {
            $ctx = app(TenantContext::class);
            $before = $ctx->snapshot();
            $ctx->restore($this->tenantSnapshot ?: ['tenant' => null, 'orgs' => null]);
            try {
                return $next($job);
            } finally {
                $ctx->restore($before);
            }
        }];
    }
}
