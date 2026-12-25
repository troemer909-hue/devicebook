<?php

namespace App\Console\Commands;

use App\Actions\Platform\CreatePlatformAdmin;
use App\Enums\Locale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PlatformCreateAdmin extends Command
{
    protected $signature = 'platform:create-admin {name} {email} {--locale=de}';

    protected $description = 'Plattformadministrator anlegen (Einladung per E-Mail)';

    public function handle(CreatePlatformAdmin $create): int
    {
        $validator = Validator::make(
            ['email' => $this->argument('email'), 'locale' => $this->option('locale')],
            ['email' => ['required', 'email:rfc', Rule::unique('users', 'email')], 'locale' => [Rule::in(['de', 'en', 'ru', 'tr'])]],
        );
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        $create->handle($this->argument('name'), $this->argument('email'), Locale::from($this->option('locale')));
        $this->info('Plattformadministrator angelegt; die Einladung wurde gesendet.');

        return self::SUCCESS;
    }
}
