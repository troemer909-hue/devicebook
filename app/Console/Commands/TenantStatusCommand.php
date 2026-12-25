<?php

namespace App\Console\Commands;

use App\Actions\Platform\ChangeTenantStatus;
use App\Models\Tenant;
use Illuminate\Console\Command;

class TenantStatusCommand extends Command
{
    protected $signature = 'tenant:status {slug} {action : suspend|activate}';

    protected $description = 'Mandanten sperren (beendet alle Sitzungen) oder entsperren';

    public function handle(ChangeTenantStatus $status): int
    {
        $tenant = Tenant::query()->where('slug', $this->argument('slug'))->first();
        if ($tenant === null || ! in_array($this->argument('action'), ['suspend', 'activate'], true)) {
            $this->error('Mandant oder Aktion unbekannt (suspend|activate).');

            return self::FAILURE;
        }
        $this->argument('action') === 'suspend' ? $status->suspend(null, $tenant) : $status->activate(null, $tenant);
        $this->info("Mandant {$tenant->slug}: {$tenant->refresh()->status->value}");

        return self::SUCCESS;
    }
}
