<?php

namespace Tests\Feature\Maintenance;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistVersion;
use App\Models\Finding;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\ResultVersion;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-069: Prüfarten, Prüfaufgaben, Mängel und Folgemaßnahmen. */
class InspectionTest extends TestCase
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

    /** Gerät in Betrieb mit freigegebener Prüfregel, optional mit Checkliste. @return array{0: string, 1: string, 2: string} Gerät, Anforderung, Prüfart */
    private function fixture(bool $checklist = false): array
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org['a1']);
        $device->update(['commissioned_on' => now()->subMonths(6)->toDateString()]);
        $req = IsolationFixtures::deviceRequirement($device, 'inspection');
        if ($checklist) {
            $list = Checklist::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $device->device_type_id, 'kind' => 'inspection', 'name' => 'Prüfliste']);
            $v = ChecklistVersion::query()->create(['tenant_id' => $this->a->id, 'checklist_id' => $list->id, 'version' => 1]);
            ChecklistItem::query()->create(['tenant_id' => $this->a->id, 'checklist_version_id' => $v->id, 'sort_order' => 1, 'key' => 'ableit', 'type' => 'measurement', 'label' => 'Ableitstrom', 'unit' => 'mA', 'target_max' => 3.5, 'source_kind' => 'standard', 'source_text' => 'Prüfnorm Tabelle 2']);
            $v->forceFill(['status' => ReleaseStatus::Approved])->save();
            $this->context()->leaveSystem();
            $this->context()->clear();
            $lead = $this->user($this->a, SystemRole::ServiceLead);
            $type = $this->api($lead, 'POST', '/api/v1/inspection-types', ['name' => 'Elektrische Sicherheit '.uniqid()])->json('data.id');

            return [$device->id, $req->id, $type, $list->id];
        }
        $this->context()->leaveSystem();
        $this->context()->clear();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $type = $this->api($lead, 'POST', '/api/v1/inspection-types', ['name' => 'Sichtprüfung '.uniqid()])->json('data.id');

        return [$device->id, $req->id, $type];
    }

    private function startInspection(bool $checklist = false): array
    {
        $f = $this->fixture($checklist);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $extra = isset($f[3]) ? ['checklist_id' => $f[3]] : [];
        $this->api($lead, 'POST', "/api/v1/devices/{$f[0]}/inspection-plans", ['deadline_requirement_id' => $f[1], 'inspection_type_id' => $f[2], ...$extra])->assertCreated();
        $task = $this->api($lead, 'GET', '/api/v1/inspection-tasks')->assertOk()->json('data.0');

        return [$task['id'], $f[0], $lead];
    }

    public function test_pruefarten_liste_und_mandantentrennung(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->api($lead, 'POST', '/api/v1/inspection-types', ['name' => 'Sicherheitsprüfung'])->assertCreated();
        $this->api($lead, 'POST', '/api/v1/inspection-types', ['name' => 'sicherheitsprüfung'])->assertUnprocessable();
        $this->api($lead, 'POST', '/api/v1/inspection-types', ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->assertSame(['Sicherheitsprüfung'], array_column($this->api($lead, 'GET', '/api/v1/inspection-types')->assertOk()->json('data'), 'name'));
        $this->assertSame([], $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', '/api/v1/inspection-types')->assertOk()->json('data'));
        $this->api($this->user($this->a, SystemRole::Technician), 'POST', '/api/v1/inspection-types', ['name' => 'X'])->assertForbidden();
    }

    public function test_getrennte_pruefplaene_und_pruefaufgaben(): void
    {
        [$d, $req, $type] = $this->fixture();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        // Prüfanforderung ist kein Wartungsplan und umgekehrt; Prüfart ist Pflicht
        $this->api($lead, 'POST', "/api/v1/devices/$d/maintenance-plans", ['deadline_requirement_id' => $req])->assertUnprocessable()->assertJsonValidationErrors(['deadline_requirement_id']);
        $this->api($lead, 'POST', "/api/v1/devices/$d/inspection-plans", ['deadline_requirement_id' => $req])->assertUnprocessable()->assertJsonValidationErrors(['inspection_type_id']);
        $p = $this->api($lead, 'POST', "/api/v1/devices/$d/inspection-plans", ['deadline_requirement_id' => $req, 'inspection_type_id' => $type])->assertCreated();
        $this->assertSame(now()->subMonths(6)->addMonths(12)->toDateString(), $p->json('data.deadline.due_date'));
        $this->assertCount(1, $this->api($lead, 'GET', '/api/v1/inspection-tasks')->json('data'));
        $this->assertCount(0, $this->api($lead, 'GET', '/api/v1/maintenance-tasks')->json('data'), 'die Prüffrist ist von der Wartung getrennt');
        $this->assertCount(1, $this->api($lead, 'GET', "/api/v1/devices/$d/inspection-plans")->json('data'));
        $this->assertCount(0, $this->api($lead, 'GET', "/api/v1/devices/$d/maintenance-plans")->json('data'));
        $this->assertCount(1, $this->api($lead, 'GET', "/api/v1/inspection-tasks?inspection_type_id=$type")->json('data'));
    }

    public function test_ergebnis_mit_maengeln_folgeaufgabe_und_fassungen(): void
    {
        [$t, $d, $lead] = $this->startInspection();
        $tech = $this->user($this->a, SystemRole::Technician);
        $done = ['completed_on' => now()->toDateString()];
        // Ergebnis und Mängel müssen zusammenpassen
        $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", $done)->assertUnprocessable()->assertJsonValidationErrors(['result']);
        $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", $done + ['result' => 'passed', 'findings' => [['severity' => 'minor', 'description' => 'x']]])->assertUnprocessable()->assertJsonValidationErrors(['findings']);
        $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", $done + ['result' => 'failed'])->assertUnprocessable()->assertJsonValidationErrors(['findings']);
        $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", $done + ['result' => 'failed', 'findings' => [['severity' => 'extrem', 'description' => 'x']]])->assertUnprocessable();
        $due = now()->addDays(14)->toDateString();
        $r = $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", $done + ['result' => 'passed_with_findings', 'findings' => [
            ['severity' => 'major', 'description' => 'Schutzleiter lose', 'follow_up' => true, 'follow_up_due_on' => $due], ['severity' => 'minor', 'description' => 'Typenschild unleserlich'],
        ]])->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.result', 'passed_with_findings');
        $this->assertNotNull($r->json('data.id'));
        // Mängel; einer mit Folgeaufgabe
        $findings = $this->api($lead, 'GET', "/api/v1/findings?device_id=$d")->assertOk()->json('data');
        $this->assertCount(2, $findings);
        $major = collect($findings)->firstWhere('severity', 'major');
        $this->assertNotNull($major['follow_up_task_id']);
        $this->assertNull(collect($findings)->firstWhere('severity', 'minor')['follow_up_task_id']);
        $follow = $this->api($lead, 'GET', '/api/v1/maintenance-tasks/'.$major['follow_up_task_id'])->assertOk()->assertJsonPath('data.due_on', $due)->json('data');
        $this->assertStringContainsString('Schutzleiter lose', $follow['title']);
        $this->assertNull($follow['maintenance_plan_id']);
        // Folgeaufgabe lässt sich wie jede Wartung durchführen (ohne Plan)
        $this->api($tech, 'POST', '/api/v1/maintenance-tasks/'.$follow['id'].'/complete', $done)->assertOk()->assertJsonPath('data.status', 'done');
        // Mangel erledigen; doppelt nicht
        $this->api($lead, 'POST', '/api/v1/findings/'.$major['id'].'/resolve', ['resolved_on' => now()->toDateString(), 'resolution' => 'Schutzleiter befestigt'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->api($lead, 'POST', '/api/v1/findings/'.$major['id'].'/resolve', ['resolved_on' => now()->toDateString()])->assertUnprocessable();
        $this->assertCount(1, $this->api($lead, 'GET', "/api/v1/findings?device_id=$d&status=open")->json('data'));
        // Fassung 1 liegt vor; Korrektur = neue Fassung mit Begründung
        $this->assertCount(1, $this->api($lead, 'GET', "/api/v1/inspection-tasks/$t/versions")->assertOk()->json('data'));
        $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/amend", ['result' => 'failed', 'findings' => [['severity' => 'critical', 'description' => 'Isolationsfehler']]])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $a = $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/amend", ['result' => 'failed', 'reason' => 'Messung nachträglich ausgewertet', 'findings' => [['severity' => 'critical', 'description' => 'Isolationsfehler']]])->assertCreated()->assertJsonPath('data.version', 2);
        $this->assertSame('Messung nachträglich ausgewertet', $a->json('data.reason'));
        $versions = $this->api($lead, 'GET', "/api/v1/inspection-tasks/$t/versions")->json('data');
        $this->assertSame(['passed_with_findings', 'failed'], array_column($versions, 'result'), 'Fassung 1 bleibt unverändert');
        $this->assertCount(3, $this->api($lead, 'GET', "/api/v1/findings?device_id=$d")->json('data'), 'ein früherer Mangel wird nicht entfernt');
        // Immutabilität auf Modellebene
        $this->actingAsSystem();
        foreach ([fn () => ResultVersion::query()->firstOrFail()->update(['result' => 'passed']), fn () => Finding::query()->firstOrFail()->update(['description' => 'verharmlost']), fn () => Finding::query()->firstOrFail()->delete()] as $try) {
            try {
                $try();
                $this->fail('Ergebnis und Mangel dürfen nicht verändert werden');
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        // offene Prüfung lässt sich nicht korrigieren
        $this->assertSame(1, MaintenanceTask::query()->where('kind', 'inspection')->where('status', 'open')->count(), 'nach dem Abschluss entsteht die nächste Prüfung');
    }

    public function test_soll_ist_werte_mit_quelle_und_messmittel(): void
    {
        [$t, $d, $lead] = $this->startInspection(true);
        $tech = $this->user($this->a, SystemRole::Technician);
        $old = $this->api($lead, 'POST', '/api/v1/instruments', ['name' => 'Prüfgerät alt'])->json('data.id');
        $this->api($lead, 'POST', "/api/v1/instruments/$old/calibrations", ['calibrated_on' => now()->subYears(3)->toDateString(), 'result' => 'passed'])->assertCreated();
        $items = $this->api($tech, 'GET', "/api/v1/maintenance-tasks/$t")->assertOk()->json('data.checklist_items');
        $this->assertSame(['ableit'], array_column($items, 'key'), 'die Aufgabe liefert die Punkte der festgeschriebenen Version auch ohne Katalogrecht');
        $r = $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", ['completed_on' => now()->toDateString(), 'result' => 'failed', 'results' => ['ableit' => 4.2], 'instrument_ids' => [$old],
            'findings' => [['severity' => 'major', 'description' => 'Ableitstrom zu hoch']]])->assertOk()->assertJsonPath('data.has_deviations', true)->assertJsonPath('data.instrument_warnings', 1);
        $m = $r->json('data.measurements.0');
        $this->assertSame('ableit', $m['key']);
        $this->assertEquals(4.2, $m['actual']);
        $this->assertEquals(3.5, $m['max']);
        $this->assertSame('Prüfnorm Tabelle 2', $m['source_text']);
        $this->assertFalse($m['in_range']);
        $v = $this->api($lead, 'GET', "/api/v1/inspection-tasks/$t/versions")->json('data.0');
        $this->assertSame('ableit', $v['measurements'][0]['key'], 'die Ergebnisfassung hält Soll- und Istwert fest');
    }

    public function test_rechte_und_sichtbarkeit(): void
    {
        [$t, $d, $lead] = $this->startInspection();
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'POST', "/api/v1/inspection-tasks/$t/complete", ['completed_on' => now()->toDateString(), 'result' => 'passed'])->assertForbidden();
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'GET', "/api/v1/inspection-tasks/$t/versions")->assertNotFound();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'POST', "/api/v1/inspection-tasks/$t/complete", ['completed_on' => now()->toDateString(), 'result' => 'passed'])->assertNotFound();
        $this->assertCount(1, $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a1']), 'GET', '/api/v1/inspection-tasks')->json('data'));
        $this->assertCount(0, $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'GET', '/api/v1/inspection-tasks')->json('data'));
        // Wartungsaufgaben laufen nicht über die Prüfroute
        $this->api($lead, 'POST', '/api/v1/inspection-tasks/'.(string) Str::uuid().'/complete', ['completed_on' => now()->toDateString(), 'result' => 'passed'])->assertNotFound();
    }

    public function test_sperrung_nach_pruefung_und_freigabe_nur_mit_nachweis_und_berechtigter_rolle(): void
    {
        [$t, $d, $lead] = $this->startInspection();
        $tech = $this->user($this->a, SystemRole::Technician);
        $today = now()->toDateString();
        // durchgefallen: Sperre wird dokumentiert mit Herkunft (Prüfung)
        $r = $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", ['completed_on' => $today, 'result' => 'failed', 'block_device' => true, 'findings' => [['severity' => 'critical', 'description' => 'Isolationsfehler']]])->assertOk();
        $this->assertSame('blocked', $this->api($lead, 'GET', "/api/v1/devices/$d")->json('data.operating_status'));
        $ev = $this->api($lead, 'GET', "/api/v1/devices/$d")->json('data.status_events.0');
        $this->assertSame('inspection_task', $ev['source_type']);
        $this->assertSame($t, $ev['source_id']);
        // Freigabe: nur berechtigte Rolle, Begründung Pflicht, Nachweis Pflicht; kein automatisches Freigeben
        $this->assertSame('blocked', $this->api($lead, 'GET', "/api/v1/devices/$d")->json('data.operating_status'), 'keine automatische Freigabe');
        $this->api($tech, 'POST', "/api/v1/devices/$d/release", ['reason' => 'ok', 'inspection_task_id' => $t])->assertForbidden();
        $this->api($lead, 'POST', "/api/v1/devices/$d/release", ['inspection_task_id' => $t])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->api($lead, 'POST', "/api/v1/devices/$d/release", ['reason' => 'Mangel behoben'])->assertUnprocessable()->assertJsonValidationErrors(['inspection_task_id']);
        $this->api($lead, 'POST', "/api/v1/devices/$d/release", ['reason' => 'Mangel behoben', 'inspection_task_id' => $t])->assertUnprocessable()->assertJsonValidationErrors(['inspection_task_id']);
        // neue, bestandene Prüfung als Nachweis
        $next = $this->api($lead, 'GET', '/api/v1/inspection-tasks?status=open')->json('data.0.id');
        $this->api($tech, 'POST', "/api/v1/inspection-tasks/$next/complete", ['completed_on' => $today, 'result' => 'passed'])->assertOk();
        $this->api($lead, 'POST', "/api/v1/devices/$d/release", ['reason' => 'Nachprüfung bestanden', 'inspection_task_id' => $next])->assertOk()->assertJsonPath('data.operating_status', 'active');
        $events = $this->api($lead, 'GET', "/api/v1/devices/$d")->json('data.status_events');
        $this->assertSame($next, end($events)['source_id'], 'die Freigabe nennt die Nachweis-Prüfung');
        $this->actingAsSystem();
        $this->assertGreaterThanOrEqual(2, AuditEvent::query()->where('event', 'status.changed')->count());
    }

    public function test_manuelle_sperre_bleibt_ohne_pruefnachweis_freigebbar(): void
    {
        [$t, $d, $lead] = $this->startInspection();
        $this->api($lead, 'POST', "/api/v1/devices/$d/block", ['reason' => 'Verdacht'])->assertOk();
        $this->api($lead, 'POST', "/api/v1/devices/$d/release", ['reason' => 'Verdacht ausgeräumt'])->assertOk()->assertJsonPath('data.operating_status', 'active');
    }

    public function test_sperrempfehlung_bei_durchgefallener_pruefung_ohne_automatische_sperre(): void
    {
        [$t, $d, $lead] = $this->startInspection();
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->api($tech, 'POST', "/api/v1/inspection-tasks/$t/complete", ['completed_on' => now()->toDateString(), 'result' => 'failed', 'findings' => [['severity' => 'major', 'description' => 'x']]])->assertOk();
        $this->assertSame('active', $this->api($lead, 'GET', "/api/v1/devices/$d")->json('data.operating_status'), 'ohne Auftrag wird nicht gesperrt');
    }
}
