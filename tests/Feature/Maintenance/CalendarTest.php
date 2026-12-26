<?php

namespace Tests\Feature\Maintenance;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-076: Kalenderdaten. */
class CalendarTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['security.rate_limits.api' => 100000]);
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org['a1'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['a2'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['b1'] = Organization::factory()->create(['tenant_id' => $this->b->id]);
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

    private function api(User $user, string $uri)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();

        return $this->actingAs($user->fresh(), 'web')->getJson($uri);
    }

    private function task(Tenant $t, Organization $o, string $title, string $kind, ?string $planned, ?string $due, ?User $who = null, ?Device $device = null): MaintenanceTask
    {
        $this->actingAsSystem();
        $device ??= IsolationFixtures::device($t, $o);
        $task = MaintenanceTask::query()->create(['tenant_id' => $t->id, 'organization_id' => $o->id, 'device_id' => $device->id, 'title' => $title, 'status' => 'open', 'kind' => $kind, 'planned_for' => $planned, 'due_on' => $due, 'assignee_id' => $who?->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $task;
    }

    public function test_enthaelt_wartungen_und_pruefungen_nach_termin_sonst_faelligkeit_und_filtert_zeitraum(): void
    {
        $this->task($this->a, $this->org['a1'], 'W-geplant', 'maintenance', '2027-03-10', '2027-03-01');
        $this->task($this->a, $this->org['a1'], 'P-faellig', 'inspection', null, '2027-03-12');
        $this->task($this->a, $this->org['a1'], 'Spaeter', 'maintenance', null, '2027-05-01');
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $rows = $this->api($lead, '/api/v1/calendar?from=2027-03-01&to=2027-03-31')->assertOk()->json('data');
        $this->assertSame(['W-geplant', 'P-faellig'], array_column($rows, 'title'));
        $this->assertSame(['2027-03-10', '2027-03-12'], array_column($rows, 'date'));
        $this->assertSame('2027-03-01', $rows[0]['due_on'], 'der Termin lässt die Frist unberührt');
        $this->assertSame(['maintenance', 'inspection'], array_column($rows, 'kind'));
        $this->api($lead, '/api/v1/calendar?from=2027-03-31&to=2027-03-01')->assertUnprocessable();
    }

    public function test_filter_nach_kunde_standort_und_techniker_und_techniker_sehen_nur_eigene(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $other = $this->user($this->a, SystemRole::Technician);
        $mine = $this->task($this->a, $this->org['a1'], 'Meine', 'maintenance', '2027-03-10', null, $tech);
        $this->task($this->a, $this->org['a2'], 'Fremde', 'inspection', '2027-03-11', null, $other);
        $this->task($this->a, $this->org['a2'], 'Offen', 'maintenance', '2027-03-12', null);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->assertCount(3, $this->api($lead, '/api/v1/calendar')->json('data'));
        $this->assertSame(['Meine'], array_column($this->api($lead, '/api/v1/calendar?organization_id='.$this->org['a1']->id)->json('data'), 'title'));
        $this->assertSame(['Fremde'], array_column($this->api($lead, '/api/v1/calendar?assignee_id='.$other->id)->json('data'), 'title'));
        $this->assertSame(['Meine'], array_column($this->api($lead, '/api/v1/calendar?site_id='.$mine->device->site_id)->json('data'), 'title'));
        $this->assertSame(['Meine'], array_column($this->api($tech, '/api/v1/calendar')->json('data'), 'title'));
        $this->assertSame(['Meine'], array_column($this->api($tech, '/api/v1/calendar?assignee_id='.$other->id)->json('data'), 'title'), 'Filter öffnet keine fremden Aufgaben');
        $row = $this->api($lead, '/api/v1/calendar?assignee_id='.$tech->id)->json('data')[0];
        $this->assertSame($tech->name, $row['assignee_name']);
        $this->assertNotNull($row['site_name']);
    }

    public function test_kunden_und_mandantentrennung(): void
    {
        $this->task($this->a, $this->org['a1'], 'Eigene', 'maintenance', '2027-03-10', null);
        $this->task($this->a, $this->org['a2'], 'Andere-Org', 'maintenance', '2027-03-10', null);
        $this->task($this->b, $this->org['b1'], 'Fremd-Mandant', 'maintenance', '2027-03-10', null);
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->assertSame([], $this->api($customer, '/api/v1/calendar')->assertOk()->json('data'), 'Kundenbenutzer ohne Zuweisung sehen nichts');
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->assertSame(['Eigene', 'Andere-Org'], array_column($this->api($lead, '/api/v1/calendar')->json('data'), 'title'));
    }
}
