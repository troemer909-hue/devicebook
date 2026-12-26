<?php

namespace Tests\Feature\Reports;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\DocumentVersion;
use App\Models\Organization;
use App\Models\Report;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use App\Reports\DeviceSheetReport;
use App\Reports\PdfRenderer;
use App\Reports\ReportDocument;
use App\Reports\ReportManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-073: PDF-Engine, reproduzierbare Protokolle, Ablage als unveränderliche Dokumentversionen, vier Sprachen. */
class ReportTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    private function device(string $name = 'Röntgengerät Ünal'): string
    {
        $this->actingAsSystem();
        $d = IsolationFixtures::device($this->a, $this->org['a1']);
        $d->update(['name' => $name, 'serial_number' => 'SN-001']);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $d->id;
    }

    private function text(string $versionId): string
    {
        if (trim((string) shell_exec('command -v pdftotext')) === '') {
            $this->markTestSkipped('pdftotext (poppler-utils) fehlt in dieser Umgebung.');
        }
        $this->actingAsSystem();
        $v = DocumentVersion::query()->findOrFail($versionId);
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, Storage::disk('local')->get($v->storage_path));
        $out = (string) shell_exec('pdftotext -layout '.escapeshellarg($tmp).' - 2>/dev/null');
        unlink($tmp);

        return $out;
    }

    public function test_gleiche_eingabe_ergibt_byteweise_dasselbe_pdf(): void
    {
        $doc = new ReportDocument('t', 'de', 'Protokoll', '2027-03-01T10:00:00+00:00', [['Gerät', 'Pumpe']], [['heading' => 'A', 'rows' => [['k', 'v']]]], 'Fuß');
        $r = app(PdfRenderer::class);
        $first = $r->render($doc);
        sleep(2);
        $this->assertSame($first, $r->render($doc), 'Zeitstempel und Datei-ID folgen dem Dokument, nicht der Uhr');
        $this->assertStringStartsWith('%PDF', $first);
        $other = new ReportDocument('t', 'de', 'Protokoll', '2027-03-01T10:00:00+00:00', [['Gerät', 'Pumpe 2']], [], 'Fuß');
        $this->assertNotSame($first, $r->render($other));
        $this->assertSame($doc->hash(), (new ReportDocument('t', 'de', 'Protokoll', '2027-03-01T10:00:00+00:00', [['Gerät', 'Pumpe']], [['heading' => 'A', 'rows' => [['k', 'v']]]], 'Fuß'))->hash());
    }

    public function test_alle_vier_sprachen_werden_gesetzt_eingegebene_inhalte_bleiben_unveraendert(): void
    {
        $d = $this->device('Röntgengerät Ünal Привет Şğİı');
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $expect = ['de' => ['Gerätedatenblatt', 'Seriennummer'], 'en' => ['Device data sheet', 'Serial number'], 'ru' => ['Паспорт устройства', 'Серийный номер'], 'tr' => ['Cihaz veri sayfası', 'Seri numarası']];
        foreach ($expect as $locale => [$title, $label]) {
            $res = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet', 'locale' => $locale])->assertStatus(202)->assertJsonPath('data.status', 'done');
            $text = $this->text($res->json('data.document_version_id'));
            $this->assertStringContainsString($title, $text, "Titel in $locale");
            $this->assertStringContainsString($label, $text, "Beschriftung in $locale");
            $this->assertStringContainsString('Röntgengerät Ünal Привет Şğİı', $text, "eingegebener Name unverändert in $locale");
            $this->assertStringContainsString('SN-001', $text);
        }
    }

    public function test_ablage_als_dokumentversion_mit_hash_und_wiederverwendung(): void
    {
        Carbon::setTestNow('2027-05-05 10:00:00');
        $d = $this->device();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $one = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet', 'locale' => 'de'])->assertStatus(202)->json('data');
        $this->actingAsSystem();
        $v = DocumentVersion::query()->findOrFail($one['document_version_id']);
        $this->assertSame($one['pdf_sha256'], $v->sha256);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($v->storage_path)), $v->sha256);
        $this->assertSame('clean', $v->scan_status);
        $this->assertSame('application/pdf', $v->mime);
        // gleiche Eingabe: kein neuer Auftrag, keine neue Fassung
        $again = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet', 'locale' => 'de'])->assertOk()->json('data');
        $this->assertSame($one['id'], $again['id']);
        $this->assertSame(1, DocumentVersion::query()->count());
        // geänderte Eingabe (neuer Tag): neue Fassung desselben Dokuments, die alte bleibt unverändert
        Carbon::setTestNow('2027-05-06 10:00:00');
        $two = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet', 'locale' => 'de'])->assertStatus(202)->json('data');
        $this->assertSame($one['document_id'], $two['document_id']);
        $this->assertNotSame($one['document_version_id'], $two['document_version_id']);
        $this->actingAsSystem();
        $this->assertSame([1, 2], DocumentVersion::query()->orderBy('version_no')->pluck('version_no')->all());
        $this->assertSame($one['pdf_sha256'], DocumentVersion::query()->findOrFail($one['document_version_id'])->sha256, 'Fassung 1 bleibt unverändert');
        // andere Sprache: eigenes Dokument
        $en = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet', 'locale' => 'en'])->assertStatus(202)->json('data');
        $this->assertNotSame($one['document_id'], $en['document_id']);
    }

    public function test_fehler_rechte_und_mandantentrennung(): void
    {
        $d = $this->device();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'gibt-es-nicht'])->assertUnprocessable()->assertJsonValidationErrors(['report_type']);
        $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet', 'locale' => 'fr'])->assertUnprocessable()->assertJsonValidationErrors(['locale']);
        $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet', 'subject_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors(['subject_id']);
        $id = $this->api($lead, 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet'])->assertStatus(202)->json('data.id');
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'POST', "/api/v1/devices/$d/reports", ['report_type' => 'device_sheet'])->assertForbidden();
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'GET', "/api/v1/reports/$id")->assertOk();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/reports/$id")->assertNotFound();
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'GET', "/api/v1/reports/$id")->assertNotFound();
        $this->assertCount(1, $this->api($lead, 'GET', "/api/v1/devices/$d/reports")->assertOk()->json('data'));
    }

    public function test_fehlgeschlagener_auftrag_wird_festgehalten(): void
    {
        $d = $this->device();
        $this->actingAsSystem();
        $device = Device::query()->findOrFail($d);
        $user = $this->user($this->a, SystemRole::ServiceLead);
        $this->actingAsSystem();
        $report = Report::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $device->organization_id, 'device_id' => $d, 'report_type' => 'device_sheet', 'subject_id' => (string) Str::uuid(), 'locale' => 'de', 'status' => 'queued', 'created_by' => $user->id]);
        app(ReportManager::class)->process($report);
        $this->assertSame('failed', $report->refresh()->status);
        $this->assertSame('subject_missing', $report->error);
        // ein bereits abgeschlossener oder fehlgeschlagener Auftrag wird nicht erneut verarbeitet
        app(ReportManager::class)->process($report);
        $this->assertSame('failed', $report->refresh()->status);
        $this->assertNotNull(DeviceSheetReport::class);
    }
}
