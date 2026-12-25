<?php

namespace App\Actions\Users;

use App\Actions\Auth\InviteUser;
use App\Actions\Organizations\AssignResponsibilities;
use App\Actions\Roles\RoleManager;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Lädt einen Benutzer mit Rolle und Zuständigkeit ein. Es gelten alle Grenzen von Rollen- und Zuständigkeitsvergabe. */
class CreateUser
{
    public function __construct(private readonly InviteUser $invite, private readonly RoleManager $roles, private readonly AssignResponsibilities $responsibilities) {}

    /** @param  string[]  $organizationIds */
    public function handle(User $actor, string $name, string $email, Locale $locale, string $roleKey, OrganizationScope $scope, array $organizationIds): User
    {
        $role = Role::query()->where('key', $roleKey)->whereNull('tenant_id')->first() ?? Role::query()->whereKey($roleKey)->first();
        if ($role === null || ($role->systemRole()?->isPlatform() ?? false)) {
            throw ValidationException::withMessages(['role' => __('users.role_unknown')]);
        }

        return DB::transaction(function () use ($actor, $name, $email, $locale, $role, $scope, $organizationIds) {
            $user = $this->invite->handle($name, $email, $locale, OrganizationScope::Assigned, []);
            $this->roles->assign($actor, $user->refresh(), $role);
            $this->responsibilities->handle($actor, $user, $scope, $organizationIds);

            return $user->refresh();
        });
    }
}
