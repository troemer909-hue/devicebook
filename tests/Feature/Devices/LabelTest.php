<?php

namespace Tests\Feature\Devices;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Labels\LabelRenderer;
use App\Models\DeviceQrToken;
use App\Models\LabelBatch;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-053: QR-Etiketten als PDF. */
class LabelTest extends TestCase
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
        $this->org = ['a1' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'a2' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'b1' => Organization::factory()->create(['tenant_id' => $this->b->id])];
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

    private function device(string $org = 'a1'): string
    {
        $this->actingAsSystem();
        $id = IsolationFixtures::device($this->org[$org]->tenant_id === $this->a->id ? $this->a : $this->b, $this->org[$org])->id;
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $id;
    }

    private function attach(User $u, string $parent, string $child, array $extra = [])
    {
        return $this->api($u, 'POST', "/api/v1/devices/$parent/components", ['child_device_id' => $child, ...$extra]);
    }

    /** @return array{0: string, 1: string} PDF-Inhalt */
    private function pdfOf(User $u, string $batchId): string
    {
        $r = $this->api($u, 'GET', "/api/v1/label-batches/$batchId/download")->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $content = $r->streamedContent();
        $this->assertStringStartsWith('%PDF', $content);

        return $content;
    }

    private function text(string $pdf): string
    {
        if (trim((string) shell_exec('command -v pdftotext')) === '') {
            $this->markTestSkipped('pdftotext nicht verfügbar');
        }
        $f = tempnam(sys_get_temp_dir(), 'lbl').'.pdf';
        file_put_contents($f, $pdf);
        $out = (string) shell_exec('pdftotext -layout '.escapeshellarg($f).' - 2>/dev/null');
        @unlink($f);

        return $out;
    }

    /** @return string[] Inhalte aller QR-Codes im PDF (leer, wenn kein Dekoder verfügbar ist) */
    private function decodeQr(string $pdf): array
    {
        $dir = sys_get_temp_dir().'/lbl'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/a.pdf", $pdf);
        shell_exec('pdftoppm -png -r 200 '.escapeshellarg("$dir/a.pdf").' '.escapeshellarg("$dir/p").' 2>/dev/null');
        $script = implode("\n", ['import sys,glob,json', 'import zxingcpp', 'from PIL import Image', 'out=[]', 'for f in sorted(glob.glob(sys.argv[1]+"/p*.png")):', '    out+= [r.text for r in zxingcpp.read_barcodes(Image.open(f))]', 'print(json.dumps(out))']);
        $json = shell_exec('python3 -c '.escapeshellarg($script).' '.escapeshellarg($dir).' 2>/dev/null');
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);

        return json_decode((string) $json, true) ?? [];
    }

    private function skipWithoutDecoder(): void
    {
        if (trim((string) shell_exec('command -v pdftoppm; python3 -c "import zxingcpp" 2>&1 && echo ok')) === '') {
            $this->markTestSkipped('pdftoppm/zxingcpp nicht verfügbar');
        }
        if (! str_contains((string) shell_exec('python3 -c "import zxingcpp; print(1)" 2>&1'), '1')) {
            $this->markTestSkipped('QR-Dekoder (zxing-cpp) nicht verfügbar');
        }
    }

    public function test_einzeletikett_enthaelt_lesbaren_qr_der_zum_geraet_fuehrt(): void
    {
        $this->skipWithoutDecoder();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $batch = $this->api($admin, 'POST', "/api/v1/devices/$d/labels")->assertStatus(202)->assertJsonPath('data.status', 'done')->assertJsonPath('data.printed', 1)->json('data');
        $pdf = $this->pdfOf($admin, $batch['id']);
        $codes = $this->decodeQr($pdf);
        $this->assertCount(1, $codes, 'Der QR-Code muss lesbar sein');
        $this->assertMatchesRegularExpression('#/q/[A-Za-z0-9_-]{43}$#', $codes[0]);
        $token = basename($codes[0]);
        $this->assertStringNotContainsString($d, $codes[0]);
        $this->assertSame($d, $this->api($admin, 'POST', '/api/v1/qr/resolve', ['token' => $token])->assertOk()->json('data.device_id'));
        $this->assertStringContainsString('Fixture-Gerät', $this->text($pdf));
    }

    public function test_sammelauftrag_ueberspringt_aktive_token_oder_ersetzt_sie_und_kennt_bogen_layout(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $ids = array_map(fn () => $this->device(), range(1, 30));
        $first = $this->api($admin, 'POST', "/api/v1/devices/{$ids[0]}/qr-tokens")->json('data.token');
        // new_only: Gerät mit aktivem Token wird übersprungen
        $r = $this->api($admin, 'POST', '/api/v1/labels', ['device_ids' => $ids, 'layout' => 'sheet'])->assertStatus(202)->assertJsonPath('data.printed', 29)->json('data');
        $this->assertSame([['device_id' => $ids[0], 'reason' => 'has_active_token']], $r['skipped']);
        $this->api($admin, 'POST', '/api/v1/qr/resolve', ['token' => $first])->assertOk(); // altes Etikett bleibt gültig
        $pdf = $this->pdfOf($admin, $r['id']);
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf), '29 Etiketten im Raster 3×8 ergeben zwei A4-Seiten');
        // reissue: ersetzt
        $r2 = $this->api($admin, 'POST', '/api/v1/labels', ['device_ids' => [$ids[0]], 'mode' => 'reissue'])->assertStatus(202)->assertJsonPath('data.printed', 1)->json('data');
        $this->api($admin, 'POST', '/api/v1/qr/resolve', ['token' => $first])->assertNotFound();
        $this->assertNotEmpty($this->pdfOf($admin, $r2['id']));
        $this->actingAsSystem();
        $this->assertSame(1, DeviceQrToken::query()->where('device_id', $ids[0])->where('status', 'active')->count());
    }

    public function test_layouts_bestimmen_die_seitengroesse(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $small = $this->api($admin, 'POST', "/api/v1/devices/$d/labels", ['layout' => 'small', 'mode' => 'reissue'])->assertStatus(202)->json('data.id');
        $pdf = $this->pdfOf($admin, $small);
        preg_match('#/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)\s+([\d.]+)#', $pdf, $m);
        $this->assertEqualsWithDelta(50 * 72 / 25.4, (float) $m[1], 0.5);
        $this->assertEqualsWithDelta(25 * 72 / 25.4, (float) $m[2], 0.5);
        $this->api($admin, 'POST', "/api/v1/devices/$d/labels", ['layout' => 'poster'])->assertUnprocessable()->assertJsonValidationErrors(['layout']);
    }

    public function test_einstellungen_je_mandant(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $adminB = $this->user($this->b, SystemRole::TenantAdmin);
        $this->assertSame('standard', $this->api($admin, 'GET', '/api/v1/labels/settings')->assertOk()->json('data.layout'));
        $cfg = ['layout' => 'small', 'show_name' => false, 'show_serial' => true, 'show_site' => true, 'footer' => 'Bei Fragen: Service'];
        $this->api($admin, 'PUT', '/api/v1/labels/settings', $cfg)->assertOk()->assertJsonPath('data.layout', 'small');
        $this->api($admin, 'PUT', '/api/v1/labels/settings', [...$cfg, 'layout' => 'x'])->assertUnprocessable();
        $this->assertSame($cfg, $this->api($admin, 'GET', '/api/v1/labels/settings')->json('data'));
        $this->assertSame('standard', $this->api($adminB, 'GET', '/api/v1/labels/settings')->json('data.layout'), 'andere Mandanten bleiben unberührt');
        $this->api($admin, 'PUT', '/api/v1/labels/settings', [...$cfg, 'layout' => 'sheet'])->assertOk();
        $this->assertSame('sheet', $this->api($admin, 'GET', '/api/v1/labels/settings')->json('data.layout')); // zweites Speichern ersetzt
        $this->api($this->user($this->a, SystemRole::Technician), 'PUT', '/api/v1/labels/settings', $cfg)->assertForbidden();
        // Inhalte folgen den Einstellungen
        $this->api($admin, 'PUT', '/api/v1/labels/settings', [...$cfg, 'layout' => 'standard', 'show_name' => false])->assertOk();
        $d = $this->device();
        $id = $this->api($admin, 'POST', "/api/v1/devices/$d/labels")->assertStatus(202)->json('data.id');
        $text = $this->text($this->pdfOf($admin, $id));
        $this->assertStringNotContainsString('Fixture-Gerät', $text);
        $this->assertStringContainsString('Bei Fragen: Service', $text);
    }

    public function test_sammelauftrag_nur_eigene_geraete_und_grenzen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $mine = $this->device();
        $this->api($admin, 'POST', '/api/v1/labels', ['device_ids' => []])->assertUnprocessable();
        $this->api($admin, 'POST', '/api/v1/labels', ['device_ids' => [$mine, '00000000-0000-4000-8000-000000000000']])->assertUnprocessable()->assertJsonValidationErrors(['device_ids']);
        $foreign = $this->device('b1');
        $this->api($admin, 'POST', '/api/v1/labels', ['device_ids' => [$mine, $foreign]])->assertUnprocessable();
        $this->assertSame(0, DeviceQrToken::query()->count(), 'nichts wurde ausgestellt');
        config(['labels.max_batch' => 2]);
        $this->api($admin, 'POST', '/api/v1/labels', ['device_ids' => [$mine, $this->device(), $this->device()]])->assertUnprocessable();
        // Nur lesende Rollen und Standortleiter ohne Standort
        $this->api($this->user($this->a, SystemRole::Employee, ['a1']), 'POST', '/api/v1/labels', ['device_ids' => [$mine]])->assertForbidden();
        $mgr = $this->user($this->a, SystemRole::SiteManager, ['a1']);
        $this->api($mgr, 'POST', '/api/v1/labels', ['device_ids' => [$mine]])->assertUnprocessable();
    }

    public function test_download_nur_fuer_ersteller_und_leitung_begrenzt_haltbar_mit_audit(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $tech = $this->user($this->a, SystemRole::Technician);
        $d = $this->device();
        $id = $this->api($tech, 'POST', "/api/v1/devices/$d/labels")->assertStatus(202)->json('data.id');
        $this->pdfOf($tech, $id);
        $this->pdfOf($admin, $id); // Leitung darf
        $other = $this->user($this->a, SystemRole::Technician);
        $this->api($other, 'GET', "/api/v1/label-batches/$id")->assertForbidden();
        $this->api($other, 'GET', "/api/v1/label-batches/$id/download")->assertForbidden();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/label-batches/$id/download")->assertNotFound();
        $this->actingAsSystem();
        $this->assertSame(2, AuditEvent::query()->where('event', 'document.downloaded')->count());
        $batch = LabelBatch::query()->findOrFail($id);
        $path = $batch->file_path;
        $batch->update(['expires_at' => now()->subMinute()]);
        $this->context()->leaveSystem();
        $this->api($tech, 'GET', "/api/v1/label-batches/$id/download")->assertStatus(410);
        $this->assertFalse($this->api($tech, 'GET', "/api/v1/label-batches/$id")->json('data.downloadable'));
        $this->artisan('labels:purge')->assertExitCode(0);
        $this->assertFalse(Storage::disk('local')->exists($path));
    }

    public function test_fehler_beim_erzeugen_aendert_keine_token_und_ausser_betrieb_wird_uebersprungen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $dead = $this->device();
        $this->api($admin, 'POST', "/api/v1/devices/$dead/decommission", ['date' => '2026-01-01', 'reason' => 'x'])->assertOk();
        $r = $this->api($admin, 'POST', '/api/v1/labels', ['device_ids' => [$d, $dead]])->assertStatus(202)->json('data');
        $this->assertSame([['device_id' => $dead, 'reason' => 'decommissioned']], $r['skipped']);
        $this->app->bind(LabelRenderer::class, fn () => new class extends LabelRenderer
        {
            public function render(array $labels, array $options): string
            {
                throw new \RuntimeException('Renderer kaputt');
            }
        });
        $d2 = $this->device();
        $failed = $this->api($admin, 'POST', "/api/v1/devices/$d2/labels")->assertStatus(202)->assertJsonPath('data.status', 'failed')->json('data');
        $this->assertStringNotContainsString('Renderer kaputt', json_encode($failed));
        $this->assertSame([], $this->api($admin, 'GET', "/api/v1/devices/$d2/qr-tokens")->json('data'), 'kein Token ausgestellt');
        $this->api($admin, 'GET', '/api/v1/label-batches/'.$failed['id'].'/download')->assertNotFound();
    }
}
