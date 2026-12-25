<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Str;

class ChangePassword
{
    /** Setzt das neue Passwort und beendet alle anderen Sitzungen des Benutzers. */
    public function handle(User $user, string $newPassword, ?string $currentSessionId): void
    {
        $user->forceFill(['password' => $newPassword, 'remember_token' => Str::random(60)])->save();

        UserSession::query()
            ->where('user_id', $user->getKey())
            ->when($currentSessionId, fn ($q) => $q->where('id', '!=', $currentSessionId))
            ->delete();
    }
}
