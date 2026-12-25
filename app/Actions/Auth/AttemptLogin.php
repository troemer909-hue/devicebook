<?php

namespace App\Actions\Auth;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Auth\Mfa\MfaService;
use App\Auth\Mfa\PendingLogin;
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

    /** Nur die vollständige Anmeldung (ohne ausstehenden zweiten Faktor) liefert einen Benutzer. */
    public function handle(string $email, string $password): ?User
    {
        $outcome = $this->attempt($email, $password);

        return $outcome->status === LoginOutcome::OK ? $outcome->user : null;
    }

    public function attempt(string $email, string $password): LoginOutcome
    {
        $provider = Auth::guard('web')->getProvider();
        /** @var User|null $user */
        $user = $provider->retrieveByCredentials(['email' => mb_strtolower(trim($email))]);

        if ($user === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('dummy-'.uniqid()));  // gleiche Laufzeit wie bei bekannter Adresse
            $this->audit->record(AuditEventType::LoginFailed, null, ['reason' => 'unknown_account']);

            return LoginOutcome::failed();
        }

        $passwordOk = Hash::check($password, $user->password);

        if ($user->isLocked()) {
            $this->audit->record(AuditEventType::LoginFailed, null, ['reason' => 'locked'], $user);

            return LoginOutcome::failed();
        }

        if (! $passwordOk) {
            $this->registerFailure($user);

            return LoginOutcome::failed();
        }

        if (! $this->mayLogin($user)) {
            $this->audit->record(AuditEventType::LoginFailed, null, ['reason' => 'not_allowed'], $user);

            return LoginOutcome::failed();
        }

        // Zweiter Faktor: Der Benutzer wird erst nach dem Code angemeldet.
        $pending = app(PendingLogin::class);
        if (app(MfaService::class)->isEnabled($user)) {
            $pending->begin($user, PendingLogin::VERIFY);

            return LoginOutcome::of(LoginOutcome::MFA_REQUIRED, $user);
        }
        if ($user->requiresMfa()) {
            $pending->begin($user, PendingLogin::SETUP);
            $this->audit->record(AuditEventType::LoginFailed, null, ['reason' => 'mfa_setup_required'], $user);

            return LoginOutcome::of(LoginOutcome::MFA_SETUP_REQUIRED, $user);
        }

        return $this->complete($user);
    }

    /** Schließt die Anmeldung ab (nach Passwort bzw. nach dem zweiten Faktor). */
    public function complete(User $user): LoginOutcome
    {
        $user->forceFill(['failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();

        /** @var StatefulGuard $guard */
        $guard = Auth::guard('web');
        $guard->login($user);
        $this->audit->record(AuditEventType::Login, $user, [], $user);

        return LoginOutcome::of(LoginOutcome::OK, $user);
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

    public function registerFailure(User $user): void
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
