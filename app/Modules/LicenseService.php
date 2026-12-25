<?php

namespace App\Modules;

use App\Models\License;
use App\Tenancy\TenantContext;

/** Liest die Lizenz eines Mandanten (je Anfrage zwischengespeichert). */
class LicenseService
{
    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(private readonly TenantContext $context, private readonly ModuleRegistry $registry) {}

    /** @return array{valid: bool, features: string[], plan: ?string, expires_at: ?string} */
    public function state(string $tenantId): array
    {
        $row = $this->cache[$tenantId] ??= $this->context->runForTenant($tenantId, function () {
            $license = License::query()->with('features')->first();

            return [
                'starts_at' => $license?->starts_at,
                'expires_at' => $license?->expires_at,
                'features' => $license?->features->pluck('feature')->all() ?? [],
                'plan' => $license?->plan,
                'exists' => $license !== null,
            ];
        });

        // Gültigkeit wird bei jedem Aufruf gegen die aktuelle Zeit geprüft (auch bei langlebigen Prozessen)
        return [
            'valid' => $row['exists'] && $row['starts_at']->isPast() && ($row['expires_at'] === null || $row['expires_at']->isFuture()),
            'features' => $row['features'],
            'plan' => $row['plan'],
            'expires_at' => $row['expires_at']?->toIso8601String(),
        ];
    }

    /** Kernmodule sind immer enthalten; optionale Module nur mit gültiger Lizenz und passendem Eintrag. */
    public function covers(string $tenantId, string $module): bool
    {
        if (! $this->registry->has($module) || $this->registry->get($module)->core) {
            return $this->registry->has($module);
        }
        $state = $this->state($tenantId);

        return $state['valid'] && in_array($module, $state['features'], true);
    }

    public function forget(string $tenantId): void
    {
        unset($this->cache[$tenantId]);
    }
}
