<?php

namespace Tests\Feature\Dashboard;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\DueDate;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-077: Dashboard-Kennzahlen und -Listen. */
class DashboardTest extends TestCase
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
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->getJson($uri);
    }

    /** Gerät mit Status und optionalen Fristen anlegen. */
    private function device(Tenant $t, Organization $o, string $status = 'active', array $deadlines = [], array $attrs = []): Device
    {
        $this->actingAsSystem();
        $d = IsolationFixtures::device($t, $o);
        $d->update(['operating_status' => $status] + $attrs);
        foreach ($deadlines as $status => $kind) {
            DueDate::query()->create(['tenant_id' => $t->id, 'organization_id' => $o->id, 'device_id' => $d->id, 'subject_type' => 'maintenance_plan', 'subject_id' => (string) Str::uuid(), 'kind' => $kind, 'status' => $status,
                'due_on' => $status === 'overdue' ? now()->subDays(3)->toDateString() : now()->addDays(5)->toDateString(), 'days_remaining' => $status === 'overdue' ? -3 : 5, 'timezone' => 'Europe/Berlin', 'evaluated_at' => now(), 'status_since' => now()]);
        }
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $d;
    }

    public function test_kennzahlen_stimmen_mit_den_listen_ueberein(): void
    {
        $this->device($this->a, $this->org['a1'], 'active', ['overdue' => 'maintenance']);
        $this->device($this->a, $this->org['a1'], 'active', ['soon' => 'inspection', 'overdue' => 'inspection']);
        $this->device($this->a, $this->org['a2'], 'blocked');
        $this->device($this->a, $this->org['a2'], 'fault');
        $this->device($this->a, $this->org['a1'], 'active', [], ['decommissioned_on' => now()->subDay()->toDateString()]);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $c = $this->api($lead, '/api/v1/dashboard')->assertOk()->assertJsonPath('data.scope', 'service')->json('data.counts');
        $this->assertSame(5, $c['devices_registered']);
        $this->assertSame(2, $c['devices_active'], 'ausgemusterte Geräte zählen nicht als aktiv');
        $this->assertSame(1, $c['devices_blocked']);
        $this->assertSame(1, $c['devices_fault']);
        $this->assertSame(1, $c['deadlines_soon']);
        $this->assertSame(2, $c['deadlines_overdue']);
        $this->assertSame(0, $c['service_requests']);
        $this->assertSame(0, $c['warranties_expiring']);
        // Listen enthalten genau so viele Einträge wie die Kennzahlen
        $this->assertCount($c['deadlines_overdue'], $this->api($lead, '/api/v1/dashboard/deadlines?deadline_status=overdue')->assertOk()->json('data'));
        $this->assertCount($c['deadlines_soon'], $this->api($lead, '/api/v1/dashboard/deadlines?deadline_status=soon')->json('data'));
        $this->assertCount($c['devices_blocked'], $this->api($lead, '/api/v1/dashboard/devices?status=blocked')->json('data'));
        $this->assertCount($c['devices_fault'], $this->api($lead, '/api/v1/dashboard/devices?status=fault')->json('data'));
        $all = $this->api($lead, '/api/v1/dashboard/deadlines')->json('data');
        $this->assertSame('overdue', $all[0]['status'], 'überfällige zuerst');
        $this->assertNotNull($all[0]['device_name']);
    }

    public function test_filter_nach_standort_hersteller_und_status(): void
    {
        $d1 = $this->device($this->a, $this->org['a1'], 'active', ['overdue' => 'maintenance']);
        $d2 = $this->device($this->a, $this->org['a1'], 'blocked', ['overdue' => 'maintenance']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->assertSame(1, $this->api($lead, '/api/v1/dashboard?site_id='.$d1->site_id)->json('data.counts.devices_registered'));
        $this->assertSame(1, $this->api($lead, '/api/v1/dashboard?site_id='.$d1->site_id)->json('data.counts.deadlines_overdue'));
        $this->assertSame(1, $this->api($lead, '/api/v1/dashboard?status=blocked')->json('data.counts.devices_registered'));
        $this->assertSame(1, $this->api($lead, '/api/v1/dashboard?device_type_id='.$d2->device_type_id)->json('data.counts.devices_registered'));
        $this->assertSame(0, $this->api($lead, '/api/v1/dashboard?manufacturer_id='.Str::uuid())->json('data.counts.devices_registered'));
        $this->assertCount(1, $this->api($lead, '/api/v1/dashboard/deadlines?site_id='.$d2->site_id)->json('data'));
        $this->api($lead, '/api/v1/dashboard?status=kaputt')->assertUnprocessable();
    }

    public function test_geraeteliste_filtert_nach_fristenstatus_wie_das_dashboard(): void
    {
        $over = $this->device($this->a, $this->org['a1'], 'active', ['overdue' => 'maintenance']);
        $this->device($this->a, $this->org['a1'], 'active', ['soon' => 'inspection']);
        $this->device($this->a, $this->org['a1'], 'active');
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $c = $this->api($lead, '/api/v1/dashboard')->json('data.counts');
        $list = $this->api($lead, '/api/v1/devices?deadline_status=overdue')->assertOk();
        $this->assertSame($c['deadlines_overdue'], $list->json('meta.total'));
        $this->assertSame($over->id, $list->json('data.0.id'));
        $this->assertSame($c['deadlines_soon'], $this->api($lead, '/api/v1/devices?deadline_status=soon')->json('meta.total'));
        $this->assertSame(3, $this->api($lead, '/api/v1/devices?deadline_status=unsinn')->json('meta.total'), 'unbekannte Werte filtern nicht');
    }

    public function test_rollenspezifische_sicht_kunde_sieht_nur_eigene_organisation_und_keine_messmittel(): void
    {
        $this->device($this->a, $this->org['a1'], 'active', ['overdue' => 'maintenance']);
        $this->device($this->a, $this->org['a2'], 'blocked', ['overdue' => 'inspection', 'soon' => 'inspection']);
        $this->device($this->b, $this->org['b1'], 'blocked', ['overdue' => 'maintenance']);
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $r = $this->api($customer, '/api/v1/dashboard')->assertOk()->assertJsonPath('data.scope', 'customer')->json('data.counts');
        $this->assertSame(1, $r['devices_registered']);
        $this->assertSame(0, $r['devices_blocked']);
        $this->assertSame(1, $r['deadlines_overdue']);
        $this->assertArrayNotHasKey('instruments_overdue', $r);
        $this->assertCount(1, $this->api($customer, '/api/v1/dashboard/deadlines')->json('data'));
        $service = $this->api($this->user($this->a, SystemRole::ServiceLead), '/api/v1/dashboard')->json('data.counts');
        $this->assertSame(2, $service['devices_registered'], 'Service sieht den eigenen Mandanten, nie einen fremden');
        $this->assertArrayHasKey('instruments_overdue', $service);
        $b = $this->api($this->user($this->b, SystemRole::TenantAdmin), '/api/v1/dashboard')->json('data.counts');
        $this->assertSame(1, $b['devices_registered']);
    }

    public function test_termine_techniker_sehen_nur_zugewiesene(): void
    {
        $d = $this->device($this->a, $this->org['a1']);
        $tech = $this->user($this->a, SystemRole::Technician);
        $other = $this->user($this->a, SystemRole::Technician);
        $this->actingAsSystem();
        $mk = fn (string $title, ?User $who, string $plannedIn) => MaintenanceTask::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $d->organization_id, 'device_id' => $d->id, 'title' => $title, 'status' => 'open', 'kind' => 'maintenance',
            'planned_for' => now()->addDays((int) $plannedIn)->toDateString(), 'assignee_id' => $who?->id]);
        $mk('Meine', $tech, '3');
        $mk('Fremde', $other, '4');
        $mk('Zu spät', $tech, '40');
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->assertSame(['Meine'], array_column($this->api($tech, '/api/v1/dashboard/appointments')->assertOk()->json('data'), 'title'));
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->assertCount(2, $this->api($lead, '/api/v1/dashboard/appointments')->json('data'));
        $this->assertSame([], $this->api($lead, '/api/v1/dashboard/appointments?mine=1')->json('data'), 'mine=1 zeigt nur eigene Zuweisungen');
        $this->assertSame(2, $this->api($lead, '/api/v1/dashboard')->json('data.counts.appointments'));
    }

    public function test_antwortzeit_bei_vielen_geraeten(): void
    {
        $proto = $this->device($this->a, $this->org['a1']);
        $n = (int) env('DASHBOARD_PERF_DEVICES', 10000);
        $this->actingAsSystem();
        $statuses = ['active', 'active', 'active', 'blocked', 'fault'];
        for ($i = 0; $i < $n; $i += 1000) {
            $rows = [];
            $dues = [];
            for ($j = $i; $j < min($n, $i + 1000); $j++) {
                $id = (string) Str::uuid();
                $rows[] = ['id' => $id, 'tenant_id' => $this->a->id, 'organization_id' => $proto->organization_id, 'site_id' => $proto->site_id, 'device_type_id' => $proto->device_type_id, 'device_type_version_id' => $proto->device_type_version_id,
                    'name' => 'Massengerät '.$j, 'operating_status' => $statuses[$j % 5], 'incomplete' => 0, 'created_at' => now(), 'updated_at' => now()];
                if ($j % 3 === 0) {
                    $dues[] = ['id' => (string) Str::uuid(), 'tenant_id' => $this->a->id, 'organization_id' => $proto->organization_id, 'device_id' => $id, 'subject_type' => 'maintenance_plan', 'subject_id' => (string) Str::uuid(), 'kind' => 'maintenance',
                        'status' => $j % 2 === 0 ? 'overdue' : 'soon', 'timezone' => 'Europe/Berlin', 'evaluated_at' => now(), 'status_since' => now(), 'created_at' => now(), 'updated_at' => now()];
                }
            }
            Device::query()->insert($rows);
            DueDate::query()->insert($dues);
        }
        $this->context()->leaveSystem();
        $this->context()->clear();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->api($lead, '/api/v1/dashboard')->assertOk(); // Aufwärmen (Rechte, Zwischenspeicher)
        $t = microtime(true);
        $c = $this->api($lead, '/api/v1/dashboard')->assertOk()->json('data.counts');
        $ms = (microtime(true) - $t) * 1000;
        $this->assertSame($n + 1, $c['devices_registered']);
        $this->assertSame(count(array_filter(range(0, $n - 1), fn ($j) => $j % 5 === 3)), $c['devices_blocked']);
        $limit = (float) env('DASHBOARD_PERF_MS', 500);
        $this->assertLessThan($limit, $ms, "Dashboard-Antwort $ms ms bei $n Geräten");
    }
}
