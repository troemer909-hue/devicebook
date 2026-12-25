<?php

namespace App\Actions\Auth;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Passwort per Token setzen (Zurücksetzen und Annahme einer Einladung). Gibt true bei Erfolg zurück. */
class ResetUserPassword
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(string $email, string $token, string $password): bool
    {
        $status = Password::reset(
            ['email' => mb_strtolower(trim($email)), 'token' => $token, 'password' => $password],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'failed_login_count' => 0,
                    'locked_until' => null,
                ]);
                if ($user->status === UserStatus::Invited) {
                    $user->status = UserStatus::Active;
                    $user->email_verified_at = now();
                }
                $wasInvited = $user->isDirty('status');
                $user->save();
                $this->audit->record(AuditEventType::PasswordReset, $user, ['invitation_accepted' => $wasInvited], $user);
                UserSession::query()->where('user_id', $user->getKey())->delete();
                event(new PasswordReset($user));
            },
        );

        return $status === Password::PASSWORD_RESET;
    }
}
