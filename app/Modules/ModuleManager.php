<?php

namespace App\Modules;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\OperatingMode;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * Aktivierung optionaler Module je Mandant. Ein Modul ist wirksam, wenn es aktiviert ist, die Lizenz es
 * abdeckt (und gültig ist), die Betriebsart es erlaubt und alle Abhängigkeiten wirksam sind.
 */
class ModuleManager
{
    /** @var array<string, array<string, true>> */
    private array $enabledRows = [];

    /** @var array<string, OperatingMode> */
    private array $modes = [];

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly LicenseService $licenses,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function isEnabled(string $tenantId, string $module): bool
    {
        if (! $this->registry->has($module)) {
            return false;
        }
        $info = $this->registry->get($module);
        if ($info->core) {
            return true;
        }
        if (! $this->licenses->covers($tenantId, $module) || ! $this->modeAllows($tenantId, $info)) {
            return false;
        }
        if (! isset($this->rows($tenantId)[$module])) {
            return false;
        }
        foreach ($info->dependencies as $dependency) {
            if (! $this->isEnabled($tenantId, $dependency)) {
                return false;
            }
        }

        return true;
    }

    /** @return string[] Namen aller wirksamen Module (Kern und optionale). */
    public function enabledModules(string $tenantId): array
    {
        return array_values(array_filter(array_keys($this->registry->all()), fn (string $m) => $this->isEnabled($tenantId, $m)));
    }

    /** Ist die Berechtigung (z. B. "devices.view") für den Mandanten wirksam? Berechtigungen ohne Modul bleiben gültig. */
    public function permissionActive(string $tenantId, string $key): bool
    {
        $module = $this->registry->moduleOfPermission($key);

        return $module === null || $this->isEnabled($tenantId, $module);
    }

    /**
     * Übersicht für die Verwaltung.
     *
     * @return array<int, array<string, mixed>>
     */
    public function overview(string $tenantId): array
    {
        $out = [];
        foreach ($this->registry->all() as $info) {
            $reason = null;
            $missing = array_values(array_filter($info->dependencies, fn (string $d) => ! $this->isEnabled($tenantId, $d)));
            if (! $info->core) {
                if (! $this->modeAllows($tenantId, $info)) {
                    $reason = 'service_only';
                } elseif (! $this->licenses->covers($tenantId, $info->name)) {
                    $reason = 'not_licensed';
                } elseif ($missing !== []) {
                    $reason = 'missing_dependencies';
                }
            }
            $out[] = [
                'name' => $info->name,
                'label' => $this->label($info->name),
                'version' => $info->version,
                'core' => $info->core,
                'enabled' => $this->isEnabled($tenantId, $info->name),
                'available' => ! $info->core && $reason === null,
                'reason' => $reason,
                'dependencies' => $info->dependencies,
                'missing_dependencies' => $missing,
                'dependents' => $this->registry->dependentsOf($info->name),
                'events' => $info->events,
            ];
        }

        return $out;
    }

    public function enable(User $actor, string $module): void
    {
        $tenantId = $this->context->tenantId();
        $info = $this->knownOptional($module);
        if (! $this->modeAllows($tenantId, $info)) {
            $this->fail('modules.service_only');
        }
        if (! $this->licenses->covers($tenantId, $module)) {
            $this->fail('modules.not_licensed', ['module' => $this->label($module)]);
        }
        $missing = array_values(array_filter($info->dependencies, fn (string $d) => ! $this->isEnabled($tenantId, $d)));
        if ($missing !== []) {
            $this->fail('modules.missing_dependencies', ['modules' => implode(', ', array_map(fn ($m) => $this->label($m), $missing))]);
        }
        if (isset($this->rows($tenantId)[$module])) {
            return; // schon aktiv
        }
        TenantModule::query()->create(['tenant_id' => $tenantId, 'module' => $module, 'enabled_at' => now(), 'enabled_by' => $actor->getKey()]);
        $this->forget($tenantId);
        $this->audit->record(AuditEventType::ModuleEnabled, null, ['module' => $module, 'version' => $info->version], $actor);
    }

    public function disable(User $actor, string $module): void
    {
        $tenantId = $this->context->tenantId();
        $this->knownOptional($module);
        $active = array_values(array_filter($this->registry->dependentsOf($module), fn (string $d) => $this->isEnabled($tenantId, $d)));
        if ($active !== []) {
            $this->fail('modules.has_dependents', ['modules' => implode(', ', array_map(fn ($m) => $this->label($m), $active))]);
        }
        $removed = TenantModule::query()->where('module', $module)->delete();
        $this->forget($tenantId);
        if ($removed > 0) {
            $this->audit->record(AuditEventType::ModuleDisabled, null, ['module' => $module], $actor);
        }
    }

    public function forget(string $tenantId): void
    {
        unset($this->enabledRows[$tenantId], $this->modes[$tenantId]);
        $this->licenses->forget($tenantId);
    }

    public function label(string $module): string
    {
        $key = "modules.names.$module";

        return trans()->has($key) ? __($key) : $module;
    }

    private function knownOptional(string $module): ModuleInfo
    {
        if (! $this->registry->has($module)) {
            $this->fail('modules.unknown');
        }
        $info = $this->registry->get($module);
        if ($info->core) {
            $this->fail('modules.core');
        }

        return $info;
    }

    private function modeAllows(string $tenantId, ModuleInfo $info): bool
    {
        return ! $info->serviceOnly || $this->mode($tenantId) === OperatingMode::Service;
    }

    private function mode(string $tenantId): OperatingMode
    {
        return $this->modes[$tenantId] ??= (Tenant::query()->whereKey($tenantId)->first()?->operating_mode ?? OperatingMode::Service);
    }

    /** @return array<string, true> */
    private function rows(string $tenantId): array
    {
        return $this->enabledRows[$tenantId] ??= $this->context->runForTenant($tenantId, fn () => TenantModule::query()->pluck('module')->mapWithKeys(fn ($m) => [$m => true])->all());
    }

    /** @param  array<string, string>  $replace */
    private function fail(string $key, array $replace = []): never
    {
        throw ValidationException::withMessages(['module' => __($key, $replace)]);
    }
}
