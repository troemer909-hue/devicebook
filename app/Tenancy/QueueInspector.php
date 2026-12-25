<?php

namespace App\Tenancy;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lesezugriff auf die mandantenlosen Infrastrukturtabellen der Warteschlange (jobs, failed_jobs).
 * Rohabfragen liegen bewusst nur in app/Tenancy (Architekturregel, ADR 0002); die Tabellen enthalten
 * keine Fachdaten, und die Befehle zeigen keine Nutzdaten.
 */
class QueueInspector
{
    public function pending(): int
    {
        return (int) DB::table($this->jobsTable())->count();
    }

    /** Alter des ältesten wartenden Jobs in Minuten (0, wenn keiner wartet). */
    public function oldestPendingMinutes(): int
    {
        $oldest = DB::table($this->jobsTable())->min('available_at');

        return $oldest === null ? 0 : max(0, (int) floor((now()->timestamp - (int) $oldest) / 60));
    }

    public function failedCount(): int
    {
        return (int) DB::table($this->failedTable())->count();
    }

    /** @return Collection<int, object> */
    public function failed(int $limit): Collection
    {
        return DB::table($this->failedTable())->orderByDesc('id')->limit($limit)->get();
    }

    private function jobsTable(): string
    {
        return (string) config('queue.connections.database.table', 'jobs');
    }

    private function failedTable(): string
    {
        return (string) config('queue.failed.table', 'failed_jobs');
    }
}
