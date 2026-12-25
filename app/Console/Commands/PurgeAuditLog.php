<?php

namespace App\Console\Commands;

use App\Audit\AuditEvent;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Einziger Löschpfad: Einträge nach Ablauf der Aufbewahrungsfrist (config/audit.php). Der Vorgang wird selbst protokolliert. */
class PurgeAuditLog extends Command
{
    protected $signature = 'audit:purge';

    protected $description = 'Audit-Einträge nach Ablauf der Aufbewahrungsfrist löschen';

    public function handle(TenantContext $context, AuditLogger $logger): int
    {
        $days = (int) config('audit.retention_days');
        if ($days < 1) {
            $this->error('Aufbewahrungsfrist ungültig.');

            return self::FAILURE;
        }
        $before = now()->subDays($days);
        $count = $context->runAsSystem('audit:purge', fn () => AuditEvent::query()->purgeExpired($before));
        $context->runAsSystem('audit:purge', fn () => $logger->record(AuditEventType::Purged, null, ['count' => $count, 'before' => $before->toIso8601String()]));
        $this->info("Gelöscht: $count");

        return self::SUCCESS;
    }
}
