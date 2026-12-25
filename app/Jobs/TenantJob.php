<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Tenancy\TenantAwareJob;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Basisklasse für Hintergrundjobs (Konzept 22.6).
 *
 * - Der Mandantenkontext wird beim Erzeugen des Jobs erfasst (also im Request) und beim Ausführen
 *   wiederhergestellt. Ohne Kontext scheitert der erste Datenzugriff (fail closed).
 * - handle() MUSS idempotent sein: Ein Job kann nach Fehlern oder Zeitüberschreitung erneut laufen.
 *   Zusätzlich verhindert die Middleware, dass derselbe Schlüssel (idempotencyKey) parallel läuft.
 * - Wiederholung: config('jobs.tries') Versuche mit config('jobs.backoff') Wartezeiten.
 * - Fehlgeschlagene Jobs landen in failed_jobs (sichtbar mit `php artisan jobs:failed`, wiederholbar mit `queue:retry`).
 */
abstract class TenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob {
        TenantAwareJob::middleware as private tenantMiddleware;
    }

    public int $timeout = 120;

    public function __construct()
    {
        $this->captureTenant();
    }

    public function tries(): int
    {
        return (int) config('jobs.tries');
    }

    /** @return int[] */
    public function backoff(): array
    {
        return (array) config('jobs.backoff');
    }

    /** Schlüssel, unter dem der Job nicht doppelt gleichzeitig laufen darf. Standard: Klasse + Mandant. */
    public function idempotencyKey(): string
    {
        return static::class.':'.($this->tenantSnapshot['tenant'] ?? 'none');
    }

    public function middleware(): array
    {
        return [
            ...$this->tenantMiddleware(),
            (new WithoutOverlapping($this->idempotencyKey()))->releaseAfter(30)->expireAfter($this->timeout * 2),
        ];
    }

    /** Mandant, für den der Job läuft. */
    protected function tenantId(): string
    {
        return app(TenantContext::class)->tenantId();
    }

    public function failed(Throwable $e): void
    {
        // Kein Inhalt aus dem Job, nur Art und Mandant; Einzelheiten stehen in failed_jobs.
        Log::error('job.failed', ['job' => static::class, 'tenant' => $this->tenantSnapshot['tenant'] ?? null, 'error' => $e::class]);
    }

    /**
     * Für Aufgaben über alle Mandanten (z. B. nächtliche Fristenprüfung): je aktivem Mandant ein eigener Job
     * mit dessen Kontext. So bleibt jede Ausführung auf einen Mandanten begrenzt.
     *
     * @param  mixed  ...$arguments  Konstruktorargumente des Jobs
     * @return int Anzahl der gesendeten Jobs
     */
    public static function dispatchForEachTenant(mixed ...$arguments): int
    {
        $context = app(TenantContext::class);
        $count = 0;
        foreach (Tenant::query()->where('status', 'active')->get(['id']) as $tenant) {
            $before = $context->snapshot();
            $context->set($tenant->id, null);
            try {
                static::dispatch(...$arguments);
                $count++;
            } finally {
                $context->restore($before);
            }
        }

        return $count;
    }
}
