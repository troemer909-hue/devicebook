<?php

namespace App\Http\Middleware;

use App\Enums\TenantStatus;
use App\Models\User;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Leitet nach der Anmeldung den Mandantenkontext aus dem Benutzer ab (ADR 0002). */
class SetTenantContext
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && $user->tenant_id !== null) {
            // Ein gesperrter Mandant ist auch für bestehende Sitzungen gesperrt
            if ($user->tenant?->status !== TenantStatus::Active) {
                abort(403, __('tenants.suspended'));
            }
            $this->context->set($user->tenant_id, $user->contextOrganizationIds());
        } else {
            // Plattformadministration oder anonym: kein Mandantenkontext → mandantengebundene Daten bleiben gesperrt
            $this->context->clear();
        }

        return $next($request);
    }
}
