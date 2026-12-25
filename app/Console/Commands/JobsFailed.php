<?php

namespace App\Console\Commands;

use App\Tenancy\QueueInspector;
use Illuminate\Console\Command;

/** Fehlgeschlagene Jobs lesbar auflisten (ohne Nutzdaten). Wiederholen: php artisan queue:retry <uuid|all>. */
class JobsFailed extends Command
{
    protected $signature = 'jobs:failed {--limit=50}';

    protected $description = 'Fehlgeschlagene Jobs anzeigen (Klasse, Mandant, Zeitpunkt, Fehler)';

    public function handle(QueueInspector $queue): int
    {
        $rows = $queue->failed((int) $this->option('limit'));
        if ($rows->isEmpty()) {
            $this->info('Keine fehlgeschlagenen Jobs.');

            return self::SUCCESS;
        }
        $this->table(['UUID', 'Job', 'Mandant', 'Fehlgeschlagen', 'Fehler'], $rows->map(function ($row) {
            $payload = json_decode($row->payload, true) ?: [];
            $command = $this->command($payload);

            return [
                $row->uuid,
                $payload['displayName'] ?? '?',
                $command['tenantSnapshot']['tenant'] ?? '-',
                $row->failed_at,
                mb_substr(strtok((string) $row->exception, "\n") ?: '', 0, 120),
            ];
        })->all());
        $this->line('Wiederholen: php artisan queue:retry <UUID|all>');

        return self::SUCCESS;
    }

    /** Mandant aus dem serialisierten Job lesen, ohne ihn auszuführen oder zu entpacken. */
    private function command(array $payload): array
    {
        $serialized = $payload['data']['command'] ?? '';
        if (is_string($serialized) && preg_match('/"tenantSnapshot";a:2:\{s:6:"tenant";s:\d+:"([0-9a-f-]{36})"/', $serialized, $m)) {
            return ['tenantSnapshot' => ['tenant' => $m[1]]];
        }

        return [];
    }
}
