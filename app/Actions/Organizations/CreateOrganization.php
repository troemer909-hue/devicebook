<?php

namespace App\Actions\Organizations;

use App\Enums\OperatingMode;
use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

class CreateOrganization
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param  array{name: string, default_locale?: ?string}  $data */
    public function handle(array $data): Organization
    {
        // Im Eigenbetrieb gibt es genau die Organisation „Eigener Betrieb“
        if (Tenant::query()->whereKey($this->context->tenantId())->value('operating_mode') === OperatingMode::OwnOperation) {
            throw ValidationException::withMessages(['name' => __('organizations.own_operation')]);
        }

        return Organization::query()->create([
            'name' => trim($data['name']),
            'type' => OrganizationType::Customer,
            'default_locale' => $data['default_locale'] ?? null,
        ]);
    }
}
