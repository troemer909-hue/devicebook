<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Erklärt die Zugriffsart einer API-Route ausdrücklich (access:public | access:authenticated).
 * Routen mit Berechtigung nutzen stattdessen can:<modul.aktion>. Der Test RoutePolicyCoverageTest
 * schlägt fehl, wenn eine API-Route keines von beidem trägt.
 */
class DeclareAccess
{
    public function handle(Request $request, Closure $next, string $kind): Response
    {
        if ($kind === 'authenticated' && $request->user() === null) {
            abort(401);
        }

        return $next($request);
    }
}
