<?php

namespace App\Actions\Users;

use App\Actions\Roles\RoleManager;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Setzt die Rolle eines Benutzers (eine Rolle je Benutzer in der Oberfläche); Rechteausweitung und letzter Administrator sind im RoleManager geschützt. */
class ChangeUserRole
{
    public function __construct(private readonly RoleManager $roles) {}

    public function handle(User $actor, User $target, string $roleKey): User
    {
        $role = Role::query()->where('key', $roleKey)->whereNull('tenant_id')->first() ?? Role::query()->whereKey($roleKey)->first();
        if ($role === null || ($role->systemRole()?->isPlatform() ?? false)) {
            throw ValidationException::withMessages(['role' => __('users.role_unknown')]);
        }
        DB::transaction(function () use ($actor, $target, $role) {
            $this->roles->assign($actor, $target, $role);
            foreach ($target->roles()->where('roles.id', '!=', $role->id)->get() as $old) {
                $this->roles->revoke($actor, $target, $old);
            }
        });
        $target->forgetPermissionCache();

        return $target->refresh();
    }
}
