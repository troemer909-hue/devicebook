<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Sprache der API-Antworten: Einstellung des Benutzers, sonst Accept-Language (de, en, ru, tr), sonst Deutsch. */
class SetRequestLocale
{
    private const SUPPORTED = ['de', 'en', 'ru', 'tr'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = $user instanceof User ? $user->locale->value : $request->getPreferredLanguage(self::SUPPORTED);
        App::setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : 'de');

        return $next($request);
    }
}
