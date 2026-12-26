<?php

namespace App\Retention;

use App\Models\DocumentVersion;
use App\Models\IntegrationLog;
use App\Models\NotificationLog;
use App\Models\RetentionLog;
use App\Models\ServiceAttachment;
use App\Models\ServiceRequest;
use App\Models\TemporaryAccess;
use App\Models\Tenant;
use App\Models\Translation;
use App\Models\UserNotification;
use App\Models\WarrantyClaim;
use App\Tenancy\RowEraser;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Löschjobs für Betriebsdaten (DB-101). Je Mandant mit dessen Fristen; jeder Lauf wird mit Zählern protokolliert (`retention_log`).
 * Fachunterlagen (Berichte, Nachweise, Dokumente) werden hier NICHT gelöscht, außer abgeschlossenen Serviceanfragen, wenn der Mandant eine Frist setzt.
 */
class RetentionRunner
{
    public function __construct(private readonly TenantContext $context, private readonly RetentionPolicy $policy) {}

    /** @return array<string, int> gelöschte Zeilen je Art, über alle Mandanten */
    public function run(): array
    {
        $total = [];
        $tenantIds = $this->context->runAsSystem('retention.tenants', fn () => Tenant::query()->pluck('id')->all());
        foreach ($tenantIds as $tenantId) {
            $this->context->runForTenant($tenantId, function () use ($tenantId, &$total) {
                foreach ($this->policy->forCurrentTenant() as $kind => $cfg) {
                    if ($cfg['days'] === null) {
                        continue;
                    }
                    [$deleted, $blocked] = $this->purge($kind, now()->subDays($cfg['days']));
                    $total[$kind] = ($total[$kind] ?? 0) + $deleted;
                    if ($deleted > 0 || $blocked > 0) {
                        RetentionLog::query()->create(['tenant_id' => $tenantId, 'kind' => $kind, 'deleted' => $deleted, 'blocked' => $blocked, 'ran_at' => now()]);
                    }
                }
            });
        }

        return $total;
    }

    /** @return array{0: int, 1: int} gelöscht, gesperrt */
    private function purge(string $kind, \DateTimeInterface $cutoff): array
    {
        return match ($kind) {
            'notifications' => [UserNotification::query()->where('created_at', '<', $cutoff)->delete(), 0],
            'notification_log' => [NotificationLog::query()->where('created_at', '<', $cutoff)->delete(), 0],
            'integration_log' => [IntegrationLog::query()->where('created_at', '<', $cutoff)->delete(), 0],
            'translations' => [Translation::query()->where('updated_at', '<', $cutoff)->delete(), 0],
            'temporary_access' => [TemporaryAccess::query()->whereNotNull('ended_at')->where('ended_at', '<', $cutoff)->delete(), 0],
            'service_requests' => $this->purgeServiceRequests($cutoff),
            default => [0, 0],
        };
    }

    /** @return array{0: int, 1: int} */
    private function purgeServiceRequests(\DateTimeInterface $cutoff): array
    {
        $candidates = ServiceRequest::query()->whereIn('status', ['completed', 'cancelled'])->whereNotNull('closed_at')->where('closed_at', '<', $cutoff)->pluck('id')->all();
        // Sperrvermerk: ein offener Garantiefall zum Vorgang hält ihn zurück
        $held = WarrantyClaim::query()->whereIn('service_request_id', $candidates)->whereIn('status', ['open', 'accepted'])->pluck('service_request_id')->all();
        $ids = array_values(array_diff($candidates, $held));
        if ($ids === []) {
            return [0, count($held)];
        }
        $documentIds = ServiceAttachment::query()->whereIn('service_request_id', $ids)->pluck('document_id')->all();
        $files = [];
        DB::transaction(function () use ($ids, $documentIds, &$files) {
            $eraser = new RowEraser([function (string $table, array $versionIds) use (&$files) {
                if ($table === 'document_versions') {
                    foreach (DocumentVersion::query()->whereIn('id', $versionIds)->whereNotNull('storage_path')->pluck('storage_path') as $p) {
                        $files[] = $p;
                    }
                }
            }]);
            $eraser->eraseWhere('service_requests', 'id', $ids);
            $eraser->eraseWhere('documents', 'id', $documentIds);
        });
        foreach ($files as $path) {
            Storage::disk('local')->delete($path);
        }

        return [count($ids), count($held)];
    }
}
