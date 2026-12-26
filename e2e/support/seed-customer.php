<?php
// Wird von run.sh nach dem Anlegen von „E2E Kunde Gamma“ ausgeführt (siehe run.sh).
app(App\Tenancy\TenantContext::class)->runAsSystem('e2e', function () {
    $t = App\Models\Tenant::query()->where('slug', 'e2e-service')->firstOrFail();
    $gamma = App\Models\Organization::query()->where('tenant_id', $t->id)->where('name', 'E2E Kunde Gamma')->firstOrFail();
    $delta = App\Models\Organization::query()->create(['tenant_id' => $t->id, 'name' => 'E2E Kunde Delta']);
    $type = App\Models\DeviceType::query()->where('tenant_id', $t->id)->firstOrFail();
    $version = App\Models\DeviceTypeVersion::query()->where('device_type_id', $type->id)->firstOrFail();
    App\Models\Device::query()->create(['tenant_id' => $t->id, 'organization_id' => $delta->id, 'device_type_id' => $type->id, 'device_type_version_id' => $version->id, 'name' => 'E2E Delta-Gerät', 'serial_number' => 'E2E-DELTA-1']);
    $u = App\Models\User::factory()->create([
        'tenant_id' => $t->id, 'email' => 'e2e-kunde@example.test', 'name' => 'E2E Kundenbenutzer',
        'organization_scope' => App\Enums\OrganizationScope::Assigned, 'password' => Illuminate\Support\Facades\Hash::make('E2e-Testpasswort-0815!'),
    ]);
    App\Models\UserOrganization::create(['user_id' => $u->id, 'organization_id' => $gamma->id]);
    $u->roles()->attach(App\Models\Role::query()->where('key', 'employee')->firstOrFail()->id);
});
