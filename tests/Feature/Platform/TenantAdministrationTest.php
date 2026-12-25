<?php

namespace Tests\Feature\Platform;

use App\Audit\AuditEvent;
use App\Enums\OperatingMode;
use App\Enums\OrganizationType;
use App\Enums\SystemRole;
use App\Enums\TenantStatus;
use App\Models\License;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Tenancy\MissingTenantContext;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithModules;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Concerns\SimulatesSpaBrowser;
use Tests\Support\Modules\AlphaManifest;
use Tests\TestCase;

class TenantAdministrationTest extends TestCase
{
    use InteractsWithModules, InteractsWithTenancy, RefreshDatabase, SimulatesSpaBrowser;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useModules([AlphaManifest::class]);
        $this->actingAsSystem();
        $this->platform = User::factory()->create(['tenant_id' => null, 'is_platform_admin' => true, 'email' => 'plattform@example.test']);
        $this->platform->roles()->attach(Role::query()->where('key', 'system_admin')->firstOrFail()->id);
        $this->platform = $this->platform->fresh();
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function api(User $user, string $method, string $uri, array $data = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $user->forgetPermissionCache();

        return $this->actingAs($user, 'web')->json($method, $uri, $data);
    }

    private function newTenantData(array $override = []): array
    {
        return array_merge([
            'name' => 'Muster Service GmbH', 'default_locale' => 'tr', 'plan' => 'voll',
            'admin_name' => 'Erika Muster', 'admin_email' => 'erika@muster.example.test',
        ], $override);
    }

    public function test_anlage_erzeugt_standardeinstellungen_lizenz_und_einladung(): void
    {
        Notification::fake();
        $r = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData())->assertCreated();
        $id = $r->json('data.id');
        $this->assertSame('muster-service-gmbh', $r->json('data.slug'));
        $this->assertSame('active', $r->json('data.status'));
        $this->assertSame('service', $r->json('data.operating_mode'));
        $this->assertSame('voll', $r->json('data.license.plan'));
        $this->assertTrue($r->json('data.license.valid'));

        $this->context()->clear();
        $this->actingInTenant($id);
        // Standardeinstellungen
        $settings = TenantSetting::query()->pluck('value', 'key')->all();
        $defaults = config('tenant.defaults');
        ksort($settings);
        ksort($defaults);
        $this->assertSame($defaults, $settings);
        // erster Mandantenadministrator: eingeladen, Rolle tenant_admin, Sprache des Mandanten, Zugriff auf alle Kunden
        $admin = User::query()->where('email', 'erika@muster.example.test')->sole();
        $this->assertSame('invited', $admin->status->value);
        $this->assertSame('all', $admin->organization_scope->value);
        $this->assertSame('tr', $admin->locale->value);
        $this->assertTrue($admin->hasPermission('users.manage'), 'Standardrolle wirksam');
        $this->assertTrue($admin->hasPermission('settings.manage'));
        $this->assertSame(['tenant_admin'], $admin->roles()->pluck('key')->all());
        Notification::assertSentTo($admin, InvitationNotification::class, fn ($n) => $n->locale === 'tr');
        // Standardrollen stehen dem Mandanten zur Verfügung
        $this->assertEqualsCanonicalizing(array_map(fn ($c) => $c->value, SystemRole::cases()), Role::query()->pluck('key')->all());
        // keine Kunden im Servicebetrieb
        $this->assertSame(0, Organization::query()->count());
    }

    public function test_eigenbetrieb_erhaelt_die_organisation_eigener_betrieb(): void
    {
        Notification::fake();
        $id = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData(['operating_mode' => 'own_operation', 'plan' => null]))->assertCreated()->json('data.id');
        $this->actingInTenant($id);
        $orgs = Organization::query()->get();
        $this->assertCount(1, $orgs);
        $this->assertSame(OrganizationType::OwnOperation, $orgs[0]->type);
        $this->assertNull($this->api($this->platform, 'GET', "/api/v1/platform/tenants/$id")->json('data.license'));
    }

    public function test_anlage_wird_validiert(): void
    {
        Notification::fake();
        $this->api($this->platform, 'POST', '/api/v1/platform/tenants', [])->assertStatus(422)->assertJsonValidationErrors(['name', 'admin_name', 'admin_email']);
        $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData(['plan' => 'gibtsnicht', 'country' => 'FR', 'operating_mode' => 'x', 'default_locale' => 'xx']))
            ->assertStatus(422)->assertJsonValidationErrors(['plan', 'country', 'operating_mode', 'default_locale']);
        $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData())->assertCreated();
        $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData(['name' => 'Anderer', 'admin_email' => 'erika@muster.example.test']))->assertStatus(422)->assertJsonValidationErrors(['admin_email']);
        // gleiche Namen erhalten eine eindeutige Kennung
        $second = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData(['admin_email' => 'zweite@muster.example.test']))->assertCreated();
        $this->assertNotSame('muster-service-gmbh', $second->json('data.slug'));
        $this->assertStringStartsWith('muster-service-gmbh-', $second->json('data.slug'));
    }

    public function test_liste_nur_fuer_plattformverwaltung_und_ohne_mandantendaten(): void
    {
        Notification::fake();
        $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData())->assertCreated();
        $list = $this->api($this->platform, 'GET', '/api/v1/platform/tenants')->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertSame(['id', 'name', 'slug', 'default_locale', 'country', 'status', 'operating_mode', 'created_at', 'license'], array_keys($list->json('data.0')));
        $this->assertStringNotContainsString('erika@muster', $list->getContent(), 'keine Benutzerdaten in der Mandantenliste');

        $tenant = Tenant::query()->first();
        $this->actingAsSystem();
        $tenantAdmin = User::factory()->create(['tenant_id' => $tenant->id]);
        $tenantAdmin->roles()->attach(Role::query()->where('key', 'tenant_admin')->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->api($tenantAdmin->fresh(), 'GET', '/api/v1/platform/tenants')->assertForbidden();
        $this->api($tenantAdmin->fresh(), 'GET', "/api/v1/platform/tenants/{$tenant->id}")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson('/api/v1/platform/tenants')->assertUnauthorized();
    }

    public function test_systemadministrator_kann_mandantendaten_nicht_lesen(): void
    {
        Notification::fake();
        $id = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData(['operating_mode' => 'own_operation']))->assertCreated()->json('data.id');
        $this->actingInTenant($id);
        $orgId = Organization::query()->value('id');
        $userId = User::query()->value('id');
        $this->context()->clear();

        foreach (['/api/v1/organizations', '/api/v1/audit-events', '/api/v1/audit-events/export', '/api/v1/modules'] as $uri) {
            $this->api($this->platform, 'GET', $uri)->assertForbidden();
        }
        $this->api($this->platform, 'DELETE', "/api/v1/users/$userId/mfa")->assertForbidden();
        $me = $this->api($this->platform, 'GET', '/api/v1/me')->assertOk()->json('data');
        $this->assertNull($me['tenant']);
        $this->assertSame([], array_values(array_filter($me['permissions'], fn ($p) => ! str_starts_with($p, 'platform.'))), 'nur Plattformrechte');

        // Auch im Code: ohne Mandantenkontext scheitert jeder Zugriff auf Mandantendaten
        $this->context()->clear();
        $this->expectException(MissingTenantContext::class);
        Organization::query()->whereKey($orgId)->get();
    }

    public function test_stammdaten_aendern(): void
    {
        Notification::fake();
        $id = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData())->assertCreated()->json('data.id');
        $r = $this->api($this->platform, 'PATCH', "/api/v1/platform/tenants/$id", ['name' => 'Neu GmbH', 'default_locale' => 'en'])->assertOk();
        $this->assertSame(['Neu GmbH', 'en'], [$r->json('data.name'), $r->json('data.default_locale')]);
        $this->api($this->platform, 'PATCH', "/api/v1/platform/tenants/$id", ['default_locale' => 'xx'])->assertStatus(422);
        $this->assertSame('muster-service-gmbh', $r->json('data.slug'), 'Kennung bleibt stabil');
    }

    public function test_sperren_beendet_sitzungen_und_verhindert_zugriff(): void
    {
        config(['session.driver' => 'database']);
        Notification::fake();
        $id = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData())->assertCreated()->json('data.id');
        $this->actingInTenant($id);
        $admin = User::factory()->create(['tenant_id' => $id, 'email' => 'aktiv@muster.example.test']);
        $admin->roles()->attach(Role::query()->where('key', 'tenant_admin')->firstOrFail()->id);
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $admin->id, 'payload' => 'x', 'last_activity' => time()]);
        $this->context()->clear();
        $admin = $admin->fresh();

        $this->api($admin, 'GET', '/api/v1/me')->assertOk();
        $this->api($this->platform, 'POST', "/api/v1/platform/tenants/$id/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $admin->id)->count(), 'Sitzungen beendet');
        $this->api($admin->fresh(), 'GET', '/api/v1/me')->assertForbidden(); // bestehende Sitzung wirkt nicht mehr
        $login = $this->call_api('POST', '/api/v1/auth/login', ['email' => 'aktiv@muster.example.test', 'password' => UserFactory::PASSWORD]);
        $this->assertNotSame(200, $login->getStatusCode(), 'Anmeldung am gesperrten Mandanten scheitert');

        $this->api($this->platform, 'POST', "/api/v1/platform/tenants/$id/activate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->api($admin->fresh(), 'GET', '/api/v1/me')->assertOk();

        $this->actingAsSystem();
        $events = AuditEvent::query()->where('tenant_id', $id)->pluck('event')->all();
        $this->assertContains('tenant.created', $events);
        $this->assertContains('tenant.suspended', $events);
        $this->assertContains('tenant.activated', $events);
    }

    public function test_lizenz_zuweisen_und_verlaengern(): void
    {
        Notification::fake();
        $id = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData(['plan' => 'basis']))->assertCreated()->json('data.id');
        $r = $this->api($this->platform, 'PUT', "/api/v1/platform/tenants/$id/license", ['plan' => 'voll', 'expires_at' => now()->addMonth()->toDateTimeString()])->assertOk();
        $this->assertSame(['alpha'], $r->json('data.license.features'));
        $this->assertTrue($r->json('data.license.valid'));

        $this->api($this->platform, 'PUT', "/api/v1/platform/tenants/$id/license", ['plan' => 'gibtsnicht'])->assertStatus(422);
        $this->api($this->platform, 'PUT', "/api/v1/platform/tenants/$id/license", ['plan' => 'basis', 'features' => ['users']])->assertStatus(422);
        $this->api($this->platform, 'POST', "/api/v1/platform/tenants/$id/license/renew", ['expires_at' => now()->subDay()->toDateTimeString()])->assertStatus(422);
        $renewed = $this->api($this->platform, 'POST', "/api/v1/platform/tenants/$id/license/renew", ['expires_at' => null])->assertOk();
        $this->assertNull($renewed->json('data.license.expires_at'));

        $this->actingAsSystem();
        $this->assertSame(1, License::query()->count());
        $this->assertContains('license.assigned', AuditEvent::query()->where('tenant_id', $id)->pluck('event')->all());
    }

    public function test_weiteren_mandantenadministrator_einladen(): void
    {
        Notification::fake();
        $id = $this->api($this->platform, 'POST', '/api/v1/platform/tenants', $this->newTenantData())->assertCreated()->json('data.id');
        $this->api($this->platform, 'POST', "/api/v1/platform/tenants/$id/admins", ['name' => 'Zweiter Admin', 'email' => 'zweiter@muster.example.test', 'locale' => 'ru'])->assertStatus(202);
        $this->api($this->platform, 'POST', "/api/v1/platform/tenants/$id/admins", ['name' => 'Doppelt', 'email' => 'zweiter@muster.example.test'])->assertStatus(422);
        $this->actingInTenant($id);
        $second = User::query()->where('email', 'zweiter@muster.example.test')->sole();
        $this->assertSame('ru', $second->locale->value);
        Notification::assertSentTo($second, InvitationNotification::class, fn ($n) => $n->locale === 'ru');
        $this->assertSame(2, User::query()->count());
    }

    public function test_konsolenbefehle(): void
    {
        Notification::fake();
        $this->assertSame(0, Artisan::call('tenant:create', ['name' => 'Konsole Service', 'admin_name' => 'Kai Konsole', 'admin_email' => 'kai@konsole.example.test', '--plan' => 'voll', '--locale' => 'en']));
        $tenant = Tenant::query()->where('slug', 'konsole-service')->sole();
        $this->assertSame('en', $tenant->default_locale->value);
        $this->assertSame(1, Artisan::call('tenant:create', ['name' => 'Nochmal', 'admin_name' => 'Kai', 'admin_email' => 'kai@konsole.example.test']), 'Adresse schon vergeben');
        $this->assertSame(1, Artisan::call('tenant:create', ['name' => 'X', 'admin_name' => 'K', 'admin_email' => 'k2@konsole.example.test', '--plan' => 'gibtsnicht']));

        $this->assertSame(0, Artisan::call('tenant:status', ['slug' => 'konsole-service', 'action' => 'suspend']));
        $this->assertSame(TenantStatus::Suspended, $tenant->refresh()->status);
        $this->assertSame(0, Artisan::call('tenant:status', ['slug' => 'konsole-service', 'action' => 'activate']));
        $this->assertSame(1, Artisan::call('tenant:status', ['slug' => 'gibtsnicht', 'action' => 'suspend']));

        $this->assertSame(0, Artisan::call('license:assign', ['slug' => 'konsole-service', 'plan' => 'basis', '--expires' => now()->addYear()->toDateString()]));
        $this->assertSame(1, Artisan::call('license:assign', ['slug' => 'konsole-service', 'plan' => 'gibtsnicht']));
        $this->assertSame(OperatingMode::Service, $tenant->operating_mode);

        $this->assertSame(0, Artisan::call('platform:create-admin', ['name' => 'Paula Plattform', 'email' => 'paula@plattform.example.test']));
        $this->actingAsSystem();
        $paula = User::query()->where('email', 'paula@plattform.example.test')->sole();
        $this->assertTrue($paula->is_platform_admin);
        $this->assertNull($paula->tenant_id);
        $this->assertSame(['system_admin'], $paula->roles()->pluck('key')->all());
        Notification::assertSentTo($paula, InvitationNotification::class);
        $this->assertSame(1, Artisan::call('platform:create-admin', ['name' => 'Doppelt', 'email' => 'paula@plattform.example.test']));
    }
}
