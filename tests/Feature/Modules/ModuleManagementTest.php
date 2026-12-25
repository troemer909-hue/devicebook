<?php

namespace Tests\Feature\Modules;

use App\Authorization\ArrayManifest;
use App\Enums\OperatingMode;
use App\Enums\SystemRole;
use App\Models\License;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\LicenseManager;
use App\Modules\ModuleDefinition;
use App\Modules\ModuleManager;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithModules;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Support\Modules\AlphaManifest;
use Tests\Support\Modules\BetaManifest;
use Tests\Support\Modules\GammaManifest;
use Tests\TestCase;

class ModuleManagementTest extends TestCase
{
    use InteractsWithModules, InteractsWithTenancy, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useModules([AlphaManifest::class, BetaManifest::class, GammaManifest::class]);
        $this->actingAsSystem();
        $this->tenant = Tenant::factory()->create();
        $this->admin = $this->userIn($this->tenant, SystemRole::TenantAdmin);
        $this->platform = User::factory()->create(['tenant_id' => null, 'is_platform_admin' => true]);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function userIn(Tenant $tenant, SystemRole $role): User
    {
        $u = User::factory()->create(['tenant_id' => $tenant->id, 'organization_scope' => 'all']);
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);

        return $u->fresh();
    }

    private function license(Tenant $tenant, string $plan = 'voll', $expires = null): void
    {
        app(LicenseManager::class)->assign($this->platform, $tenant, $plan, null, $expires);
    }

    private function api(User $user, string $method, string $uri, array $data = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $user->unsetRelation('tenant');
        $user->forgetPermissionCache(); // jede Anfrage lädt den Benutzer neu; hier ist es dieselbe Instanz

        return $this->actingAs($user, 'web')->json($method, $uri, $data);
    }

    private function entries(array $overview): array
    {
        return array_column($overview, null, 'name');
    }

    // ---- Register ----

    public function test_register_lehnt_zyklen_unbekannte_und_doppelte_module_ab(): void
    {
        $mk = fn (string $name, array $deps) => new class($name, $deps) extends ArrayManifest implements ModuleDefinition
        {
            public function __construct(string $name, private array $deps)
            {
                parent::__construct($name, ['view']);
            }

            public function version(): string
            {
                return '1.0.0';
            }

            public function dependencies(): array
            {
                return $this->deps;
            }

            public function events(): array
            {
                return [];
            }

            public function isServiceOnly(): bool
            {
                return false;
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Zyklische Modulabhängigkeit: a → b → c → a');
        new ModuleRegistry([[$mk('a', ['b']), false], [$mk('b', ['c']), false], [$mk('c', ['a']), false]]);
    }

    public function test_register_selbstabhaengigkeit_unbekannt_doppelt_und_kern_von_optional(): void
    {
        $def = fn (string $name, array $deps) => new class($name, $deps) extends ArrayManifest implements ModuleDefinition
        {
            public function __construct(string $name, private array $deps)
            {
                parent::__construct($name, ['view']);
            }

            public function version(): string
            {
                return '1.0.0';
            }

            public function dependencies(): array
            {
                return $this->deps;
            }

            public function events(): array
            {
                return [];
            }

            public function isServiceOnly(): bool
            {
                return false;
            }
        };
        foreach ([
            'Selbstbezug' => [[$def('a', ['a']), false]],
            'unbekannt' => [[$def('a', ['x']), false]],
            'doppelt' => [[$def('a', []), false], [$def('a', []), false]],
            'Kern von optional' => [[$def('k', ['o']), true], [$def('o', []), false]],
        ] as $label => $entries) {
            try {
                new ModuleRegistry($entries);
                $this->fail("$label wurde nicht abgelehnt");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // gültig: optionales Modul darf vom Kern abhängen
        $this->assertCount(2, (new ModuleRegistry([[$def('k', []), true], [$def('o', ['k']), false]]))->all());
    }

    public function test_register_enthaelt_kern_und_optionale_module_mit_metadaten(): void
    {
        $registry = app(ModuleRegistry::class);
        $this->assertTrue($registry->get('users')->core);
        $beta = $registry->get('beta');
        $this->assertFalse($beta->core);
        $this->assertSame(['alpha'], $beta->dependencies);
        $this->assertSame('2.0.0', $beta->version);
        $this->assertSame(['beta.created'], $beta->events);
        $this->assertSame(['beta.view', 'beta.manage'], $beta->permissions);
        $this->assertSame(['beta'], $registry->dependentsOf('alpha'));
        $this->assertSame('beta', $registry->moduleOfPermission('beta.view'));
    }

    // ---- Aktivierung ----

    public function test_aktivierung_prueft_abhaengigkeiten(): void
    {
        $this->actingAsSystem();
        $this->license($this->tenant);
        $this->context()->leaveSystem();
        $this->context()->set($this->tenant->id);
        $m = app(ModuleManager::class);

        try {
            $m->enable($this->admin, 'beta');
            $this->fail('beta ohne alpha darf nicht aktiv werden');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('alpha', $e->errors()['module'][0]);
        }
        $m->enable($this->admin, 'alpha');
        $m->enable($this->admin, 'beta');
        $this->assertEqualsCanonicalizing(['alpha', 'beta'], array_values(array_intersect($m->enabledModules($this->tenant->id), ['alpha', 'beta'])));

        try {
            $m->disable($this->admin, 'alpha');
            $this->fail('alpha wird noch von beta gebraucht');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('beta', $e->errors()['module'][0]);
        }
        $m->disable($this->admin, 'beta');
        $m->disable($this->admin, 'alpha');
        $this->assertSame([], array_intersect($m->enabledModules($this->tenant->id), ['alpha', 'beta']));
    }

    public function test_kernmodule_und_unbekannte_module_sind_nicht_aenderbar(): void
    {
        $this->context()->set($this->tenant->id);
        $m = app(ModuleManager::class);
        foreach (['users', 'unbekannt'] as $name) {
            try {
                $m->enable($this->admin, $name);
                $this->fail($name);
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertTrue($m->isEnabled($this->tenant->id, 'users'));
    }

    public function test_deaktiviertes_modul_liefert_404_und_fehlt_in_berechtigungen_und_navigation(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'tenant.context', 'access:authenticated', 'module:alpha', 'can:alpha.view'])
            ->get('/api/_test/alpha', fn () => ['ok' => true]);

        $this->actingAsSystem();
        $this->license($this->tenant);
        $this->context()->leaveSystem();

        // nicht aktiviert
        $this->api($this->admin, 'GET', '/api/_test/alpha')->assertNotFound();
        $me = $this->api($this->admin, 'GET', '/api/v1/me')->assertOk()->json('data');
        $this->assertNotContains('alpha', $me['modules']);
        $this->assertNotContains('alpha.view', $me['permissions']);

        // aktiviert
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertOk();
        $this->api($this->admin, 'GET', '/api/_test/alpha')->assertOk();
        $me = $this->api($this->admin, 'GET', '/api/v1/me')->json('data');
        $this->assertContains('alpha', $me['modules']);
        $this->assertContains('alpha.view', $me['permissions']);

        // wieder deaktiviert
        $this->api($this->admin, 'POST', '/api/v1/modules/disable', ['module' => 'alpha'])->assertOk();
        $this->api($this->admin, 'GET', '/api/_test/alpha')->assertNotFound();
        $this->assertNotContains('alpha.view', $this->api($this->admin, 'GET', '/api/v1/me')->json('data.permissions'));
    }

    public function test_ohne_lizenz_kann_das_modul_nicht_aktiviert_werden(): void
    {
        $r = $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertStatus(422);
        $this->assertStringContainsString('Lizenz', $r->json('errors.module.0'));

        $row = $this->entries($this->api($this->admin, 'GET', '/api/v1/modules')->json('data'))['alpha'];
        $this->assertSame('not_licensed', $row['reason']);
        $this->assertFalse($row['available']);
    }

    public function test_lizenz_ablauf_und_verlaengerung(): void
    {
        $this->actingAsSystem();
        $this->license($this->tenant, 'voll', now()->addDays(10));
        $this->context()->leaveSystem();
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertOk();
        Route::middleware(['api', 'auth:sanctum', 'tenant.context', 'access:authenticated', 'module:alpha'])->get('/api/_test/alpha', fn () => ['ok' => true]);
        $this->api($this->admin, 'GET', '/api/_test/alpha')->assertOk();

        // Ablauf: Modul ist nicht mehr wirksam, die Aktivierung bleibt gespeichert
        $this->travel(11)->days();
        $this->api($this->admin, 'GET', '/api/_test/alpha')->assertNotFound();
        $this->assertNotContains('alpha.view', $this->api($this->admin, 'GET', '/api/v1/me')->json('data.permissions'));
        $this->assertSame('not_licensed', $this->entries($this->api($this->admin, 'GET', '/api/v1/modules')->json('data'))['alpha']['reason']);
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'beta'])->assertStatus(422);

        // Verlängerung: ohne erneute Aktivierung wieder wirksam
        $this->actingAsSystem();
        app(LicenseManager::class)->renew($this->platform, $this->tenant, now()->addYear());
        $this->context()->leaveSystem();
        $this->api($this->admin, 'GET', '/api/_test/alpha')->assertOk();
        $this->assertContains('alpha.view', $this->api($this->admin, 'GET', '/api/v1/me')->json('data.permissions'));

        // unbefristet
        $this->actingAsSystem();
        app(LicenseManager::class)->renew($this->platform, $this->tenant, null);
        $this->context()->leaveSystem();
        $this->travel(5)->years();
        $this->api($this->admin, 'GET', '/api/_test/alpha')->assertOk();
    }

    public function test_lizenz_beginn_in_der_zukunft_gilt_noch_nicht(): void
    {
        $this->actingAsSystem();
        app(LicenseManager::class)->assign($this->platform, $this->tenant, 'voll', now()->addDays(3));
        $this->context()->leaveSystem();
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertStatus(422);
        $this->travel(4)->days();
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertOk();
    }

    public function test_lizenzpaket_und_ausdrueckliche_module(): void
    {
        $this->actingAsSystem();
        $basis = app(LicenseManager::class)->assign($this->platform, $this->tenant, 'basis');
        $this->assertSame([], $basis->features->pluck('feature')->all());
        $voll = app(LicenseManager::class)->assign($this->platform, $this->tenant, 'voll');
        $this->assertEqualsCanonicalizing(['alpha', 'beta', 'gamma'], $voll->features->pluck('feature')->all());
        $this->assertSame(1, License::query()->count(), 'eine Lizenz je Mandant');
        $eigen = app(LicenseManager::class)->assign($this->platform, $this->tenant, 'basis', null, null, ['alpha']);
        $this->assertSame(['alpha'], $eigen->features->pluck('feature')->all());

        foreach ([['plan' => 'gibtsnicht'], ['features' => ['users']], ['features' => ['unbekannt']]] as $bad) {
            try {
                app(LicenseManager::class)->assign($this->platform, $this->tenant, $bad['plan'] ?? 'basis', null, null, $bad['features'] ?? null);
                $this->fail('ungültig: '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(ValidationException::class);
        app(LicenseManager::class)->assign($this->platform, $this->tenant, 'voll', now(), now()->subDay());
    }

    public function test_eigenbetrieb_blendet_service_module_aus(): void
    {
        $this->actingAsSystem();
        $this->license($this->tenant);
        $this->context()->leaveSystem();
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'gamma'])->assertOk();

        $this->actingAsSystem();
        $this->tenant->update(['operating_mode' => OperatingMode::OwnOperation]);
        $this->context()->leaveSystem();
        $this->assertNotContains('gamma', $this->api($this->admin, 'GET', '/api/v1/me')->json('data.modules'));
        $row = $this->entries($this->api($this->admin, 'GET', '/api/v1/modules')->json('data'))['gamma'];
        $this->assertSame('service_only', $row['reason']);
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'gamma'])->assertStatus(422);
        $this->assertSame('own_operation', $this->api($this->admin, 'GET', '/api/v1/me')->json('data.tenant.operating_mode'));
    }

    // ---- Rechte und Isolation ----

    public function test_nur_mit_settings_manage_aenderbar_und_mit_settings_view_lesbar(): void
    {
        $this->actingAsSystem();
        $this->license($this->tenant);
        $employee = $this->userIn($this->tenant, SystemRole::Employee);
        $customerAdmin = $this->userIn($this->tenant, SystemRole::CustomerAdmin);
        $this->context()->leaveSystem();

        $this->api($employee, 'GET', '/api/v1/modules')->assertForbidden();
        $this->api($employee, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertForbidden();
        $this->api($customerAdmin, 'GET', '/api/v1/modules')->assertOk();
        $this->api($customerAdmin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertForbidden();
        $this->api($this->platform, 'GET', '/api/v1/modules')->assertForbidden();
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', [])->assertStatus(422);
    }

    public function test_modulliste_zeigt_nur_den_eigenen_mandanten(): void
    {
        $this->actingAsSystem();
        $other = Tenant::factory()->create();
        $otherAdmin = $this->userIn($other, SystemRole::TenantAdmin);
        $this->license($this->tenant);
        $this->license($other, 'basis');
        $this->context()->leaveSystem();
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertOk();

        $mine = $this->entries($this->api($this->admin, 'GET', '/api/v1/modules')->json('data'));
        $theirs = $this->entries($this->api($otherAdmin, 'GET', '/api/v1/modules')->json('data'));
        $this->assertTrue($mine['alpha']['enabled']);
        $this->assertFalse($theirs['alpha']['enabled']);
        $this->assertSame('not_licensed', $theirs['alpha']['reason']);
    }

    public function test_aktivierung_wirkt_nur_im_eigenen_mandanten(): void
    {
        $this->actingAsSystem();
        $other = Tenant::factory()->create();
        $otherAdmin = $this->userIn($other, SystemRole::TenantAdmin);
        $this->license($this->tenant);
        $this->license($other);
        $this->context()->leaveSystem();

        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertOk();
        $this->assertNotContains('alpha', $this->api($otherAdmin, 'GET', '/api/v1/me')->json('data.modules'), 'Aktivierung gilt nicht für andere Mandanten');
        $this->api($otherAdmin, 'POST', '/api/v1/modules/disable', ['module' => 'alpha'])->assertOk();
        $this->assertContains('alpha', $this->api($this->admin, 'GET', '/api/v1/me')->json('data.modules'), 'Deaktivierung im anderen Mandanten lässt diesen unberührt');
    }

    public function test_aktivierung_wird_protokolliert(): void
    {
        $this->actingAsSystem();
        $this->license($this->tenant);
        $this->context()->leaveSystem();
        $this->api($this->admin, 'POST', '/api/v1/modules/enable', ['module' => 'alpha'])->assertOk();
        $this->api($this->admin, 'POST', '/api/v1/modules/disable', ['module' => 'alpha'])->assertOk();
        $events = $this->api($this->admin, 'GET', '/api/v1/audit-events?event_types[]=module.enabled&event_types[]=module.disabled&event_types[]=license.assigned')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['module.enabled', 'module.disabled', 'license.assigned'], array_column($events, 'event'));
    }
}
