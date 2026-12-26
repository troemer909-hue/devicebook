<?php

namespace Tests\Feature\Reports;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\DocumentVersion;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-085: Abschlussbericht Service als unveränderliche PDF-Fassung im Vorgang und in der Geräteakte. */
class ServiceReportTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Organization $org;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();
        if (trim((string) shell_exec('command -v pdftotext')) === '') {
            $this->markTestSkipped('pdftotext (poppler-utils) fehlt in dieser Umgebung.');
        }
        Storage::fake('local');
        config(['security.rate_limits.api' => 100000]);
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->org = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->device = IsolationFixtures::device($this->a, $this->org);
        $this->device->update(['name' => 'Laser Çelik', 'serial_number' => 'SN-85']);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function user(SystemRole $role, bool $customer = false, string $name = 'Person'): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['name' => $name, 'tenant_id' => $this->a->id, 'organization_scope' => $customer ? OrganizationScope::Assigned : OrganizationScope::All]);
        if ($customer) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->org->id]);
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

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    private function text(string $versionId): string
    {
        $this->actingAsSystem();
        $v = DocumentVersion::query()->findOrFail($versionId);
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, Storage::disk('local')->get($v->storage_path));
        $out = (string) shell_exec('pdftotext -layout '.escapeshellarg($tmp).' - 2>/dev/null');
        unlink($tmp);

        return $out;
    }

    public function test_bericht_nur_nach_abschluss_mit_arbeiten_und_verknuepften_protokollen_und_ohne_interne_nachrichten(): void
    {
        $customer = $this->user(SystemRole::CustomerAdmin, true, 'Kundin Klein');
        $lead = $this->user(SystemRole::ServiceLead, false, 'Leo Leitung');
        $tech = $this->user(SystemRole::Technician, false, 'Tamara Techniker');
        $id = $this->api($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->device->id, 'title' => 'Handstück defekt', 'description' => 'Zeigt Fehler 12', 'priority' => 'high'])->assertCreated()->json('data.id');
        $this->api($lead, 'POST', "/api/v1/service-requests/$id/assign", ['assignee_id' => $tech->id])->assertOk();
        $body = ['device_id' => $this->device->id, 'report_type' => 'service_report', 'subject_id' => $id, 'locale' => 'de'];
        $this->api($lead, 'POST', "/api/v1/devices/{$this->device->id}/reports", $body)->assertUnprocessable()->assertJsonValidationErrors('subject_id');

        $go = fn (User $u, string $to) => $this->api($u, 'POST', "/api/v1/service-requests/$id/transition", ['status' => $to])->assertOk();
        $go($tech, 'in_progress');
        $go($tech, 'scheduled');
        $go($tech, 'in_work');
        $this->api($tech, 'POST', "/api/v1/service-requests/$id/work-orders", ['performed_on' => '2026-05-02', 'work_done' => 'Handstück getauscht', 'duration_minutes' => 45])->assertCreated();
        $this->api($lead, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'GEHEIM-INTERN', 'visibility' => 'internal'])->assertCreated();
        $this->actingAsSystem();
        $task = MaintenanceTask::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org->id, 'device_id' => $this->device->id, 'title' => 'Jahreswartung Laser', 'status' => 'done', 'kind' => 'maintenance', 'completed_on' => '2026-05-03']);
        $this->context()->leaveSystem();
        $this->api($tech, 'POST', "/api/v1/service-requests/$id/linked-tasks", ['task_id' => $task->id])->assertCreated();
        $this->api($tech, 'POST', "/api/v1/service-requests/$id/linked-tasks", ['task_id' => (string) Str::uuid()])->assertUnprocessable();
        $go($tech, 'review');
        $go($lead, 'completed');

        $this->api($customer, 'POST', "/api/v1/devices/{$this->device->id}/reports", $body)->assertForbidden();
        $report = $this->api($lead, 'POST', "/api/v1/devices/{$this->device->id}/reports", $body)->assertStatus(202)->json('data');
        $done = $this->api($lead, 'GET', "/api/v1/reports/{$report['id']}")->assertOk()->json('data');
        $this->assertSame('done', $done['status']);
        $text = $this->text($done['document_version_id']);
        foreach (['Servicebericht: SR-00001', 'Laser Çelik', 'SN-85', 'Handstück getauscht', 'Jahreswartung Laser', 'Tamara Techniker', 'Fehler 12'] as $needle) {
            $this->assertStringContainsString($needle, $text, $needle);
        }
        $this->assertStringNotContainsString('GEHEIM-INTERN', $text);

        // erscheint im Vorgang (für den Betreiber sichtbar) mit Rückmeldung, und in der Geräteakte
        $detail = $this->api($customer, 'GET', "/api/v1/service-requests/$id")->assertOk()->json('data');
        $this->assertCount(1, $detail['attachments']);
        $this->assertStringContainsString('servicebericht', strtolower($detail['attachments'][0]['name']));
        $this->assertContains('Der Abschlussbericht zu diesem Vorgang liegt vor und ist als Anhang abrufbar.', array_column($detail['messages'], 'body'));
        $this->api($customer, 'GET', "/api/v1/document-versions/{$detail['attachments'][0]['version_id']}/download")->assertOk();
        $this->assertContains($done['document_id'], array_column($this->api($customer, 'GET', '/api/v1/documents?device_id='.$this->device->id)->json('data'), 'id'));

        // gleiche Eingabe: derselbe Bericht, keine zweite Fassung
        $again = $this->api($lead, 'POST', "/api/v1/devices/{$this->device->id}/reports", $body)->assertOk()->json('data');
        $this->assertSame($report['id'], $again['id']);
        $this->actingAsSystem();
        $this->assertSame(1, DocumentVersion::query()->where('document_id', $done['document_id'])->count());
        $this->assertSame(1, ServiceRequest::query()->whereKey($id)->count());
    }
}
