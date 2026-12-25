<?php

namespace App\Authorization;

use App\Enums\SystemRole;
use App\Models\Permission;
use App\Models\Role;
use App\Tenancy\TenantContext;

/** Spiegelt Katalog und Standardrollen aus dem Code in die Datenbank (idempotent). */
class PermissionSync
{
    public function __construct(private readonly PermissionRegistry $registry, private readonly TenantContext $context) {}

    /** @return array{permissions: int, roles: int, pruned: int} */
    public function handle(bool $prune = false): array
    {
        return $this->context->runAsSystem('permissions:sync', function () use ($prune) {
            foreach ($this->registry->keys() as $key) {
                Permission::query()->firstOrCreate(['key' => $key], ['module' => $this->registry->moduleOf($key)]);
            }
            $pruned = 0;
            if ($prune) {
                $pruned = Permission::query()->whereNotIn('key', $this->registry->keys())->delete();
            }

            foreach (SystemRole::cases() as $case) {
                $role = Role::query()->firstOrCreate(['key' => $case->value], ['is_system' => true, 'tenant_id' => null]);
                // Standardrollen spiegeln den Code exakt (sie sind schreibgeschützt)
                $role->permissions()->sync($this->registry->defaultsFor($case));
                $role->forceFill(['requires_mfa' => in_array($case->value, (array) config('security.mfa.required_roles'), true)])->save();
            }

            return ['permissions' => count($this->registry->keys()), 'roles' => count(SystemRole::cases()), 'pruned' => $pruned];
        });
    }
}
