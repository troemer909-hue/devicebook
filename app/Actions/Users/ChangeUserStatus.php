<?php

namespace App\Actions\Users;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserSession;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/** Sperrt und entsperrt Benutzer. Gesperrte Benutzer verlieren sofort ihre Sitzungen und können sich nicht anmelden. */
class ChangeUserStatus
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function disable(User $actor, User $target): User
    {
        if ($actor->is($target)) {
            throw ValidationException::withMessages(['user' => __('users.self')]);
        }
        $adminRole = Role::query()->where('key', SystemRole::TenantAdmin->value)->whereNull('tenant_id')->first();
        if ($adminRole !== null && UserRole::query()->where(['user_id' => $target->id, 'role_id' => $adminRole->id])->exists()) {
            $others = User::query()->whereIn('id', UserRole::query()->where('role_id', $adminRole->id)->select('user_id'))
                ->where('status', UserStatus::Active->value)->whereKeyNot($target->id)->count();
            if ($others === 0) {
                throw ValidationException::withMessages(['user' => __('users.last_admin')]);
            }
        }
        if ($target->status === UserStatus::Disabled) {
            return $target;
        }
        $target->update(['status' => UserStatus::Disabled]);
        $this->context->runAsSystem('user.disable.sessions', fn () => UserSession::query()->where('user_id', $target->id)->delete());
        $this->audit->record(AuditEventType::UserDisabled, $target, [], $actor);

        return $target;
    }

    /** Entsperrt: Benutzer, die ihre Einladung noch nicht angenommen haben, bleiben eingeladen. */
    public function enable(User $actor, User $target): User
    {
        if ($target->status !== UserStatus::Disabled) {
            return $target;
        }
        $target->update(['status' => $target->last_login_at === null ? UserStatus::Invited : UserStatus::Active, 'failed_login_count' => 0, 'locked_until' => null]);
        $this->audit->record(AuditEventType::UserEnabled, $target, [], $actor);

        return $target;
    }
}
