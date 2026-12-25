<?php

namespace Tests\Feature\Authorization;

use App\Actions\Roles\RoleManager;
use App\Authorization\ArrayManifest;
use App\Authorization\PermissionRegistry;
use App\Authorization\PermissionSync;
use App\Enums\SystemRole;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
    }

    private function userWith(Tenant $tenant, SystemRole $role): User
    {
        $this->actingAsSystem();
        $user = User::factory()->create(['tenant_id' => $tenant->id, 'is_platform_admin' => $role->isPlatform()]);
        $roleModel = Role::query()->where('key', $role->value)->firstOrFail();
        $this->context()->runAsSystem('test', fn () => $user->roles()->attach($roleModel->id));
        $this->actingInTenant($tenant);

        return $user->fresh();
    }

    private function manager(): RoleManager
    {
        return app(RoleManager::class);
    }

    public function test_seeder_legt_alle_standardrollen_an_und_ist_idempotent(): void
    {
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->assertSame(9, Role::query()->where('is_system', true)->count());
        foreach (SystemRole::cases() as $case) {
            $this->assertTrue(Role::query()->where('key', $case->value)->exists(), $case->value);
        }
    }

    public function test_rechtevergabe_je_rolle(): void
    {
        $admin = $this->userWith($this->a, SystemRole::TenantAdmin);
        $customer = $this->userWith($this->a, SystemRole::CustomerAdmin);
        $reader = $this->userWith($this->a, SystemRole::ReadOnly);
        $sysadmin = $this->userWith($this->a, SystemRole::SystemAdmin);

        $this->assertTrue($admin->can('users.manage'));
        $this->assertTrue($admin->can('support.grant'));
        $this->assertFalse($admin->can('platform.manage_tenants'));
        $this->assertTrue($customer->can('users.manage'));
        $this->assertFalse($customer->can('support.grant'));
        $this->assertTrue($reader->can('organizations.view'));
        $this->assertFalse($reader->can('users.view'));
        $this->assertFalse($reader->can('users.manage'));
        $this->assertTrue($sysadmin->can('platform.manage_tenants'));
        $this->assertFalse($sysadmin->can('users.manage'), 'Plattformadministratoren haben keine Mandantenrechte');
    }

    public function test_plattformrechte_nur_fuer_plattformadministratoren(): void
    {
        $admin = $this->userWith($this->a, SystemRole::TenantAdmin);
        $this->actingAsSystem();
        $platformRole = Role::query()->where('key', 'system_admin')->firstOrFail();
        $admin->roles()->attach($platformRole->id);
        $this->actingInTenant($this->a);
        $admin->forgetPermissionCache();
        $this->assertFalse($admin->can('platform.manage_tenants'));
    }

    public function test_standardrollen_sind_schreibgeschuetzt(): void
    {
        $this->actingInTenant($this->a);
        $role = Role::query()->where('key', 'technician')->firstOrFail();
        $this->expectException(TenantViolation::class);
        $role->update(['is_system' => false]);
    }

    public function test_mandanteneigene_rolle_aus_bausteinen(): void
    {
        $admin = $this->userWith($this->a, SystemRole::TenantAdmin);
        $role = $this->manager()->create($admin, 'Prüfleiter', ['users.view', 'audit.view']);
        $helper = $this->userWith($this->a, SystemRole::ReadOnly);
        $this->manager()->assign($admin, $helper, $role);

        $this->assertTrue($helper->can('audit.view'));
        $this->assertTrue($helper->can('users.view'));
        $this->assertSame('Prüfleiter', $role->displayName());
    }

    public function test_eigene_rollen_sind_mandantengetrennt(): void
    {
        $adminA = $this->userWith($this->a, SystemRole::TenantAdmin);
        $role = $this->manager()->create($adminA, 'Nur A', ['users.view']);

        $this->actingInTenant($this->b);
        $this->assertFalse(Role::query()->whereKey($role->id)->exists());
        $this->assertNull(Role::query()->find($role->id));
        $this->assertSame(9, Role::query()->where('is_system', true)->count(), 'Standardrollen sind für alle sichtbar');
    }

    public function test_keine_rechteausweitung(): void
    {
        $customer = $this->userWith($this->a, SystemRole::CustomerAdmin);
        $this->expectException(AuthorizationException::class);
        $this->manager()->create($customer, 'Zu viel', ['support.grant']);
    }

    public function test_zuweisung_ueber_eigene_rechte_hinaus_ist_verboten(): void
    {
        $customer = $this->userWith($this->a, SystemRole::CustomerAdmin);
        $target = $this->userWith($this->a, SystemRole::ReadOnly);
        $tenantAdminRole = Role::query()->where('key', 'tenant_admin')->firstOrFail();
        $this->expectException(AuthorizationException::class);
        $this->manager()->assign($customer, $target, $tenantAdminRole);
    }

    public function test_plattformrolle_nicht_an_mandantenbenutzer(): void
    {
        $admin = $this->userWith($this->a, SystemRole::TenantAdmin);
        $target = $this->userWith($this->a, SystemRole::ReadOnly);
        $platformRole = Role::query()->where('key', 'system_admin')->firstOrFail();
        $this->expectException(AuthorizationException::class);
        $this->manager()->assign($admin, $target, $platformRole);
    }

    public function test_benutzer_fremder_mandant_nicht_zuweisbar(): void
    {
        $adminA = $this->userWith($this->a, SystemRole::TenantAdmin);
        $userB = $this->userWith($this->b, SystemRole::ReadOnly);
        $this->actingInTenant($this->a);
        $role = Role::query()->where('key', 'read_only')->firstOrFail();
        $this->expectException(TenantViolation::class);
        $this->manager()->assign($adminA, $userB, $role);
    }

    public function test_letzter_mandantenadministrator_bleibt(): void
    {
        $admin = $this->userWith($this->a, SystemRole::TenantAdmin);
        $role = Role::query()->where('key', 'tenant_admin')->firstOrFail();
        $this->expectException(ValidationException::class);
        $this->manager()->revoke($admin, $admin, $role);
    }

    public function test_rolle_in_benutzung_nicht_loeschbar_und_standardrolle_nicht_aenderbar(): void
    {
        $admin = $this->userWith($this->a, SystemRole::TenantAdmin);
        $role = $this->manager()->create($admin, 'Temp', ['users.view']);
        $this->manager()->assign($admin, $this->userWith($this->a, SystemRole::ReadOnly), $role);
        try {
            $this->manager()->delete($admin, $role);
            $this->fail('Löschen trotz Zuweisung');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $system = Role::query()->where('key', 'technician')->firstOrFail();
        $this->expectException(AuthorizationException::class);
        $this->manager()->update($admin, $system, 'X', null);
    }

    public function test_doppelter_rollenname_und_unbekannte_berechtigung(): void
    {
        $admin = $this->userWith($this->a, SystemRole::TenantAdmin);
        $this->manager()->create($admin, 'Eins', ['users.view']);
        try {
            $this->manager()->create($admin, 'eins', ['users.view']);
            $this->fail('Doppelter Name');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $this->expectException(ValidationException::class);
        $this->manager()->create($admin, 'Zwei', ['gibt.es.nicht']);
    }

    public function test_neue_berechtigung_per_manifest_registrierbar(): void
    {
        $registry = new PermissionRegistry([new ArrayManifest('devices', ['view', 'edit'], ['technician' => ['view', 'edit'], 'read_only' => ['view']])]);
        $this->assertTrue($registry->has('devices.edit'));
        $this->assertSame(['devices.edit', 'devices.view'], $registry->defaultsFor(SystemRole::Technician));
        $this->assertSame([], $registry->defaultsFor(SystemRole::Employee));

        $this->app->instance(PermissionRegistry::class, $registry);
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $tech = Role::query()->where('key', 'technician')->firstOrFail();
        $this->assertEqualsCanonicalizing(['devices.edit', 'devices.view'], $tech->permissionKeys());
    }

    public function test_manifest_wird_validiert(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PermissionRegistry([new ArrayManifest('devices', ['view'], ['technician' => ['edit']])]);
    }

    public function test_doppelte_berechtigung_wird_abgelehnt(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PermissionRegistry([new ArrayManifest('x', ['view']), new ArrayManifest('x', ['view'])]);
    }

    public function test_gate_ist_fuer_jede_berechtigung_definiert(): void
    {
        foreach (app(PermissionRegistry::class)->keys() as $key) {
            $this->assertTrue(Gate::has($key), $key);
        }
    }

    public function test_sprachdateien_decken_katalog_und_rollen_ab(): void
    {
        foreach (['de', 'en', 'ru', 'tr'] as $loc) {
            foreach (SystemRole::cases() as $role) {
                $this->assertNotSame('roles.'.$role->value, trans('roles.'.$role->value, [], $loc), "$loc roles.{$role->value}");
            }
            foreach (app(PermissionRegistry::class)->keys() as $key) {
                $k = 'permissions.'.str_replace('.', '_', $key);
                $this->assertNotSame($k, trans($k, [], $loc), "$loc $k");
            }
        }
    }
}
