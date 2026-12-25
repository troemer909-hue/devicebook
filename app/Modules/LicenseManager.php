<?php

namespace App\Modules;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\License;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vergabe und Verlängerung von Lizenzen durch die Plattformverwaltung. Schreibt im Kontext des
 * betroffenen Mandanten, aber nur Verwaltungsdaten (Paket, Laufzeit, Module); der Aufrufer prüft platform.manage_tenants.
 */
class LicenseManager
{
    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly ModuleManager $modules,
    ) {}

    /**
     * @param  string[]|null  $features  ausdrückliche Modulliste; sonst aus dem Paket
     */
    public function assign(?User $actor, Tenant $tenant, string $plan, ?CarbonInterface $startsAt = null, ?CarbonInterface $expiresAt = null, ?array $features = null): License
    {
        $plans = (array) config('licenses.plans');
        if (! isset($plans[$plan])) {
            throw ValidationException::withMessages(['plan' => __('licenses.unknown_plan')]);
        }
        $features = $this->validatedFeatures($features ?? $this->featuresOfPlan($plan));
        $startsAt ??= now();
        if ($expiresAt !== null && $expiresAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages(['expires_at' => __('licenses.expiry_before_start')]);
        }

        $license = $this->context->runForTenant($tenant->id, function () use ($tenant, $plan, $startsAt, $expiresAt, $features) {
            return DB::transaction(function () use ($tenant, $plan, $startsAt, $expiresAt, $features) {
                $license = License::query()->first() ?? new License(['tenant_id' => $tenant->id]);
                $license->fill(['plan' => $plan, 'starts_at' => $startsAt, 'expires_at' => $expiresAt])->save();
                $license->features()->delete();
                foreach ($features as $feature) {
                    $license->features()->create(['feature' => $feature]);
                }

                return $license->load('features');
            });
        });
        $this->modules->forget($tenant->id);
        $this->audit->record(AuditEventType::LicenseAssigned, $tenant, [
            'plan' => $plan, 'features' => $features, 'starts_at' => $startsAt->toIso8601String(), 'expires_at' => $expiresAt?->toIso8601String(),
        ], $actor, $tenant->id);

        return $license;
    }

    /** Verlängert die Laufzeit (null = unbefristet). Module bleiben so aktiviert, wie sie waren. */
    public function renew(?User $actor, Tenant $tenant, ?CarbonInterface $expiresAt): License
    {
        $license = $this->context->runForTenant($tenant->id, function () use ($expiresAt) {
            $license = License::query()->first() ?? throw ValidationException::withMessages(['license' => __('licenses.none')]);
            if ($expiresAt !== null && $expiresAt->lessThanOrEqualTo($license->starts_at)) {
                throw ValidationException::withMessages(['expires_at' => __('licenses.expiry_before_start')]);
            }
            $license->update(['expires_at' => $expiresAt]);

            return $license;
        });
        $this->modules->forget($tenant->id);
        $this->audit->record(AuditEventType::LicenseRenewed, $tenant, ['expires_at' => $expiresAt?->toIso8601String()], $actor, $tenant->id);

        return $license;
    }

    /** @return string[] */
    private function featuresOfPlan(string $plan): array
    {
        $modules = (array) config("licenses.plans.$plan.modules");
        if (in_array('*', $modules, true)) {
            return array_keys(array_filter($this->registry->all(), fn (ModuleInfo $m) => ! $m->core));
        }

        return $modules;
    }

    /**
     * @param  string[]  $features
     * @return string[]
     */
    private function validatedFeatures(array $features): array
    {
        $features = array_values(array_unique($features));
        foreach ($features as $feature) {
            if (! $this->registry->has($feature) || $this->registry->get($feature)->core) {
                throw ValidationException::withMessages(['features' => __('licenses.unknown_feature', ['feature' => $feature])]);
            }
        }
        sort($features);

        return $features;
    }
}
