<?php

namespace App\Actions\Roles;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Authorization\PermissionRegistry;
use App\Enums\SystemRole;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anlegen, Ändern und Zuweisen von Rollen innerhalb eines Mandanten.
 * Regel gegen Rechteausweitung: Man kann nur Berechtigungen vergeben, die man selbst besitzt.
 * Der Aufrufer prüft zusätzlich die Berechtigung roles.manage bzw. users.manage (Policy).
 */
class RoleManager
{
    public function __construct(private readonly PermissionRegistry $registry, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** @param  string[]  $permissionKeys */
    public function create(User $actor, string $name, array $permissionKeys, bool $requiresMfa = false): Role
    {
        $name = trim($name);
        $this->assertNameFree($name);
        $keys = $this->validatedKeys($actor, $permissionKeys);

        return DB::transaction(function () use ($name, $keys, $actor, $requiresMfa) {
            $role = Role::create(['name' => $name, 'is_system' => false, 'requires_mfa' => $requiresMfa]);
            $role->permissions()->sync($keys);
            $this->audit->record(AuditEventType::RoleCreated, $role, ['name' => $name, 'permissions' => $keys], $actor);

            return $role;
        });
    }

    /** @param  string[]|null  $permissionKeys */
    public function update(User $actor, Role $role, ?string $name, ?array $permissionKeys, ?bool $requiresMfa = null): Role
    {
        $this->assertCustom($role);
        if ($name !== null && trim($name) !== $role->name) {
            $this->assertNameFree(trim($name), $role);
            $role->update(['name' => trim($name)]);
        }
        if ($requiresMfa !== null) {
            $role->update(['requires_mfa' => $requiresMfa]);
        }
        if ($permissionKeys !== null) {
            $role->permissions()->sync($this->validatedKeys($actor, $permissionKeys));
        }

        $this->audit->record(AuditEventType::RoleUpdated, $role, ['name' => $role->name, 'permissions' => $permissionKeys], $actor);

        return $role->refresh();
    }

    public function delete(User $actor, Role $role): void
    {
        $this->assertCustom($role);
        if (UserRole::query()->where('role_id', $role->id)->exists()) {
            throw ValidationException::withMessages(['role' => __('roles.in_use')]);
        }
        $this->audit->record(AuditEventType::RoleDeleted, $role, ['name' => $role->name], $actor);
        $role->delete();
    }

    public function assign(User $actor, User $target, Role $role): void
    {
        $this->assertSameTenant($target);
        $this->assertAssignable($target, $role);
        $missing = array_diff($role->permissionKeys(), $actor->permissionKeys());
        if ($missing !== []) {
            throw new AuthorizationException(__('roles.escalation'));
        }
        UserRole::query()->firstOrCreate(['user_id' => $target->id, 'role_id' => $role->id]);
        $this->audit->record(AuditEventType::RoleAssigned, $target, ['role' => $role->key ?? $role->name, 'role_id' => $role->id], $actor);
        $target->forgetPermissionCache();
    }

    public function revoke(User $actor, User $target, Role $role): void
    {
        $this->assertSameTenant($target);
        $missing = array_diff($role->permissionKeys(), $actor->permissionKeys());
        if ($missing !== []) {
            throw new AuthorizationException(__('roles.escalation'));
        }
        if ($role->systemRole() === SystemRole::TenantAdmin && $this->tenantAdminCount($role) <= 1) {
            throw ValidationException::withMessages(['role' => __('roles.last_admin')]);
        }
        UserRole::query()->where(['user_id' => $target->id, 'role_id' => $role->id])->delete();
        $this->audit->record(AuditEventType::RoleRevoked, $target, ['role' => $role->key ?? $role->name, 'role_id' => $role->id], $actor);
        $target->forgetPermissionCache();
    }

    private function tenantAdminCount(Role $role): int
    {
        // User ist mandantengefiltert: es zählen nur Benutzer des aktuellen Mandanten.
        return User::query()->whereIn('id', UserRole::query()->where('role_id', $role->id)->select('user_id'))->count();
    }

    private function assertAssignable(User $target, Role $role): void
    {
        $systemRole = $role->systemRole();
        $platformRole = $systemRole?->isPlatform() ?? false;
        if ($platformRole !== (bool) $target->is_platform_admin) {
            throw new AuthorizationException(__('roles.not_assignable'));
        }
    }

    private function assertSameTenant(User $target): void
    {
        if ($target->tenant_id !== null && $target->tenant_id !== $this->context->tenantId()) {
            throw new TenantViolation('Benutzer gehört zu einem anderen Mandanten.');
        }
    }

    private function assertCustom(Role $role): void
    {
        if ($role->is_system) {
            throw new AuthorizationException(__('roles.system_readonly'));
        }
    }

    private function assertNameFree(string $name, ?Role $except = null): void
    {
        $exists = Role::query()
            ->whereNotNull('tenant_id')
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->exists();
        if ($name === '' || $exists) {
            throw ValidationException::withMessages(['name' => __('roles.name_invalid')]);
        }
    }

    /**
     * @param  string[]  $keys
     * @return string[]
     */
    private function validatedKeys(User $actor, array $keys): array
    {
        $keys = array_values(array_unique($keys));
        foreach ($keys as $key) {
            if (! $this->registry->has($key) || PermissionRegistry::isPlatformKey($key)) {
                throw ValidationException::withMessages(['permissions' => __('roles.permission_invalid', ['key' => $key])]);
            }
        }
        if (array_diff($keys, $actor->permissionKeys()) !== []) {
            throw new AuthorizationException(__('roles.escalation'));
        }

        return $keys;
    }
}
