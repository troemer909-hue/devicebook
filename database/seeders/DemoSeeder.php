<?php

namespace Database\Seeders;

use App\Enums\Locale;
use App\Models\Organization;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/** Erfundene Testdaten für Entwicklung und Vorführung: zwei Mandanten mit je zwei Kunden. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            ['Musterservice Nord', 'musterservice-nord', Locale::De, ['Beispielpraxis Alpha', 'Beispielklinik Beta']],
            ['Sample Service South', 'sample-service-south', Locale::En, ['Example Lab Gamma', 'Example Clinic Delta']],
        ];
        foreach ($data as [$name, $slug, $locale, $customers]) {
            $tenant = Tenant::updateOrCreate(['slug' => $slug], ['name' => $name, 'default_locale' => $locale]);
            foreach ($customers as $customer) {
                Organization::firstOrCreate(['tenant_id' => $tenant->id, 'name' => $customer]);
            }
        }
    }
}
