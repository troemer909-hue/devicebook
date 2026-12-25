<?php

namespace Database\Factories;

use App\Enums\Locale;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Service '.fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'default_locale' => Locale::De,
            'country' => 'DE',
            'status' => TenantStatus::Active,
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => TenantStatus::Suspended]);
    }

    public function locale(Locale $locale): static
    {
        return $this->state(['default_locale' => $locale]);
    }
}
