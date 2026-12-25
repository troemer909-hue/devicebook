<?php

namespace App\Http\Requests\Auth;

use Illuminate\Validation\Rules\Password;

class PasswordRules
{
    /** Gemeinsame Passwortregel (Mindestlänge, Groß-/Kleinschreibung, Ziffer). */
    public static function make(): Password
    {
        return Password::min((int) config('security.password.min_length'))->mixedCase()->numbers();
    }
}
