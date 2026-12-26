<?php

namespace App\Integrations\Bizzify;

use App\Models\IntegrationLog;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * REST-Client für Bizzify. Wiederholt bei Verbindungsfehlern, Zeitüberschreitung, 429 und 5xx (Wartezeiten aus der Konfiguration), nicht bei
 * Client-Fehlern (4xx). Jeder Aufruf steht im Protokoll (Vorgang, Ergebnis, Versuche, gekürzte Fehlerart; nie Inhalte). Das Token kommt nur aus der Umgebung.
 */
class HttpBizzifyClient implements BizzifyClient
{
    public function __construct(private readonly TenantContext $context) {}

    public function contacts(string $query): array
    {
        $r = $this->call('contacts', fn ($h) => $h->get($this->url('contacts'), ['search' => $query]));

        return array_values(array_map(fn ($c) => ['id' => (string) $c['id'], 'name' => (string) ($c['name'] ?? '')], (array) $r->json('data', [])));
    }

    public function serialNumbers(): array
    {
        $r = $this->call('serial_numbers', fn ($h) => $h->get($this->url('serial_numbers')));

        return array_values(array_map(fn ($s) => [
            'id' => (string) $s['id'], 'serial_number' => isset($s['serial_number']) ? (string) $s['serial_number'] : null, 'product_name' => isset($s['product_name']) ? (string) $s['product_name'] : null,
            'contact_id' => isset($s['contact_id']) ? (string) $s['contact_id'] : null, 'sold_on' => isset($s['sold_on']) ? substr((string) $s['sold_on'], 0, 10) : null,
        ], (array) $r->json('data', [])));
    }

    public function sendServiceFeedback(array $payload): string
    {
        $r = $this->call('service_feedback', fn ($h) => $h->post($this->url('service_feedback'), $payload));

        return (string) ($r->json('data.id') ?? 'ok');
    }

    private function url(string $path): string
    {
        return rtrim((string) config('integrations.bizzify.base_url'), '/').'/'.ltrim((string) config('integrations.bizzify.paths.'.$path), '/');
    }

    /** @param  \Closure(PendingRequest): Response  $request */
    private function call(string $operation, \Closure $request): Response
    {
        $cfg = (array) config('integrations.bizzify');
        if (empty($cfg['base_url']) || empty($cfg['token'])) {
            $this->log($operation, 'failed', 0, null, 'not_configured');
            throw new BizzifyUnavailable('not_configured');
        }
        $attempts = max(1, (int) $cfg['attempts']);
        $error = 'unreachable';
        $status = null;
        for ($i = 1; $i <= $attempts; $i++) {
            try {
                $response = $request(Http::timeout((int) $cfg['timeout'])->withToken((string) $cfg['token'])->acceptJson());
                $status = $response->status();
                if ($response->successful()) {
                    $this->log($operation, 'ok', $i, $status, null);

                    return $response;
                }
                $error = 'http_'.$status;
                if ($status < 500 && $status !== 429) {
                    break; // Client-Fehler: eine Wiederholung ändert nichts
                }
            } catch (Throwable $e) {
                $error = 'unreachable';
                $status = null;
            }
            if ($i < $attempts) {
                usleep(((int) (($cfg['backoff_ms'][$i - 1] ?? 0))) * 1000);
            }
        }
        $this->log($operation, 'failed', min($i, $attempts), $status, $error);
        throw new BizzifyUnavailable($error);
    }

    private function log(string $operation, string $status, int $attempts, ?int $http, ?string $error): void
    {
        IntegrationLog::query()->create(['tenant_id' => $this->context->tenantId(), 'provider' => 'bizzify', 'operation' => $operation, 'status' => $status, 'attempts' => $attempts, 'http_status' => $http, 'error' => $error]);
    }
}
