<?php

namespace Tests\Feature\Devices;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Events\CounterReadingRecorded;
use App\Models\CounterReading;
use App\Models\Device;
use App\Models\FieldDefinition;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-066: Zählerstände. */
class CounterTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org['a1'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['a2'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function user(Tenant $t, SystemRole $role, array $orgs = []): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $orgs ? OrganizationScope::Assigned : OrganizationScope::All]);
        foreach ($orgs as $o) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->org[$o]->id]);
        }
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $u->fresh();
    }

    private function api(User $user, string $method, string $uri, array $data = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $user->unsetRelation('tenant');
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    private function dev(): string
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org['a1']);
        FieldDefinition::query()->create(['tenant_id' => $this->a->id, 'device_type_version_id' => $device->device_type_version_id, 'key' => 'name_text', 'type' => 'text', 'label' => 'Text', 'sort_order' => 2]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $device->id;
    }

    private function read(User $u, string $d, float $value, string $date, array $extra = [])
    {
        return $this->api($u, 'POST', "/api/v1/devices/$d/counter-readings", ['counter_key' => 'betriebsstunden', 'value' => $value, 'read_on' => $date, ...$extra]);
    }

    public function test_stand_erfassen_verlauf_und_aktueller_stand(): void
    {
        Event::fake([CounterReadingRecorded::class]);
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->read($tech, $d, 100, '2026-01-10')->assertCreated()->assertJsonPath('data.value', 100)->assertJsonPath('data.is_correction', false)->assertJsonPath('data.source', 'manual');
        $this->read($tech, $d, 250.5, '2026-02-10')->assertCreated();
        $this->read($tech, $d, 250.5, '2026-02-10')->assertCreated(); // gleicher Stand ist nicht rückläufig
        Event::assertDispatchedTimes(CounterReadingRecorded::class, 3);
        $hist = $this->api($tech, 'GET', "/api/v1/devices/$d/counter-readings")->assertOk()->json('data');
        $this->assertSame(['2026-02-10', '2026-02-10', '2026-01-10'], array_column($hist, 'read_on'));
        $cur = $this->api($tech, 'GET', "/api/v1/devices/$d/counters")->assertOk()->json('data');
        $this->assertCount(1, $cur);
        $this->assertEquals(250.5, $cur[0]['value']);
        $this->assertCount(3, $this->api($tech, 'GET', "/api/v1/devices/$d/counter-readings?counter_key=betriebsstunden")->json('data'));
        $this->assertCount(0, $this->api($tech, 'GET', "/api/v1/devices/$d/counter-readings?counter_key=anders")->json('data'));
    }

    public function test_rueckgang_wird_abgelehnt_und_nur_als_berichtigung_markiert_gespeichert(): void
    {
        Event::fake([CounterReadingRecorded::class]);
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->read($tech, $d, 100, '2026-01-10')->assertCreated();
        $this->read($tech, $d, 300, '2026-03-10')->assertCreated();
        // niedriger als der vorherige Stand
        $this->read($tech, $d, 90, '2026-02-01')->assertUnprocessable()->assertJsonValidationErrors(['value']);
        // höher als der nachfolgende Stand (Nachtrag zwischen zwei Ablesungen)
        $this->read($tech, $d, 350, '2026-02-01')->assertUnprocessable()->assertJsonValidationErrors(['value']);
        $this->read($tech, $d, 200, '2026-02-01')->assertCreated(); // Nachtrag dazwischen ist plausibel
        Event::assertDispatchedTimes(CounterReadingRecorded::class, 3);
        // Berichtigung: braucht Begründung, wird markiert und löst die Neuberechnung aus
        $this->read($tech, $d, 40, '2026-04-01', ['is_correction' => true])->assertUnprocessable()->assertJsonValidationErrors(['note']);
        $r = $this->read($tech, $d, 40, '2026-04-01', ['is_correction' => true, 'note' => 'Zähler getauscht'])->assertCreated()->assertJsonPath('data.is_correction', true)->assertJsonPath('data.note', 'Zähler getauscht');
        Event::assertDispatchedTimes(CounterReadingRecorded::class, 4);
        $this->assertEquals(40, $this->api($tech, 'GET', "/api/v1/devices/$d/counters")->json('data.0.value'), 'die Berichtigung ist der aktuelle Stand');
        $this->assertNotNull($r->json('data.id'));
    }

    public function test_validierung_zaehlerfeld_datum_und_unveraenderlichkeit(): void
    {
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->read($tech, $d, 1, '2026-01-10', ['counter_key' => 'name_text'])->assertUnprocessable()->assertJsonValidationErrors(['counter_key']);
        $this->read($tech, $d, 1, '2026-01-10', ['counter_key' => 'gibtsnicht'])->assertUnprocessable()->assertJsonValidationErrors(['counter_key']);
        $this->read($tech, $d, -5, '2026-01-10')->assertUnprocessable()->assertJsonValidationErrors(['value']);
        $this->read($tech, $d, 5, now()->addDay()->toDateString())->assertUnprocessable()->assertJsonValidationErrors(['read_on']);
        $this->read($tech, $d, 5, '10.01.2026')->assertUnprocessable()->assertJsonValidationErrors(['read_on']);
        $id = $this->read($tech, $d, 5, '2026-01-10')->assertCreated()->json('data.id');
        $this->actingAsSystem();
        $r = CounterReading::query()->findOrFail($id);
        foreach ([fn () => $r->update(['value' => 9]), fn () => $r->delete()] as $try) {
            try {
                $try();
                $this->fail('Zählerstand darf nicht geändert oder gelöscht werden');
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        // außer Betrieb genommene Geräte
        Device::query()->whereKey($d)->update(['decommissioned_on' => '2026-01-11']);
        $this->read($tech, $d, 6, '2026-01-12')->assertUnprocessable();
    }

    public function test_rechte_kunden_und_mandantentrennung(): void
    {
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->read($tech, $d, 10, '2026-01-10')->assertCreated();
        $this->read($this->user($this->a, SystemRole::ReadOnly), $d, 11, '2026-01-11')->assertForbidden();
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'GET', "/api/v1/devices/$d/counter-readings")->assertOk();
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'GET', "/api/v1/devices/$d/counter-readings")->assertNotFound();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/devices/$d/counters")->assertNotFound();
        $this->read($this->user($this->b, SystemRole::TenantAdmin), $d, 12, '2026-01-12')->assertNotFound();
    }

    public function test_zaehlerverlauf_geht_bei_der_uebergabe_mit(): void
    {
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->read($tech, $d, 10, '2026-01-10')->assertCreated();
        $this->actingAsSystem();
        $site = Site::factory()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org['a2']->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->api($admin, 'POST', "/api/v1/devices/$d/handover", ['target_organization_id' => $this->org['a2']->id, 'handover_date' => '2026-03-01', 'reason' => 'sale', 'site_id' => $site->id])->assertCreated();
        $new = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $this->assertCount(1, $this->api($new, 'GET', "/api/v1/devices/$d/counter-readings")->assertOk()->json('data'));
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a1']), 'GET', "/api/v1/devices/$d/counter-readings")->assertNotFound();
    }
}
