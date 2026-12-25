<?php

namespace App\Http\Middleware;

use App\Modules\ModuleManager;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routen eines optionalen Moduls: `module:devices`. Ist das Modul für den Mandanten nicht wirksam
 * (nicht aktiviert, nicht lizenziert, Betriebsart), antwortet die Route mit 404, als gäbe es sie nicht.
 */
class EnsureModuleEnabled
{
    public function __construct(private readonly ModuleManager $modules, private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! $this->context->hasTenant() || ! $this->modules->isEnabled($this->context->tenantId(), $module)) {
            abort(404);
        }

        return $next($request);
    }
}
