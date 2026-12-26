<?php

namespace Tests\Feature\Service;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-080: Service Desk – Datenmodell, Statusautomat, Rollen und Mandantentrennung. */
class ServiceRequestTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, Device> */
    private array $dev = [];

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
        $this->dev['a1'] = IsolationFixtures::device($this->a, $this->org['a1']);
        $this->dev['a2'] = IsolationFixtures::device($this->a, $this->org['a2']);
        $this->dev['b1'] = IsolationFixtures::device($this->b, $this->org['b1']);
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

    private function req(User $user, string $method, string $uri, array $body = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $body);
    }

    /** Wie req(), aber als Multipart für Uploads. */
    private function asUser(User $u)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();

        return $this->actingAs($u->fresh(), 'web');
    }

    private function create(User $user, string $device = 'a1', array $extra = []): string
    {
        return (string) $this->req($user, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev[$device]->id, 'title' => 'Handstück defekt', 'description' => 'Zeigt Fehler 12'] + $extra)->assertCreated()->json('data.id');
    }

    private function setStatus(string $id, string $status, array $extra = []): void
    {
        $this->actingAsSystem();
        ServiceRequest::query()->whereKey($id)->update(['status' => $status] + $extra);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    public function test_anlegen_nur_fuer_sichtbare_geraete_mit_laufender_nummer(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $first = $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Erste', 'priority' => 'urgent'])->assertCreated();
        $first->assertJsonPath('data.number', 1)->assertJsonPath('data.reference', 'SR-00001')->assertJsonPath('data.status', 'new')->assertJsonPath('data.priority', 'urgent')->assertJsonPath('data.allowed_transitions', ['cancelled']);
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Zweite'])->assertJsonPath('data.number', 2)->assertJsonPath('data.priority', 'normal');
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a2']->id, 'title' => 'Fremdes Gerät'])->assertUnprocessable()->assertJsonValidationErrors('device_id');
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['b1']->id, 'title' => 'Fremder Mandant'])->assertUnprocessable();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'x', 'priority' => 'sofort'])->assertUnprocessable()->assertJsonValidationErrors('priority');
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->req($lead, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a2']->id, 'title' => 'Dritte'])->assertJsonPath('data.number', 3);
        $leadB = $this->user($this->b, SystemRole::ServiceLead);
        $this->req($leadB, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['b1']->id, 'title' => 'Mandant B'])->assertJsonPath('data.number', 1);
        $readOnly = $this->user($this->a, SystemRole::ReadOnly, ['a1']);
        $this->req($readOnly, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'x'])->assertForbidden();
        $this->actingAsSystem();
        $this->dev['a1']->forceFill(['decommissioned_on' => '2026-01-01'])->save();
        $this->context()->leaveSystem();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Ausgemustert'])->assertUnprocessable();
    }

    public function test_kunden_sehen_nur_eigene_vorgaenge_und_mandanten_sind_getrennt(): void
    {
        $c1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $c2 = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $leadB = $this->user($this->b, SystemRole::ServiceLead);
        $own = $this->create($c1, 'a1');
        $other = $this->create($c2, 'a2');
        $foreign = $this->create($leadB, 'b1');
        $this->assertSame([$own], array_column($this->req($c1, 'GET', '/api/v1/service-requests')->assertOk()->json('data'), 'id'));
        $this->assertEqualsCanonicalizing([$own, $other], array_column($this->req($lead, 'GET', '/api/v1/service-requests')->json('data'), 'id'));
        $this->assertSame([$foreign], array_column($this->req($leadB, 'GET', '/api/v1/service-requests')->json('data'), 'id'));
        $this->req($c1, 'GET', "/api/v1/service-requests/$other")->assertNotFound();
        $this->req($lead, 'GET', "/api/v1/service-requests/$foreign")->assertNotFound();
        $this->req($lead, 'GET', '/api/v1/service-requests?status=new&priority=normal&open=1')->assertOk()->assertJsonCount(2, 'data');
        $this->req($lead, 'GET', '/api/v1/service-requests?status=cancelled')->assertJsonCount(0, 'data');
    }

    public function test_kunde_darf_nur_stornieren_und_antworten(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $id = $this->create($customer);
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'in_progress'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/assign", ['assignee_id' => null])->assertForbidden();
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/reopen", ['reason' => 'x'])->assertForbidden();
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/work-orders", ['performed_on' => '2026-05-01', 'work_done' => 'x'])->assertForbidden();
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'cancelled'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'Es eilt nicht mehr.'])->assertCreated();
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'cancelled', 'reason' => 'Hat sich erledigt'])->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.allowed_transitions', []);
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'Doch noch'])->assertUnprocessable();
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'new'])->assertUnprocessable();
    }

    public function test_ablauf_mit_vier_augen_pruefung_und_dokumentation_der_arbeiten(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $lead2 = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $id = $this->create($customer);
        $go = fn (User $u, string $to, array $x = []) => $this->req($u, 'POST', "/api/v1/service-requests/$id/transition", ['status' => $to] + $x);
        $go($tech, 'in_progress')->assertOk();
        $go($tech, 'scheduled')->assertOk();
        $go($tech, 'in_work')->assertOk();
        $this->req($tech, 'POST', "/api/v1/service-requests/$id/work-orders", ['performed_on' => '2026-05-02', 'work_done' => 'Handstück getauscht', 'duration_minutes' => 45])->assertCreated();
        $go($tech, 'review')->assertOk()->assertJsonPath('data.allowed_transitions', []);
        $go($tech, 'completed')->assertUnprocessable();
        $go($lead, 'in_work')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $go($lead, 'completed')->assertOk()->assertJsonPath('data.status', 'completed');
        $detail = $this->req($lead, 'GET', "/api/v1/service-requests/$id")->assertOk();
        $this->assertSame(['new', 'in_progress', 'scheduled', 'in_work', 'review', 'completed'], array_column($detail->json('data.status_changes'), 'to'));
        $this->assertSame('Handstück getauscht', $detail->json('data.work_orders.0.work_done'));
        $this->assertSame([], $this->req($customer, 'GET', "/api/v1/service-requests/$id")->json('data.work_orders'), 'Arbeitsdokumentation ist intern');

        // Vier-Augen-Prinzip: wer die Prüfung anstößt, schließt nicht selbst ab
        $second = $this->create($customer);
        $this->setStatus($second, 'in_work');
        $to = fn (User $u, string $s) => $this->req($u, 'POST', "/api/v1/service-requests/$second/transition", ['status' => $s]);
        $to($lead, 'review')->assertOk();
        $to($lead, 'completed')->assertUnprocessable()->assertJsonPath('errors.status.0', fn ($m) => str_contains($m, 'Vier-Augen'));
        $this->req($lead, 'GET', "/api/v1/service-requests/$second")->assertJsonPath('data.allowed_transitions', ['in_work']);
        $to($lead2, 'completed')->assertOk();

        // konfigurierbar: abgeschaltet darf dieselbe Person abschließen
        $this->actingAsSystem();
        TenantSetting::query()->create(['tenant_id' => $this->a->id, 'key' => 'service.four_eyes', 'value' => false]);
        $this->context()->leaveSystem();
        $third = $this->create($customer);
        $this->setStatus($third, 'in_work');
        $this->req($lead, 'POST', "/api/v1/service-requests/$third/transition", ['status' => 'review'])->assertOk();
        $this->req($lead, 'POST', "/api/v1/service-requests/$third/transition", ['status' => 'completed'])->assertOk();
        $this->req($tech, 'POST', "/api/v1/service-requests/$third/work-orders", ['performed_on' => '2026-05-02', 'work_done' => 'zu spät'])->assertUnprocessable();
    }

    public function test_rueckfrage_antwort_des_kunden_und_interne_nachrichten(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $id = $this->create($customer);
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'query'])->assertOk();
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'Welche Seriennummer hat das Handstück?'])->assertCreated()->assertJsonPath('data.status', 'query');
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'Kunde wirkt ungeduldig', 'visibility' => 'internal'])->assertCreated()->assertJsonPath('data.visibility', 'internal');
        $reply = $this->req($customer, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'SN 4711', 'visibility' => 'internal'])->assertCreated();
        $reply->assertJsonPath('data.visibility', 'customer')->assertJsonPath('data.status', 'in_progress');
        $bodies = array_column($this->req($customer, 'GET', "/api/v1/service-requests/$id")->json('data.messages'), 'body');
        $this->assertSame(['Welche Seriennummer hat das Handstück?', 'SN 4711'], $bodies, 'interne Nachricht bleibt für Kunden unsichtbar');
        $this->assertCount(3, $this->req($lead, 'GET', "/api/v1/service-requests/$id")->json('data.messages'));
    }

    public function test_zuweisung_und_wiedereroeffnung_als_neuer_vorgang_mit_verweis(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $id = $this->create($customer);
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/assign", ['assignee_id' => $customer->id])->assertUnprocessable()->assertJsonValidationErrors('assignee_id');
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/assign", ['assignee_id' => $tech->id])->assertOk()->assertJsonPath('data.assignee_id', $tech->id);
        $this->req($tech, 'GET', '/api/v1/service-requests?mine=1')->assertJsonCount(1, 'data');
        $this->req($tech, 'POST', "/api/v1/service-requests/$id/assign", ['assignee_id' => null])->assertForbidden();
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/reopen", ['reason' => 'Fehler wieder da'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->setStatus($id, 'completed');
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/reopen", [])->assertUnprocessable();
        $new = $this->req($lead, 'POST', "/api/v1/service-requests/$id/reopen", ['reason' => 'Fehler wieder da'])->assertCreated();
        $new->assertJsonPath('data.reopened_from_id', $id)->assertJsonPath('data.status', 'new')->assertJsonPath('data.number', 2)->assertJsonPath('data.reopen_reason', 'Fehler wieder da')->assertJsonPath('data.title', 'Handstück defekt');
        $this->req($lead, 'GET', "/api/v1/service-requests/$id")->assertJsonPath('data.status', 'completed');
    }

    public function test_anhaenge_sichtbarkeit_und_meldefunktion_sperrt_die_auslieferung(): void
    {
        Storage::fake('local');
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $id = $this->create($customer);
        $upload = fn (User $u, array $x = []) => $this->asUser($u->fresh(), 'web')->post("/api/v1/service-requests/$id/attachments", ['file' => UploadedFile::fake()->image('foto.png', 30, 30)] + $x, ['Accept' => 'application/json']);
        $own = $upload($customer)->assertCreated()->json('data');
        $internal = $upload($lead, ['visibility' => 'internal'])->assertCreated()->json('data');
        $this->assertNotSame($own['document_id'], $internal['document_id']);

        $custView = $this->req($customer, 'GET', "/api/v1/service-requests/$id")->json('data');
        $this->assertSame([$own['id']], array_column($custView['attachments'], 'id'), 'interne Anhänge bleiben für Kunden unsichtbar');
        $this->assertStringContainsString('keine Patienten', $custView['attachment_notice']);
        $this->assertCount(2, $this->req($lead, 'GET', "/api/v1/service-requests/$id")->json('data.attachments'));

        // Anhang an interner Nachricht erbt die Sichtbarkeit der Nachricht
        $msg = $this->req($lead, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'Intern', 'visibility' => 'internal'])->json('data.id');
        $this->req($customer, 'GET', "/api/v1/service-requests/$id")->assertJsonCount(1, 'data.attachments');
        $upload($lead, ['message_id' => $msg, 'visibility' => 'customer'])->assertCreated();
        $this->req($customer, 'GET', "/api/v1/service-requests/$id")->assertJsonCount(1, 'data.attachments');
        $upload($customer, ['message_id' => (string) Str::uuid()])->assertUnprocessable();

        // Meldefunktion
        $this->req($customer, 'POST', "/api/v1/service-attachments/{$own['id']}/report", [])->assertUnprocessable();
        $this->req($lead, 'POST', "/api/v1/service-attachments/{$own['id']}/report", ['reason' => 'Enthält Patientendaten'])->assertOk()->assertJsonPath('data.reported', true);
        $this->req($lead, 'POST', "/api/v1/service-attachments/{$own['id']}/report", ['reason' => 'nochmal'])->assertUnprocessable();
        $reported = collect($this->req($lead, 'GET', "/api/v1/service-requests/$id")->json('data.attachments'))->firstWhere('id', $own['id']);
        $this->assertTrue($reported['reported']);
        $this->req($customer, 'GET', "/api/v1/document-versions/{$reported['version_id']}/download")->assertStatus(423);
        $this->req($lead, 'GET', "/api/v1/document-versions/{$reported['version_id']}/download")->assertStatus(423);
        $this->setStatus($id, 'completed');
        $upload($customer)->assertUnprocessable();
    }
}
