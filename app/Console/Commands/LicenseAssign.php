<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Modules\LicenseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class LicenseAssign extends Command
{
    protected $signature = 'license:assign {slug} {plan} {--starts=} {--expires= : leer = unbefristet} {--module=* : ausdrückliche Module statt Paketinhalt}';

    protected $description = 'Lizenz eines Mandanten setzen oder ändern';

    public function handle(LicenseManager $licenses): int
    {
        $tenant = Tenant::query()->where('slug', $this->argument('slug'))->first();
        if ($tenant === null) {
            $this->error('Mandant unbekannt.');

            return self::FAILURE;
        }
        try {
            $license = $licenses->assign(
                null,
                $tenant,
                $this->argument('plan'),
                $this->option('starts') ? Carbon::parse($this->option('starts')) : null,
                $this->option('expires') ? Carbon::parse($this->option('expires')) : null,
                $this->option('module') ?: null,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                $this->error($messages[0]);
            }

            return self::FAILURE;
        }
        $this->info("Lizenz {$license->plan} für {$tenant->slug}: ".($license->expires_at?->toDateString() ?? 'unbefristet'));

        return self::SUCCESS;
    }
}
