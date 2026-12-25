<?php

namespace App\Actions\Organizations;

use App\Actions\Auth\InviteUser;
use App\Actions\Roles\RoleManager;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Legt den Kundenadministrator eines Kunden an: zugewiesen nur an diesen Kunden, Rolle customer_admin, Einladung per Mail. */
class InviteCustomerAdmin
{
    public function __construct(private readonly InviteUser $invite, private readonly RoleManager $roles) {}

    public function handle(User $actor, Organization $organization, string $name, string $email, ?Locale $locale = null): User
    {
        $role = Role::query()->where('key', 'customer_admin')->whereNull('tenant_id')->first()
            ?? throw ValidationException::withMessages(['role' => __('organizations.admin_role_missing')]);

        return DB::transaction(function () use ($actor, $organization, $name, $email, $locale, $role) {
            $user = $this->invite->handle($name, $email, $locale ?? $organization->effectiveLocale(), OrganizationScope::Assigned, [$organization->id]);
            $this->roles->assign($actor, $user, $role); // verhindert Rechteausweitung

            return $user;
        });
    }
}
