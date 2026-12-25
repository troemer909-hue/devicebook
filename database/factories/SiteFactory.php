<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Site;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Site> */
class SiteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'tenant_id' => Tenant::factory(), // Tests geben Mandant und Kunde gemeinsam an
            'name' => fake()->unique()->city().' Standort',
            'country' => 'DE',
            'timezone' => 'Europe/Berlin',
        ];
    }
}
