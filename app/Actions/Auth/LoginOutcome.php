<?php

namespace App\Actions\Auth;

use App\Models\User;

/** Ergebnis eines Anmeldeversuchs. Nur OK bedeutet: Benutzer ist angemeldet. */
final class LoginOutcome
{
    public const FAILED = 'failed';

    public const OK = 'ok';

    /** Passwort stimmt, Code aus der Authenticator-App fehlt. */
    public const MFA_REQUIRED = 'mfa_required';

    /** Passwort stimmt, die Rolle verlangt den zweiten Faktor, er ist aber noch nicht eingerichtet. */
    public const MFA_SETUP_REQUIRED = 'mfa_setup_required';

    private function __construct(public readonly string $status, public readonly ?User $user = null) {}

    public static function failed(): self
    {
        return new self(self::FAILED);
    }

    public static function of(string $status, User $user): self
    {
        return new self($status, $user);
    }
}
