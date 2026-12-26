<?php

namespace App\Http\Middleware;

use App\Actions\Support\SupportAccessManager;
use App\Actions\Users\TemporaryAccessManager;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\SupportAccessContext;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Leitet nach der Anmeldung den Mandantenkontext aus dem Benutzer ab (ADR 0002). */
class SetTenantContext
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SupportAccessContext $supportContext,
        private readonly SupportAccessManager $support,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && $user->tenant_id !== null) {
            // Ein gesperrter Mandant ist auch für bestehende Sitzungen gesperrt
            if ($user->tenant?->status !== TenantStatus::Active) {
                abort(403, __('tenants.suspended'));
            }
            // Gesperrte Benutzer verlieren auch bestehende Sitzungen
            if ($user->status === UserStatus::Disabled) {
                abort(403, __('users.disabled'));
            }
            $this->context->set($user->tenant_id, $user->contextOrganizationIds());
            // Zeitlich begrenzter Zugang (DB-099): abgelaufen oder widerrufen endet sofort, auch ohne Job
            if (! app(TemporaryAccessManager::class)->validFor($user)) {
                abort(403, __('users.temporary_ended'));
            }
        } elseif ($user !== null && $user->is_platform_admin && $user->active_support_grant_id !== null) {
            return $this->handleSupportAccess($request, $next, $user);
        } else {
            // Plattformadministration oder anonym: kein Mandantenkontext → mandantengebundene Daten bleiben gesperrt
            $this->context->clear();
        }

        return $next($request);
    }

    /**
     * Plattformadministrator mit betretener Support-Freigabe: Mandantenkontext nur, solange die Freigabe gilt.
     * Nur lesende Anfragen; jede Anfrage steht im Protokoll des Mandanten.
     */
    private function handleSupportAccess(Request $request, Closure $next, User $user): Response
    {
        $grant = $this->context->runAsSystem('support.lookup', fn () => SupportAccessGrant::query()->find($user->active_support_grant_id));
        $tenant = $grant === null ? null : $this->context->runAsSystem('support.lookup', fn () => Tenant::query()->find($grant->tenant_id));
        if ($grant === null || ! $grant->isActive() || $grant->requested_by_user_id !== $user->id || $tenant?->status !== TenantStatus::Active) {
            // Freigabe abgelaufen, widerrufen oder Mandant gesperrt: Zugriff endet, die Anfrage läuft als reine Plattformanfrage weiter
            $this->support->expireDue();
            $this->context->runAsSystem('support.release', fn () => User::query()->whereKey($user->id)->update(['active_support_grant_id' => null]));
            $user->forceFill(['active_support_grant_id' => null])->syncOriginal();
            $this->context->clear();

            return $next($request);
        }
        $blocked = ! $request->isMethodSafe() && ! $request->is('api/v1/platform/support-access/leave');
        // Auch abgewiesene Schreibversuche stehen im Protokoll des Mandanten
        $this->audit->record(AuditEventType::SupportUsed, $grant, ['method' => $request->method(), 'path' => '/'.$request->path(), 'blocked' => $blocked], $user, $grant->tenant_id);
        if ($blocked) {
            abort(403, __('support.read_only'));
        }
        $this->supportContext->activate($user, $grant);
        $this->context->set($grant->tenant_id, null);
        $user->forgetPermissionCache();

        return $next($request);
    }
}
