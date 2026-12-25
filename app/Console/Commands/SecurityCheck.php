<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Prüft die Umgebung auf sichere Einstellungen (vor jedem Staging-/Produktiv-Deployment).
 * Exitcode 1, wenn eine Prüfung fehlschlägt.
 */
class SecurityCheck extends Command
{
    protected $signature = 'security:check';

    protected $description = 'Sicherheitsrelevante Einstellungen der Umgebung prüfen';

    public function handle(): int
    {
        $checks = [
            'APP_DEBUG ist aus' => config('app.debug') === false,
            'APP_KEY ist gesetzt' => (string) config('app.key') !== '',
            'APP_URL nutzt https' => str_starts_with((string) config('app.url'), 'https://'),
            'Sitzungs-Cookie ist „secure“' => config('session.secure') === true,
            'Sitzungs-Cookie ist HttpOnly' => config('session.http_only') === true,
            'Sitzungs-Cookie SameSite lax oder strict' => in_array(config('session.same_site'), ['lax', 'strict'], true),
            'HSTS ist aktiv' => config('security.headers.hsts') === true,
            'Queue ist nicht „sync“' => config('queue.default') !== 'sync',
            'Mail-Versand ist echt (nicht log/array)' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'CORS erlaubt keine Platzhalter-Ursprünge' => ! in_array('*', (array) config('cors.allowed_origins'), true),
            'Aufbewahrungsfrist des Audit-Logs gesetzt' => (int) config('audit.retention_days') >= 1,
        ];
        $failed = 0;
        foreach ($checks as $name => $ok) {
            $this->line(($ok ? '  [ok]    ' : '  [FEHLT] ').$name);
            $failed += $ok ? 0 : 1;
        }
        $failed === 0 ? $this->info('Alle Prüfungen bestanden.') : $this->error("$failed Prüfung(en) fehlgeschlagen.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
