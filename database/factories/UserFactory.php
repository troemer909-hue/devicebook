<?php

namespace Database\Factories;

use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Enums\UserStatus;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public const PASSWORD = 'Test-Passwort-2026!';

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->userName().'@example.test',
            'email_verified_at' => now(),
            'password' => self::PASSWORD,
            'locale' => Locale::De,
            'status' => UserStatus::Active,
            'organization_scope' => OrganizationScope::Assigned,
            'is_platform_admin' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function allOrganizations(): static
    {
        return $this->state(['organization_scope' => OrganizationScope::All]);
    }

    public function invited(): static
    {
        return $this->state(['status' => UserStatus::Invited, 'email_verified_at' => null, 'password' => Str::random(40)]);
    }

    public function platformAdmin(): static
    {
        return $this->state(['tenant_id' => null, 'is_platform_admin' => true]);
    }
}
