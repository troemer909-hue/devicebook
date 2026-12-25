<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** HTTP-Sicherheitsheader für alle Antworten (Konzept 17.1, 17.5). Siehe docs/betrieb/sicherheit.md. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // Eine bereits gesetzte, engere Richtlinie (z. B. bei ausgelieferten Dokumenten mit „sandbox“) bleibt erhalten.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->csp());
        }

        if (config('security.headers.hsts') && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age='.config('security.headers.hsts_max_age').'; includeSubDomains');
        }
        // Antworten der API enthalten personenbezogene Daten: nicht zwischenspeichern
        if ($request->is('api/*')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function csp(): string
    {
        // Entwicklung mit Vite-Server: Skripte, Websocket und Stile vom Dev-Server erlauben
        $dev = Vite::isRunningHot() ? ' http://localhost:* http://127.0.0.1:* http://[::1]:*' : '';
        $ws = Vite::isRunningHot() ? ' ws://localhost:* ws://127.0.0.1:* ws://[::1]:*' : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'".$dev,
            // Stile: inline erlaubt, weil Vue/Tailwind zur Laufzeit style-Attribute setzen; Skripte bleiben streng
            "style-src 'self' 'unsafe-inline'".$dev,
            "img-src 'self' data: blob:",
            "font-src 'self'".$dev,
            "connect-src 'self'".$dev.$ws,
            "media-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
