<?php

namespace App\Actions\Platform;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Notifications\InvitationNotification;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Legt einen Plattformadministrator an (nur per Konsole): kein Mandant, Rolle system_admin, Einladung per E-Mail. */
class CreatePlatformAdmin
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function handle(string $name, string $email, Locale $locale = Locale::De): User
    {
        return $this->context->runAsSystem('platform:create-admin', function () use ($name, $email, $locale) {
            $user = User::create([
                'tenant_id' => null,
                'name' => $name,
                'email' => mb_strtolower(trim($email)),
                'password' => Hash::make(Str::random(48)),
                'locale' => $locale,
                'status' => UserStatus::Invited,
                'organization_scope' => OrganizationScope::All,
                'is_platform_admin' => true,
            ]);
            $role = Role::query()->where('key', 'system_admin')->whereNull('tenant_id')->firstOrFail();
            UserRole::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);
            $this->audit->record(AuditEventType::PlatformAdminCreated, $user, [], null, null);

            $token = Password::broker()->createToken($user);
            $user->notify((new InvitationNotification($token))->locale($locale->value));

            return $user;
        });
    }
}
