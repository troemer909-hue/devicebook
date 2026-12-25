<?php

namespace App\Console\Commands;

use App\Actions\Platform\ProvisionTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TenantCreate extends Command
{
    protected $signature = 'tenant:create {name} {admin_name} {admin_email}
        {--slug=} {--locale=de} {--mode=service : service|own_operation} {--plan= : Lizenzpaket} {--expires= : Lizenzende (Datum)}';

    protected $description = 'Mandanten anlegen und den ersten Mandantenadministrator einladen';

    public function handle(ProvisionTenant $provision): int
    {
        $data = [
            'name' => $this->argument('name'),
            'slug' => $this->option('slug') ?: null,
            'default_locale' => $this->option('locale'),
            'operating_mode' => $this->option('mode'),
            'plan' => $this->option('plan') ?: null,
            'license_expires_at' => $this->option('expires') ?: null,
            'admin_name' => $this->argument('admin_name'),
            'admin_email' => $this->argument('admin_email'),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'max:120'],
            'slug' => ['nullable', 'alpha_dash:ascii', Rule::unique('tenants', 'slug')],
            'default_locale' => ['required', Rule::in(['de', 'en', 'ru', 'tr'])],
            'operating_mode' => ['required', Rule::in(['service', 'own_operation'])],
            'plan' => ['nullable', Rule::in(array_keys((array) config('licenses.plans')))],
            'license_expires_at' => ['nullable', 'date', 'after:now'],
            'admin_email' => ['required', 'email:rfc', Rule::unique('users', 'email')],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        $tenant = $provision->handle(null, $data);
        $this->info("Mandant {$tenant->slug} angelegt ({$tenant->id}); Einladung an {$data['admin_email']} gesendet.");

        return self::SUCCESS;
    }
}
