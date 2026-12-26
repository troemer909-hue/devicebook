<?php

namespace Tests\Feature\Exports;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use App\Models\ExportRun;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-093: Berichtscenter – Auswertungen als Job, Sichtbarkeit, Geräteakte als ZIP, Verlauf. */
class ReportCenterTest extends TestCase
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
        Storage::fake('local');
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

    private function doc(Device $device, string $title, string $visibility, string $scan = 'clean', string $content = 'INHALT'): Document
    {
        $this->actingAsSystem();
        $doc = Document::query()->create(['tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'title' => $title, 'document_type' => 'manual', 'visibility' => $visibility]);
        DocumentLink::query()->create(['tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'document_id' => $doc->id, 'linkable_type' => 'device', 'linkable_id' => $device->id]);
        $path = 'documents/'.$device->tenant_id.'/'.$doc->id.'/v1';
        Storage::disk('local')->put($path, $content);
        $v = DocumentVersion::query()->create(['tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'document_id' => $doc->id, 'version_no' => 1, 'original_name' => $title.'.pdf', 'mime' => 'application/pdf', 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'storage_path' => $path, 'scan_status' => $scan, 'scanned_at' => now()]);
        $doc->update(['current_version_id' => $v->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $doc;
    }

    /** Auftrag starten, Job läuft in der Testumgebung synchron; liefert den fertigen Lauf. */
    private function runReport(User $u, array $body): array
    {
        $r = $this->req($u, 'POST', '/api/v1/exports/reports', $body)->assertStatus(202);

        return $this->req($u, 'GET', '/api/v1/exports/'.$r->json('data.id'))->assertOk()->json('data');
    }

    private function fileOf(User $u, string $id): string
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $resp = $this->actingAs($u->fresh(), 'web')->get("/api/v1/exports/$id/download");
        $resp->assertOk();

        return $resp->streamedContent();
    }

    public function test_auswertungen_zeigen_nur_sichtbare_daten_und_laufen_als_job(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $c1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->req($lead, 'POST', "/api/v1/devices/{$this->dev['a1']->id}/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24, 'provider' => 'GarantieGeber1'])->assertCreated();
        $this->req($lead, 'POST', "/api/v1/devices/{$this->dev['a2']->id}/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24, 'provider' => 'GarantieGeber2'])->assertCreated();
        $this->req($c1, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Defekt'])->assertCreated();

        $this->req($lead, 'POST', '/api/v1/exports/reports', ['type' => 'nope'])->assertUnprocessable();
        $this->req($lead, 'POST', '/api/v1/exports/reports', ['type' => 'service', 'from' => '2026-05-01', 'to' => '2026-01-01'])->assertUnprocessable();
        $this->req($this->user($this->a, SystemRole::ReadOnly), 'POST', '/api/v1/exports/reports', ['type' => 'inventory'])->assertForbidden();

        foreach (['inventory', 'deadlines', 'service', 'warranties'] as $type) {
            $own = $this->runReport($c1, ['type' => $type]);
            $all = $this->runReport($lead, ['type' => $type]);
            $this->assertSame('done', $own['status'], $type);
            $this->assertTrue($own['downloadable']);
            $ownCsv = $this->fileOf($c1, $own['id']);
            $allCsv = $this->fileOf($lead, $all['id']);
            $this->assertStringStartsWith("\xEF\xBB\xBF", $ownCsv);
            $this->assertStringNotContainsString($this->dev['a2']->name.';', $ownCsv, "$type: fremde Kundenorganisation");
            if ($type === 'warranties') {
                $this->assertStringContainsString('GarantieGeber1', $ownCsv);
                $this->assertStringNotContainsString('GarantieGeber2', $ownCsv);
                $this->assertStringContainsString('GarantieGeber2', $allCsv);
            }
            if ($type === 'service') {
                $this->assertStringContainsString('SR-', $ownCsv);
            }
            if ($type === 'inventory') {
                $this->assertStringContainsString($this->dev['a1']->name, $ownCsv);
                $this->assertStringContainsString($this->dev['a2']->name, $allCsv);
                $this->assertStringNotContainsString($this->dev['b1']->name, $allCsv, 'anderer Mandant');
            }
        }
        // Abruf nur durch den Ersteller (oder Serviceleitung)
        $run = $this->runReport($c1, ['type' => 'inventory']);
        $other = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->req($other, 'GET', "/api/v1/exports/{$run['id']}/download")->assertForbidden();
    }

    public function test_geraeteakte_als_zip_nur_mit_sichtbaren_und_freigegebenen_dokumenten(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $c1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $d = $this->dev['a1'];
        $this->doc($d, 'Anleitung', 'customer_visible', 'clean', 'KUNDENDOK');
        $this->doc($d, 'Intern', 'internal', 'clean', 'INTERNDOK');
        $this->doc($d, 'Verseucht', 'customer_visible', 'infected', 'BOESE');
        $this->doc($d, 'Ungeprueft', 'customer_visible', 'pending', 'OFFEN');

        $this->req($c1, 'POST', '/api/v1/exports/reports', ['type' => 'device_file'])->assertUnprocessable();
        $this->req($c1, 'POST', '/api/v1/exports/reports', ['type' => 'device_file', 'device_id' => $this->dev['a2']->id])->assertUnprocessable();

        $zipOf = function (User $u, array $body) {
            $run = $this->runReport($u, ['type' => 'device_file'] + $body);
            $this->assertSame('done', $run['status']);
            $tmp = tempnam(sys_get_temp_dir(), 't');
            file_put_contents($tmp, $this->fileOf($u, $run['id']));
            $z = new \ZipArchive;
            $this->assertTrue($z->open($tmp));
            $out = [];
            for ($i = 0; $i < $z->numFiles; $i++) {
                $out[$z->getNameIndex($i)] = (string) $z->getFromIndex($i);
            }
            $z->close();
            unlink($tmp);

            return $out;
        };
        $customer = $zipOf($c1, ['device_id' => $d->id]);
        $names = implode('|', array_keys($customer));
        $this->assertStringContainsString('KUNDENDOK', implode('', $customer));
        $this->assertStringNotContainsString('INTERNDOK', implode('', $customer), 'intern bleibt dem Betreiber verborgen');
        $this->assertStringNotContainsString('BOESE', implode('', $customer));
        $this->assertStringNotContainsString('OFFEN', implode('', $customer));
        $this->assertStringContainsString('nicht-enthalten.txt', $names);
        $this->assertStringContainsString('Verseucht', $customer['nicht-enthalten.txt']);

        $service = $zipOf($lead, ['device_id' => $d->id]);
        $this->assertStringContainsString('INTERNDOK', implode('', $service), 'Service sieht auch interne Dokumente');
        $this->assertStringNotContainsString('BOESE', implode('', $service), 'gesperrte nie');

        // Vertragsende: alle Geräte einer Kundenorganisation
        $bulk = $zipOf($c1, ['organization_id' => $this->org['a1']->id]);
        $this->assertStringContainsString('KUNDENDOK', implode('', $bulk));
        $this->assertNotContains('x', array_keys($bulk));
        $this->assertSame(1, ExportRun::query()->where('kind', 'device_file')->where('created_by', $c1->id)->where('filters->device_id', $d->id)->count());
    }

    public function test_fehlgeschlagener_auftrag_bleibt_sichtbar(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->actingAsSystem();
        $run = ExportRun::query()->create(['tenant_id' => $this->a->id, 'created_by' => $lead->id, 'created_by_name' => 'x', 'kind' => 'inventory', 'columns' => [], 'filters' => [], 'status' => 'failed', 'error' => 'Fehlermeldung']);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $list = $this->req($lead, 'GET', '/api/v1/exports')->assertOk()->json('data');
        $this->assertSame('failed', $list[0]['status']);
        $this->assertSame('Fehlermeldung', $list[0]['error']);
        $this->assertFalse($list[0]['downloadable']);
        $this->req($lead, 'GET', "/api/v1/exports/{$run->id}/download")->assertNotFound();
    }

    public function test_verlauf_zeigt_nur_eigene_auftraege_und_mandanten_sind_getrennt(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $c1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $c2 = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $leadB = $this->user($this->b, SystemRole::ServiceLead);
        $mine = $this->runReport($c1, ['type' => 'inventory'])['id'];
        $theirs = $this->runReport($c2, ['type' => 'deadlines'])['id'];
        $b = $this->runReport($leadB, ['type' => 'inventory'])['id'];
        $this->assertSame([$mine], array_column($this->req($c1, 'GET', '/api/v1/exports')->json('data'), 'id'));
        $this->assertEqualsCanonicalizing([$mine, $theirs], array_column($this->req($lead, 'GET', '/api/v1/exports')->json('data'), 'id'));
        $this->assertSame([$b], array_column($this->req($leadB, 'GET', '/api/v1/exports')->json('data'), 'id'));
        $this->req($c1, 'GET', "/api/v1/exports/$theirs")->assertForbidden();
        $this->req($lead, 'GET', "/api/v1/exports/$b")->assertNotFound();
    }
}
