<?php

namespace App\Console\Commands;

use App\Integrations\Bizzify\BizzifyService;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Throwable;

class BizzifySync extends Command
{
    protected $signature = 'integrations:bizzify {--pull : Importvorschläge holen} {--outbox : Rückmeldungen senden}';

    protected $description = 'Bizzify (nur Eastcon-Mandant): Importvorschläge holen und fällige Rückmeldungen senden';

    public function handle(BizzifyService $bizzify, TenantContext $context): int
    {
        $tenant = config('integrations.bizzify.tenant_id');
        if (! is_string($tenant) || $tenant === '') {
            $this->info('Keine Bizzify-Anbindung konfiguriert.');

            return self::SUCCESS;
        }
        try {
            $context->runForTenant($tenant, function () use ($bizzify) {
                if ($this->option('pull') || ! $this->option('outbox')) {
                    $this->info('Neue Vorschläge: '.$bizzify->pull());
                }
                if ($this->option('outbox') || ! $this->option('pull')) {
                    $r = $bizzify->flushOutbox();
                    $this->info("Rückmeldungen gesendet: {$r['sent']}, fehlgeschlagen: {$r['failed']}");
                }
            });
        } catch (Throwable $e) {
            $this->warn('Bizzify nicht verfügbar: '.$e::class); // DeviceBook läuft unverändert weiter

            return self::SUCCESS;
        }

        return self::SUCCESS;
    }
}
