<?php

namespace Tests\Feature\Reports;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistVersion;
use App\Models\DocumentVersion;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-074/075: Wartungs- und Prüfprotokoll als unveränderliche PDF-Fassungen. */
class TaskReportTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (trim((string) shell_exec('command -v pdftotext')) === '') {
            $this->markTestSkipped('pdftotext (poppler-utils) fehlt in dieser Umgebung.');
        }
        Storage::fake('local');
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org['a1'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['a2'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function user(Tenant $t, SystemRole $role, array $orgs = [], array $attrs = []): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create($attrs + ['tenant_id' => $t->id, 'organization_scope' => $orgs ? OrganizationScope::Assigned : OrganizationScope::All]);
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
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    /** Gerät und freigegebene Checkliste (Ja/Nein, Messwert, Foto) mit Plan der Art maintenance oder inspection. @return array{0: string, 1: string} Gerät, Aufgabe */
    private function task(string $kind, User $lead): array
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org['a1']);
        $device->update(['commissioned_on' => now()->subMonths(6)->toDateString(), 'name' => 'Laser Çelik Привет', 'serial_number' => 'SN-77']);
        $req = IsolationFixtures::deviceRequirement($device, $kind);
        $list = Checklist::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $device->device_type_id, 'kind' => $kind, 'name' => 'Liste']);
        $v = ChecklistVersion::query()->create(['tenant_id' => $this->a->id, 'checklist_id' => $list->id, 'version' => 1]);
        $mk = fn (int $n, array $a) => ChecklistItem::query()->create(['tenant_id' => $this->a->id, 'checklist_version_id' => $v->id, 'sort_order' => $n] + $a);
        $mk(1, ['key' => 'sicht', 'type' => 'yes_no', 'label' => 'Sichtprüfung', 'required' => true]);
        $mk(2, ['key' => 'druck', 'type' => 'measurement', 'label' => 'Betriebsdruck', 'unit' => 'bar', 'target_nominal' => 6, 'target_min' => 5.5, 'target_max' => 6.5, 'source_kind' => 'manufacturer', 'source_text' => 'Anleitung 4.2']);
        $mk(3, ['key' => 'foto', 'type' => 'photo', 'label' => 'Typenschild']);
        $v->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->context()->leaveSystem();
        $this->context()->clear();
        $body = ['deadline_requirement_id' => $req->id, 'checklist_id' => $list->id];
        if ($kind === 'inspection') {
            $type = $this->api($lead, 'POST', '/api/v1/inspection-types', ['name' => 'Sicherheit '.uniqid()])->json('data.id');
            $this->api($lead, 'POST', "/api/v1/devices/{$device->id}/inspection-plans", $body + ['inspection_type_id' => $type])->assertCreated();
            $task = $this->api($lead, 'GET', '/api/v1/inspection-tasks')->json('data.0.id');
        } else {
            $this->api($lead, 'POST', "/api/v1/devices/{$device->id}/maintenance-plans", $body)->assertCreated();
            $task = $this->api($lead, 'GET', '/api/v1/maintenance-tasks')->json('data.0.id');
        }

        return [$device->id, $task];
    }

    private function photo(User $user, string $deviceId): string
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $user->forgetPermissionCache();
        $res = $this->actingAs($user->fresh(), 'web')->post('/api/v1/documents', ['device_id' => $deviceId, 'title' => 'Typenschild', 'document_type' => 'photo', 'file' => UploadedFile::fake()->image('schild.png', 80, 60)], ['Accept' => 'application/json']);
        $res->assertCreated();

        return $res->json('data.id');
    }

    private function text(string $versionId): string
    {
        $this->actingAsSystem();
        $v = DocumentVersion::query()->findOrFail($versionId);
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, Storage::disk('local')->get($v->storage_path));
        $out = (string) shell_exec('pdftotext -layout '.escapeshellarg($tmp).' - 2>/dev/null');
        $images = (string) shell_exec('pdfimages -list '.escapeshellarg($tmp).' 2>/dev/null');
        unlink($tmp);

        return $out."\n[bilder:".max(0, count(array_filter(explode("\n", trim($images)))) - 2).']';
    }

    public function test_wartungsprotokoll_mit_messwerten_messmittel_foto_und_verantwortlicher_person(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician, [], ['name' => 'Tamara Techniker']);
        [$d, $t] = $this->task('maintenance', $lead);
        $photo = $this->photo($lead, $d);
        $inst = $this->api($lead, 'POST', '/api/v1/instruments', ['name' => 'Manometer M1', 'serial_number' => 'MM-1'])->json('data.id');
        $this->api($lead, 'POST', "/api/v1/instruments/$inst/calibrations", ['calibrated_on' => now()->toDateString(), 'result' => 'passed'])->assertCreated();
        $this->api($tech, 'POST', "/api/v1/maintenance-tasks/$t/complete", ['completed_on' => now()->toDateString(), 'results' => ['sicht' => true, 'druck' => 7.1, 'foto' => $photo], 'instrument_ids' => [$inst], 'note' => 'Filter getauscht'])->assertOk();
        // das Protokoll ist erst nach dem Abschluss abrufbar
        $res = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'maintenance_report', 'subject_id' => $t, 'locale' => 'de'])->assertStatus(202)->assertJsonPath('data.status', 'done');
        $text = $this->text($res->json('data.document_version_id'));
        foreach (['Wartungsprotokoll', 'Laser Çelik Привет', 'SN-77', 'Tamara Techniker', 'Sichtprüfung', 'Betriebsdruck', '7.1 bar', 'Hersteller: Anleitung', 'Außerhalb', 'Manometer M1', 'MM-1', 'Filter getauscht', 'Hersteller: Anleitung'] as $needle) {
            $this->assertStringContainsString($needle, $text, $needle);
        }
        $this->assertStringContainsString('6 bar (5.5 – 6.5', $text);
        $this->assertStringContainsString('[bilder:1]', $text, 'das Foto ist eingebettet');
        $this->assertStringNotContainsString('rechtskonform zertifiziert', $text);
        // unveränderlich und wiederabrufbar: gleiche Eingabe liefert dasselbe Protokoll
        $again = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'maintenance_report', 'subject_id' => $t, 'locale' => 'de'])->assertOk();
        $this->assertSame($res->json('data.id'), $again->json('data.id'));
        $this->assertSame($res->json('data.pdf_sha256'), $again->json('data.pdf_sha256'));
    }

    public function test_pruefprotokoll_mit_hinweistext_maengeln_und_korrekturfassung(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        [$d, $t] = $this->task('inspection', $lead);
        $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'inspection_report', 'subject_id' => $t])->assertUnprocessable()->assertJsonValidationErrors(['subject_id']);
        $this->api($lead, 'POST', "/api/v1/inspection-tasks/$t/complete", ['completed_on' => now()->toDateString(), 'result' => 'failed', 'results' => ['sicht' => false, 'druck' => 4.9],
            'findings' => [['severity' => 'critical', 'description' => 'Schutzleiter fehlt', 'follow_up' => true]]])->assertOk();
        $one = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'inspection_report', 'subject_id' => $t, 'locale' => 'de'])->assertStatus(202)->json('data');
        $text = $this->text($one['document_version_id']);
        foreach (['Prüfprotokoll', 'Nicht bestanden', 'Schutzleiter fehlt', 'Kritisch', 'Betriebsdruck', 'Hersteller: Anleitung'] as $needle) {
            $this->assertStringContainsString($needle, $text, $needle);
        }
        $flat = preg_replace('/\s+/u', ' ', $text);
        $this->assertStringContainsString('keine automatische technische oder rechtliche Sicherheitsfreigabe', $flat);
        $this->assertStringContainsString('nicht als pauschal rechtskonform', $flat);
        // Korrektur des Ergebnisses: neues Protokoll als neue Fassung desselben Dokuments, Fassung 1 bleibt unverändert
        $this->api($lead, 'POST', "/api/v1/inspection-tasks/$t/amend", ['result' => 'passed_with_findings', 'reason' => 'Messwert nachgetragen', 'results' => ['sicht' => true, 'druck' => 6.1], 'findings' => [['severity' => 'minor', 'description' => 'Typenschild verblasst']]])->assertCreated();
        $two = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'inspection_report', 'subject_id' => $t, 'locale' => 'de'])->assertStatus(202)->json('data');
        $this->assertSame($one['document_id'], $two['document_id']);
        $this->assertNotSame($one['pdf_sha256'], $two['pdf_sha256']);
        $text2 = $this->text($two['document_version_id']);
        $this->assertStringContainsString('Bestanden mit Mängeln', $text2);
        $this->assertStringContainsString('Messwert nachgetragen', $text2);
        $this->assertStringContainsString('Typenschild verblasst', $text2);
        $this->assertSame($one['pdf_sha256'], DocumentVersion::query()->findOrFail($one['document_version_id'])->sha256, 'Fassung 1 bleibt unverändert');
        $this->assertSame(2, DocumentVersion::query()->where('document_id', $one['document_id'])->count());
    }

    public function test_hinweistext_in_allen_sprachen_und_zugriffsgrenzen(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        [$d, $t] = $this->task('inspection', $lead);
        $this->api($lead, 'POST', "/api/v1/inspection-tasks/$t/complete", ['completed_on' => now()->toDateString(), 'result' => 'passed', 'results' => ['sicht' => true]])->assertOk();
        $expect = ['en' => 'does not issue any automatic technical or legal safety clearance', 'ru' => 'не выдаёт автоматического технического или правового допуска', 'tr' => 'otomatik teknik veya yasal güvenlik onayı vermez'];
        foreach ($expect as $locale => $needle) {
            $res = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'inspection_report', 'subject_id' => $t, 'locale' => $locale])->assertStatus(202);
            $this->assertStringContainsString(preg_replace('/\s+/u', ' ', $needle), preg_replace('/\s+/u', ' ', $this->text($res->json('data.document_version_id'))), $locale);
        }
        // Aufgabe eines anderen Geräts, fremder Mandant, fremde Organisation
        $other = IsolationFixtures::device($this->a, $this->org['a1']);
        $this->api($lead, 'POST', "/api/v1/devices/{$other->id}/reports", ['report_type' => 'inspection_report', 'subject_id' => $t])->assertUnprocessable();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'inspection_report', 'subject_id' => $t])->assertNotFound();
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'inspection_report', 'subject_id' => $t])->assertNotFound();
        $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'inspection_report', 'subject_id' => (string) Str::uuid()])->assertUnprocessable();
    }
}
