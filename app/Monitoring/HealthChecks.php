<?php

namespace App\Monitoring;

use App\Tenancy\QueueInspector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Betriebsprüfungen für das Monitoring (DB-105): Datenbank, Speicher, Warteschlange und Worker, Scheduler, Zertifikat, Fehlerrate.
 * Jede Prüfung liefert Name, Status (ok|alarm|skipped) und eine Kurzbeschreibung ohne Fachdaten.
 */
class HealthChecks
{
    public const HEARTBEAT_KEY = 'monitoring.scheduler_heartbeat';

    public function __construct(private readonly QueueInspector $queue) {}

    /** @return list<array{name: string, status: string, detail: string}> */
    public function all(): array
    {
        return [$this->database(), $this->disk(), $this->queueAndWorker(), $this->scheduler(), $this->certificate(), $this->errorRate()];
    }

    public function database(): array
    {
        try {
            DB::connection()->getPdo(); // Verbindungsprüfung ohne Abfrage auf Fachtabellen

            return $this->ok('database', 'erreichbar');
        } catch (\Throwable $e) {
            return $this->alarm('database', 'nicht erreichbar: '.class_basename($e));
        }
    }

    public function disk(): array
    {
        $path = storage_path();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);
        if ($free === false || $total === false || $total <= 0) {
            return $this->alarm('disk', 'Speicherplatz nicht ermittelbar');
        }
        $percent = round($free / $total * 100, 1);
        $min = (float) config('monitoring.disk_min_free_percent');

        return $percent < $min ? $this->alarm('disk', "nur $percent % frei (Grenze $min %)") : $this->ok('disk', "$percent % frei");
    }

    /** Warteschlange und Worker: ein Worker, der steht, zeigt sich an einem alten wartenden Job. */
    public function queueAndWorker(): array
    {
        $limits = config('jobs.health');
        $pending = $this->queue->pending();
        $age = $this->queue->oldestPendingMinutes();
        $failed = $this->queue->failedCount();
        $problems = [];
        if ($pending > $limits['max_pending']) {
            $problems[] = "Rückstau $pending";
        }
        if ($age > $limits['max_age_minutes']) {
            $problems[] = "ältester Job wartet $age Min. (Worker gestoppt?)";
        }
        if ($failed > $limits['max_failed']) {
            $problems[] = "$failed fehlgeschlagene Jobs";
        }

        return $problems === [] ? $this->ok('queue', "wartend $pending, fehlgeschlagen $failed") : $this->alarm('queue', implode('; ', $problems));
    }

    public function scheduler(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);
        $max = (int) config('monitoring.heartbeat_max_minutes');
        if ($beat === null) {
            return $this->alarm('scheduler', 'noch kein Herzschlag (läuft der Cron-Eintrag?)');
        }
        $age = (int) floor((time() - (int) $beat) / 60);

        return $age > $max ? $this->alarm('scheduler', "letzter Herzschlag vor $age Min. (Grenze $max)") : $this->ok('scheduler', "Herzschlag vor $age Min.");
    }

    public function certificate(): array
    {
        $host = config('monitoring.tls_host');
        if (! $host) {
            return ['name' => 'certificate', 'status' => 'skipped', 'detail' => 'MONITOR_TLS_HOST nicht gesetzt'];
        }
        $expires = $this->certificateExpiry((string) $host);
        if ($expires === null) {
            return $this->alarm('certificate', 'Zertifikat nicht abrufbar');
        }
        $days = (int) floor(($expires - time()) / 86400);
        $warn = (int) config('monitoring.tls_warn_days');

        return $days < $warn ? $this->alarm('certificate', "läuft in $days Tagen ab (Grenze $warn)") : $this->ok('certificate', "noch $days Tage gültig");
    }

    /** Ablaufzeitpunkt (Unix) des Zertifikats; getrennt, damit Tests ohne Netzwerk auskommen. */
    protected function certificateExpiry(string $host): ?int
    {
        $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => true]]);
        $client = @stream_socket_client("ssl://$host:443", $errno, $error, 5, STREAM_CLIENT_CONNECT, $context);
        if ($client === false) {
            return null;
        }
        $cert = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
        $info = $cert ? openssl_x509_parse($cert) : false;

        return $info ? (int) $info['validTo_time_t'] : null;
    }

    /** Fehlerrate aus dem Anwendungsprotokoll der letzten Stunde (nur Zählung der ERROR-Einträge, keine Inhalte). */
    public function errorRate(): array
    {
        $file = storage_path('logs/laravel.log');
        $limit = (int) config('monitoring.errors_per_hour');
        $count = is_file($file) ? $this->countErrors($file, time() - 3600) : 0;

        return $count > $limit ? $this->alarm('errors', "$count Fehler in der letzten Stunde (Grenze $limit)") : $this->ok('errors', "$count Fehler in der letzten Stunde");
    }

    private function countErrors(string $file, int $since): int
    {
        clearstatcache(true, $file);
        $size = filesize($file) ?: 0;
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return 0;
        }
        fseek($handle, max(0, $size - 2_000_000)); // nur das Ende lesen
        $count = 0;
        while (($line = fgets($handle)) !== false) {
            if (preg_match('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)[^\]]*\] \w+\.ERROR:/', $line, $m) && strtotime($m[1]) >= $since) {
                $count++;
            }
        }
        fclose($handle);

        return $count;
    }

    private function ok(string $name, string $detail): array
    {
        return ['name' => $name, 'status' => 'ok', 'detail' => $detail];
    }

    private function alarm(string $name, string $detail): array
    {
        return ['name' => $name, 'status' => 'alarm', 'detail' => $detail];
    }
}
