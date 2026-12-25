<?php

namespace App\Actions\Auth;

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

    public function handle(string $email, string $password): ?User
    {
        $provider = Auth::guard('web')->getProvider();
        /** @var User|null $user */
        $user = $provider->retrieveByCredentials(['email' => mb_strtolower(trim($email))]);

        if ($user === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('dummy-'.uniqid()));  // gleiche Laufzeit wie bei bekannter Adresse

            return null;
        }

        $passwordOk = Hash::check($password, $user->password);

        if ($user->isLocked()) {
            return null;
        }

        if (! $passwordOk) {
            $this->registerFailure($user);

            return null;
        }

        if (! $this->mayLogin($user)) {
            return null;
        }

        $user->forceFill(['failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();

        /** @var StatefulGuard $guard */
        $guard = Auth::guard('web');
        $guard->login($user);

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
            $user->forceFill(['failed_login_count' => 0, 'locked_until' => now()->addMinutes((int) config('security.lockout.minutes'))])->save();

            return;
        }
        $user->forceFill(['failed_login_count' => $count])->save();
    }
}
