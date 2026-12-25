<?php

namespace App\Actions\Auth;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Meldet einen Benutzer an. Jede Art von Fehlschlag liefert null (keine Unterscheidung nach außen,
 * damit sich weder Konten noch Sperren aufzählen lassen).
 */
class AttemptLogin
{
    private static ?string $dummyHash = null;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(string $email, string $password): ?User
    {
        $provider = Auth::guard('web')->getProvider();
        /** @var User|null $user */
        $user = $provider->retrieveByCredentials(['email' => mb_strtolower(trim($email))]);

        if ($user === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('dummy-'.uniqid()));  // gleiche Laufzeit wie bei bekannter Adresse
            $this->audit->record(AuditEventType::LoginFailed, null, ['reason' => 'unknown_account']);

            return null;
        }

        $passwordOk = Hash::check($password, $user->password);

        if ($user->isLocked()) {
            $this->audit->record(AuditEventType::LoginFailed, null, ['reason' => 'locked'], $user);

            return null;
        }

        if (! $passwordOk) {
            $this->registerFailure($user);

            return null;
        }

        if (! $this->mayLogin($user)) {
            $this->audit->record(AuditEventType::LoginFailed, null, ['reason' => 'not_allowed'], $user);

            return null;
        }

        $user->forceFill(['failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();

        /** @var StatefulGuard $guard */
        $guard = Auth::guard('web');
        $guard->login($user);
        $this->audit->record(AuditEventType::Login, $user, [], $user);

        return $user;
    }

    private function mayLogin(User $user): bool
    {
        if ($user->status !== UserStatus::Active) {
            return false;
        }
        if ($user->tenant_id !== null && ($user->tenant === null || $user->tenant->status->value !== 'active')) {
            return false;
        }

        return true;
    }

    private function registerFailure(User $user): void
    {
        $count = $user->failed_login_count + 1;
        $max = (int) config('security.lockout.max_attempts');
        if ($count >= $max) {
            $this->audit->record(AuditEventType::LoginFailed, $user, ['reason' => 'wrong_password'], $user);
            $user->forceFill(['failed_login_count' => 0, 'locked_until' => now()->addMinutes((int) config('security.lockout.minutes'))])->save();
            $this->audit->record(AuditEventType::UserLocked, $user, ['minutes' => (int) config('security.lockout.minutes')], $user);

            return;
        }
        $user->forceFill(['failed_login_count' => $count])->save();
        $this->audit->record(AuditEventType::LoginFailed, $user, ['reason' => 'wrong_password'], $user);
    }
}
