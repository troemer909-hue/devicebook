<?php

namespace Tests\Feature\Maintenance;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistVersion;
use App\Models\DeadlineRequirement;
use App\Models\DeadlineRuleVersion;
use App\Models\Device;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-067: Wartungspläne und -aufgaben. */
class MaintenanceTest extends TestCase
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

    /** Gerät, in Betrieb seit vor 6 Monaten, mit einer freigegebenen Jahreswartung (Zeitregel 12 Monate). @return array{0: string, 1: string} */
    private function fixture(array $rule = []): array
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org['a1']);
        $device->update(['commissioned_on' => now()->subMonths(6)->toDateString()]);
        $req = IsolationFixtures::deviceRequirement($device);
        if ($rule) {
            DeadlineRuleVersion::query()->where('deadline_requirement_id', $req->id)->update($rule);
        }
        $this->context()->leaveSystem();
        $this->context()->clear();

        return [$device->id, $req->id];
    }

    private function plan(User $u, string $d, string $req, array $extra = [])
    {
        return $this->api($u, 'POST', "/api/v1/devices/$d/maintenance-plans", ['deadline_requirement_id' => $req, ...$extra]);
    }

    private function tasks(User $u, string $q = ''): array
    {
        return $this->api($u, 'GET', '/api/v1/maintenance-tasks'.$q)->assertOk()->json('data');
    }

    public function test_plan_erzeugt_genau_eine_offene_aufgabe_idempotent(): void
    {
        [$d, $req] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $p = $this->plan($lead, $d, $req)->assertCreated()->assertJsonPath('data.deadline.status', 'ok')->assertJsonPath('data.interval.individual', false);
        $expected = now()->subMonths(6)->addMonths(12)->toDateString();
        $this->assertSame($expected, $p->json('data.deadline.due_date'));
        $tasks = $this->tasks($lead);
        $this->assertCount(1, $tasks);
        $this->assertSame($expected, $tasks[0]['due_on']);
        $this->assertSame('open', $tasks[0]['status']);
        // wiederholte Läufe erzeugen nichts Neues
        $this->artisan('maintenance:generate')->assertExitCode(0);
        $this->artisan('maintenance:generate')->assertExitCode(0);
        $this->assertCount(1, $this->tasks($lead));
        $this->actingAsSystem();
        $this->assertSame(1, MaintenanceTask::query()->count());
        // zweiter Plan derselben Anforderung ist unzulässig
        $this->plan($lead, $d, $req)->assertUnprocessable()->assertJsonValidationErrors(['deadline_requirement_id']);
    }

    public function test_termin_aendert_die_faelligkeit_nicht(): void
    {
        [$d, $req] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $plan = $this->plan($lead, $d, $req)->json('data');
        $task = $this->tasks($lead)[0];
        $due = $task['due_on'];
        $future = now()->addYears(3)->toDateString();
        $r = $this->api($lead, 'PATCH', '/api/v1/maintenance-tasks/'.$task['id'], ['planned_for' => $future, 'assignee_id' => $tech->id, 'planned_note' => 'Nach Betriebsferien'])->assertOk();
        $this->assertSame($future, $r->json('data.planned_for'));
        $this->assertSame($due, $r->json('data.due_on'), 'der Termin verlängert die Frist nicht');
        $this->assertSame($tech->id, $r->json('data.assignee_id'));
        // auch die Neuberechnung (Job) lässt die Fälligkeit unverändert; der Plan zeigt dieselbe Frist
        $this->artisan('maintenance:generate')->assertExitCode(0);
        $this->assertSame($due, $this->tasks($lead)[0]['due_on']);
        $this->assertSame($due, $this->api($lead, 'GET', "/api/v1/devices/$d/maintenance-plans")->json('data.0.deadline.due_date'));
        // Kalender: der Termin bestimmt die Einordnung im Zeitraum
        $this->assertCount(1, $this->tasks($lead, '?from='.now()->addYears(2)->toDateString()));
        $this->assertCount(0, $this->tasks($lead, '?to='.now()->addYear()->toDateString()));
        $this->assertNotNull($plan['id']);
    }

    public function test_durchfuehrung_schliesst_und_erzeugt_die_naechste_aufgabe(): void
    {
        [$d, $req] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->plan($lead, $d, $req)->assertCreated();
        $t = $this->tasks($lead)[0]['id'];
        $this->api($tech, 'POST', "/api/v1/maintenance-tasks/$t/complete", ['completed_on' => now()->addDay()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors(['completed_on']);
        $done = now()->subDays(2)->toDateString();
        $this->api($tech, 'POST', "/api/v1/maintenance-tasks/$t/complete", ['completed_on' => $done, 'note' => 'Alles in Ordnung'])->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.completed_on', $done);
        $all = $this->tasks($lead);
        $this->assertSame(['done', 'open'], collect($all)->pluck('status')->sort()->values()->all());
        $next = collect($all)->firstWhere('status', 'open');
        $this->assertSame(now()->subDays(2)->addMonths(12)->toDateString(), $next['due_on'], 'die nächste Frist folgt der dokumentierten Durchführung');
        $this->assertNotSame($t, $next['id']);
        // abgeschlossene Aufgabe ist nicht mehr änderbar
        $this->api($tech, 'POST', "/api/v1/maintenance-tasks/$t/complete", ['completed_on' => $done])->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->api($lead, 'PATCH', "/api/v1/maintenance-tasks/$t", ['planned_for' => $done])->assertUnprocessable();
        $this->api($lead, 'POST', "/api/v1/maintenance-tasks/$t/cancel")->assertUnprocessable();
        // Abbrechen der offenen Aufgabe: der Plan erzeugt beim nächsten Lauf eine neue
        $this->api($lead, 'POST', '/api/v1/maintenance-tasks/'.$next['id'].'/cancel', ['note' => 'Gerät steht still'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_individuelles_intervall_mit_begruendung(): void
    {
        [$d, $req] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->plan($lead, $d, $req, ['interval_time_value' => 3, 'interval_time_unit' => 'months'])->assertUnprocessable()->assertJsonValidationErrors(['interval_reason']);
        $this->plan($lead, $d, $req, ['interval_counter' => 100, 'interval_reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['interval_counter']); // Regel ist zeitbasiert
        $this->plan($lead, $d, $req, ['interval_time_value' => 3, 'interval_reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['interval_time_value']);
        $p = $this->plan($lead, $d, $req, ['interval_time_value' => 3, 'interval_time_unit' => 'months', 'interval_reason' => 'Staubige Umgebung'])->assertCreated()->assertJsonPath('data.interval.individual', true);
        $this->assertSame(now()->subMonths(6)->addMonths(3)->toDateString(), $p->json('data.deadline.due_date'));
        $this->assertSame(now()->subMonths(6)->addMonths(3)->toDateString(), $this->tasks($lead)[0]['due_on']);
        // Zurück zur Regel: Intervallangaben leeren
        $this->api($lead, 'PATCH', '/api/v1/maintenance-plans/'.$p->json('data.id'), ['interval_time_value' => null, 'interval_time_unit' => null, 'interval_reason' => null])->assertOk()->assertJsonPath('data.interval.individual', false);
        $this->assertSame(now()->subMonths(6)->addMonths(12)->toDateString(), $this->tasks($lead)[0]['due_on']);
    }

    public function test_zaehlerregel_folgt_neuen_staenden_und_der_durchfuehrung(): void
    {
        [$d, $req] = $this->fixture(['interval_type' => 'counter', 'time_value' => null, 'time_unit' => null, 'counter_field_key' => 'betriebsstunden', 'counter_interval' => 500, 'warn_counter' => 50]);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        // ohne Zählerstand ist eine Zählerfrist nicht bewertbar: der Plan entsteht, die Aufgabe folgt mit dem ersten Stand
        $this->plan($lead, $d, $req)->assertCreated()->assertJsonPath('data.deadline.reason', 'no_current_counter');
        $this->assertCount(0, $this->tasks($lead));
        $this->api($tech, 'POST', "/api/v1/devices/$d/counter-readings", ['counter_key' => 'betriebsstunden', 'value' => 10, 'read_on' => now()->subDays(5)->toDateString()])->assertCreated();
        $t = $this->tasks($lead)[0];
        $this->assertSame(500.0, (float) $t['due_counter']);
        // ein Zählerstand löst die Neuberechnung aus (Ereignis), die offene Aufgabe bleibt die einzige
        $this->api($tech, 'POST', "/api/v1/devices/$d/counter-readings", ['counter_key' => 'betriebsstunden', 'value' => 480, 'read_on' => now()->toDateString()])->assertCreated();
        $this->assertCount(1, $this->tasks($lead));
        $this->assertSame('soon', $this->api($lead, 'GET', "/api/v1/devices/$d/maintenance-plans")->json('data.0.deadline.status'));
        // Durchführung mit Zählerstand 520 → nächste Fälligkeit 1020
        $this->api($tech, 'POST', '/api/v1/maintenance-tasks/'.$t['id'].'/complete', ['completed_on' => now()->toDateString(), 'counter_value' => 520])->assertOk()->assertJsonPath('data.counter_at_completion', 520);
        $open = collect($this->tasks($lead))->firstWhere('status', 'open');
        $this->assertSame(1020.0, (float) $open['due_counter']);
    }

    public function test_checklistenergebnisse_werden_gegen_die_festgeschriebene_version_geprueft(): void
    {
        [$d, $req] = $this->fixture();
        $this->actingAsSystem();
        $device = Device::query()->findOrFail($d);
        $list = Checklist::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $device->device_type_id, 'kind' => 'maintenance', 'name' => 'Jahreswartung']);
        $v = ChecklistVersion::query()->create(['tenant_id' => $this->a->id, 'checklist_id' => $list->id, 'version' => 1]);
        ChecklistItem::query()->create(['tenant_id' => $this->a->id, 'checklist_version_id' => $v->id, 'sort_order' => 1, 'key' => 'sicht', 'type' => 'yes_no', 'label' => 'Sichtprüfung', 'required' => true]);
        ChecklistItem::query()->create(['tenant_id' => $this->a->id, 'checklist_version_id' => $v->id, 'sort_order' => 2, 'key' => 'druck', 'type' => 'measurement', 'label' => 'Druck', 'unit' => 'bar', 'target_min' => 5.5, 'target_max' => 6.5, 'source_kind' => 'manufacturer', 'source_text' => 'Anleitung']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        // Entwurf ist nicht verwendbar
        $this->plan($lead, $d, $req, ['checklist_id' => $list->id])->assertUnprocessable()->assertJsonValidationErrors(['checklist_id']);
        $this->actingAsSystem();
        $v->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->plan($lead, $d, $req, ['checklist_id' => $list->id])->assertCreated();
        $task = $this->tasks($lead)[0];
        $this->assertSame($v->id, $task['checklist_version_id']);
        $done = ['completed_on' => now()->toDateString()];
        $this->api($tech, 'POST', '/api/v1/maintenance-tasks/'.$task['id'].'/complete', $done + ['results' => ['druck' => 6]])->assertUnprocessable()->assertJsonValidationErrors(['results.sicht']);
        $this->api($tech, 'POST', '/api/v1/maintenance-tasks/'.$task['id'].'/complete', $done + ['results' => ['sicht' => true, 'druck' => 'viel']])->assertUnprocessable()->assertJsonValidationErrors(['results.druck']);
        $this->api($tech, 'POST', '/api/v1/maintenance-tasks/'.$task['id'].'/complete', $done + ['results' => ['sicht' => true, 'fremd' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['results.fremd']);
        $this->api($tech, 'POST', '/api/v1/maintenance-tasks/'.$task['id'].'/complete', $done + ['results' => ['sicht' => true, 'druck' => 7.2]])->assertOk()->assertJsonPath('data.has_deviations', true)->assertJsonPath('data.results.druck', 7.2);
        // eine Aufgabe ohne Checkliste nimmt keine Ergebnisse an
        [$d2, $req2] = $this->fixture();
        $this->plan($lead, $d2, $req2)->assertCreated();
        $t2 = collect($this->tasks($lead))->firstWhere('device_id', $d2);
        $this->api($tech, 'POST', '/api/v1/maintenance-tasks/'.$t2['id'].'/complete', $done + ['results' => ['x' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['results']);
    }

    public function test_planvalidierung_art_typ_regel_und_zustaendiger(): void
    {
        [$d, $req] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->actingAsSystem();
        $device = Device::query()->findOrFail($d);
        $insp = DeadlineRequirement::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $device->device_type_id, 'kind' => 'inspection', 'name' => 'Prüfung']);
        $draft = DeadlineRequirement::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $device->device_type_id, 'kind' => 'maintenance', 'name' => 'Ohne Freigabe']);
        DeadlineRuleVersion::query()->create(['tenant_id' => $this->a->id, 'deadline_requirement_id' => $draft->id, 'version' => 1, 'interval_type' => 'time', 'time_value' => 1, 'time_unit' => 'years', 'source_kind' => 'manufacturer', 'source_text' => 'x']);
        [, $otherReq] = $this->fixture(); // Anforderung eines anderen Gerätetyps
        $this->plan($lead, $d, $insp->id)->assertUnprocessable()->assertJsonValidationErrors(['deadline_requirement_id']);
        $this->plan($lead, $d, $draft->id)->assertUnprocessable()->assertJsonValidationErrors(['deadline_requirement_id']);
        $this->plan($lead, $d, $otherReq)->assertUnprocessable()->assertJsonValidationErrors(['deadline_requirement_id']);
        $foreign = $this->user($this->b, SystemRole::TenantAdmin);
        $this->plan($lead, $d, $req, ['assignee_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors(['assignee_id']);
        // ohne Inbetriebnahmedatum und ohne Durchführung ist die Frist nicht bewertbar: Plan ja, Aufgabe nein
        $this->actingAsSystem();
        $device->update(['commissioned_on' => null]);
        $p = $this->plan($lead, $d, $req)->assertCreated()->assertJsonPath('data.deadline.status', 'not_assessable')->assertJsonPath('data.deadline.reason', 'no_reference_date');
        $this->assertNotNull($p->json('data.id'));
        $this->assertCount(0, $this->tasks($lead));
    }

    public function test_rechte_sichtbarkeit_und_mandantentrennung(): void
    {
        [$d, $req] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->plan($tech, $d, $req)->assertForbidden();
        $this->plan($lead, $d, $req)->assertCreated();
        $id = $this->tasks($lead)[0]['id'];
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'POST', "/api/v1/maintenance-tasks/$id/complete", ['completed_on' => now()->toDateString()])->assertForbidden();
        $this->api($tech, 'PATCH', "/api/v1/maintenance-tasks/$id", ['planned_for' => now()->toDateString()])->assertForbidden();
        $this->assertCount(1, $this->tasks($this->user($this->a, SystemRole::CustomerAdmin, ['a1'])));
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'GET', "/api/v1/maintenance-tasks/$id")->assertNotFound();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'POST', "/api/v1/maintenance-tasks/$id/complete", ['completed_on' => now()->toDateString()])->assertNotFound();
    }

    public function test_liste_filter_und_sichtbarkeit(): void
    {
        [$d, $req] = $this->fixture();
        [$d2, $req2] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->plan($lead, $d, $req)->assertCreated();
        $this->plan($lead, $d2, $req2)->assertCreated();
        $this->assertCount(2, $this->tasks($lead));
        $this->assertCount(1, $this->tasks($lead, "?device_id=$d"));
        $this->assertCount(2, $this->tasks($lead, '?status=open'));
        $this->assertCount(0, $this->tasks($lead, '?status=done'));
        $this->assertCount(0, $this->tasks($this->user($this->b, SystemRole::TenantAdmin)));
        $this->assertCount(0, $this->tasks($this->user($this->a, SystemRole::CustomerAdmin, ['a2'])));
    }

    public function test_aufgaben_gehen_mit_dem_geraet_bei_der_uebergabe(): void
    {
        [$d, $req] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->plan($lead, $d, $req)->assertCreated();
        $this->actingAsSystem();
        $site = Site::factory()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org['a2']->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->api($lead, 'POST', "/api/v1/devices/$d/handover", ['target_organization_id' => $this->org['a2']->id, 'handover_date' => now()->toDateString(), 'reason' => 'sale', 'site_id' => $site->id])->assertCreated();
        $this->assertCount(1, $this->tasks($this->user($this->a, SystemRole::CustomerAdmin, ['a2'])));
        $this->assertCount(0, $this->tasks($this->user($this->a, SystemRole::CustomerAdmin, ['a1'])));
    }
}
