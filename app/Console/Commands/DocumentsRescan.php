<?php

namespace App\Console\Commands;

use App\Jobs\ScanDocumentVersion;
use App\Models\DocumentVersion;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Stößt den Scan für Fassungen erneut an, die „pending“ oder wegen eines Scanfehlers „error“ sind (z. B. ClamAV war nicht erreichbar). */
class DocumentsRescan extends Command
{
    protected $signature = 'documents:rescan';

    protected $description = 'Nicht abgeschlossene Virenscans erneut ausführen';

    public function handle(TenantContext $context): int
    {
        $pending = $context->runAsSystem('documents.rescan', fn () => DocumentVersion::query()
            ->whereIn('scan_status', ['pending', 'error'])->where('updated_at', '<', now()->subMinute())->limit(500)->get(['id', 'tenant_id'])->map(fn ($v) => [$v->id, $v->tenant_id])->all());
        foreach ($pending as [$id, $tenantId]) {
            $before = $context->snapshot();
            $context->set($tenantId, null);
            try {
                ScanDocumentVersion::dispatch($id);
            } finally {
                $context->restore($before);
            }
        }
        $this->info('Angestoßen: '.count($pending));

        return self::SUCCESS;
    }
}
