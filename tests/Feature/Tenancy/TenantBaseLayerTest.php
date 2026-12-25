<?php

namespace Tests\Feature\Tenancy;

use App\Models\Organization;
use App\Models\Tenant;
use App\Tenancy\MissingTenantContext;
use App\Tenancy\TenantAwareJob;
use App\Tenancy\TenantViolation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Support\TenantTestDevice;
use Tests\TestCase;

/** Übernahme der Umgehungstests aus dem Spike (ADR 0002) auf die produktive Basisschicht. */
class TenantBaseLayerTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, TenantTestDevice> */
    private array $dev = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('tenant_test_devices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('tenant_id')->index();
            $t->uuid('organization_id')->index();
            $t->string('name');
            $t->integer('price')->default(0);
        });

        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        foreach ([['a1', $this->a], ['a2', $this->a], ['b1', $this->b]] as [$name, $tenant]) {
            $this->org[$name] = Organization::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
            $this->dev[$name] = TenantTestDevice::create([
                'tenant_id' => $tenant->id, 'organization_id' => $this->org[$name]->id, 'name' => "dev-$name", 'price' => 100,
            ]);
        }
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    public function test_ohne_kontext_wird_der_zugriff_verweigert(): void
    {
        $this->expectException(MissingTenantContext::class);
        TenantTestDevice::query()->get();
    }

    public function test_auch_organisationen_selbst_sind_ohne_kontext_gesperrt(): void
    {
        $this->expectException(MissingTenantContext::class);
        Organization::query()->get();
    }

    public function test_mandant_sieht_nur_eigene_daten_auch_bei_id_zugriff(): void
    {
        $this->actingInTenant($this->a);
        $this->assertEqualsCanonicalizing(['dev-a1', 'dev-a2'], TenantTestDevice::pluck('name')->all());
        $this->assertNull(TenantTestDevice::find($this->dev['b1']->id));
        $this->assertEqualsCanonicalizing(['a1', 'a2'], Organization::pluck('name')->all());
        $this->expectException(ModelNotFoundException::class);
        TenantTestDevice::findOrFail($this->dev['b1']->id);
    }

    public function test_route_model_binding_liefert_404_fuer_fremde_ids(): void
    {
        Route::bind('device', fn ($id) => TenantTestDevice::findOrFail($id));
        Route::middleware('api')->get('/api/_test/devices/{device}', fn (TenantTestDevice $device) => $device->name);
        $this->actingInTenant($this->a);
        $this->getJson('/api/_test/devices/'.$this->dev['a1']->id)->assertOk();
        $this->getJson('/api/_test/devices/'.$this->dev['b1']->id)->assertNotFound();
    }

    public function test_aggregationen_und_beziehungen_sind_begrenzt(): void
    {
        $this->actingInTenant($this->a);
        $this->assertSame(2, TenantTestDevice::count());
        $this->assertEquals(200, TenantTestDevice::sum('price'));
        $this->assertCount(2, $this->a->organizations);
        $this->assertCount(0, $this->b->organizations, 'Beziehung eines fremden Mandanten liefert nichts');
    }

    public function test_zugewiesene_kunden_begrenzen_sicht_und_schreibzugriff(): void
    {
        $this->actingInTenant($this->a, [$this->org['a1']->id]);
        $this->assertSame(['dev-a1'], TenantTestDevice::pluck('name')->all());
        $this->assertSame(['a1'], Organization::pluck('name')->all());
        $this->expectException(TenantViolation::class);
        TenantTestDevice::create(['name' => 'x', 'organization_id' => $this->org['a2']->id]);
    }

    public function test_anlegen_setzt_mandant_und_lehnt_fremde_ab(): void
    {
        $this->actingInTenant($this->a);
        $d = TenantTestDevice::create(['name' => 'neu', 'organization_id' => $this->org['a1']->id]);
        $this->assertSame($this->a->id, $d->tenant_id);
        $this->expectException(TenantViolation::class);
        TenantTestDevice::create(['name' => 'böse', 'tenant_id' => $this->b->id, 'organization_id' => $this->org['b1']->id]);
    }

    public function test_tenant_id_kann_nicht_umgehaengt_werden(): void
    {
        $this->actingInTenant($this->a);
        $d = TenantTestDevice::first();
        $d->tenant_id = $this->b->id;
        try {
            $d->save();
            $this->fail('Umhängen hätte scheitern müssen');
        } catch (TenantViolation) {
            $this->assertTrue(true);
        }
        $this->expectException(TenantViolation::class);
        TenantTestDevice::query()->update(['tenant_id' => $this->b->id]);
    }

    public function test_massen_insert_und_upsert_sind_gesichert(): void
    {
        $this->actingInTenant($this->a);
        try {
            TenantTestDevice::insert([['id' => (string) Str::uuid(), 'name' => 'm', 'tenant_id' => $this->b->id, 'organization_id' => $this->org['b1']->id]]);
            $this->fail('Massen-Insert in fremden Mandanten möglich');
        } catch (TenantViolation) {
            $this->assertTrue(true);
        }
        TenantTestDevice::insert([['id' => (string) Str::uuid(), 'name' => 'ok', 'organization_id' => $this->org['a1']->id]]);
        $this->assertSame($this->a->id, TenantTestDevice::where('name', 'ok')->value('tenant_id'));
        $this->expectException(TenantViolation::class);
        TenantTestDevice::upsert([['id' => $this->dev['a1']->id, 'name' => 'u']], ['id'], ['name']);
    }

    public function test_systemkontext_ist_explizit(): void
    {
        $count = $this->context()->runAsSystem('Test', fn () => TenantTestDevice::count());
        $this->assertSame(3, $count);
        $this->expectException(MissingTenantContext::class);
        TenantTestDevice::count();
    }

    public function test_queue_job_stellt_kontext_wieder_her_und_raeumt_auf(): void
    {
        $this->actingInTenant($this->b);
        $job = new class
        {
            use TenantAwareJob;

            public static array $seen = [];

            public function handle(): void
            {
                self::$seen = TenantTestDevice::pluck('name')->all();
            }
        };
        $job->captureTenant();
        $this->actingInTenant($this->a); // Worker hat anderen Kontext

        $job->middleware()[0]($job, fn () => $job->handle());

        $this->assertSame(['dev-b1'], $job::$seen);
        $this->assertSame($this->a->id, $this->context()->tenantId());
    }

    public function test_job_ohne_kontext_scheitert_statt_alles_zu_lesen(): void
    {
        $job = new class
        {
            use TenantAwareJob;
        };
        $this->expectException(MissingTenantContext::class);
        $job->middleware()[0]($job, fn () => TenantTestDevice::count());
    }

    public function test_kontext_wird_zwischen_anfragen_zurueckgesetzt(): void
    {
        $this->actingInTenant($this->a);
        $before = $this->context();
        $this->app->forgetScopedInstances();
        $this->assertNotSame($before, $this->context());
        $this->assertFalse($this->context()->hasTenant());
    }
}
