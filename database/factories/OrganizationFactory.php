<?php

namespace Database\Factories;

use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->unique()->company(),
            'type' => OrganizationType::Customer,
            'default_locale' => null,
        ];
    }

    public function ownOperation(): static
    {
        return $this->state(['name' => 'Eigener Betrieb', 'type' => OrganizationType::OwnOperation]);
    }
}
