<?php

namespace Tests\Feature\Documents;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Documents\DocumentManager;
use App\Documents\Scan\ClamAvScanner;
use App\Documents\Scan\ScanResult;
use App\Documents\Scan\SignatureScanner;
use App\Documents\Scan\VirusScanner;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-055/056: Dokumentenzentrum, Quarantäne und Virenscan. */
class DocumentTest extends TestCase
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

    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    private function upload(User $u, string $uri, array $data, string $method = 'POST')
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $u->unsetRelation('tenant');
        $u->forgetPermissionCache();

        return $this->actingAs($u->fresh(), 'web')->call($method, '/api/v1'.$uri, $data, [], array_filter(['file' => $data['file'] ?? null], fn ($f) => $f instanceof UploadedFile), ['HTTP_ACCEPT' => 'application/json']);
    }

    private function file(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function newDoc(User $u, string $device, array $extra = [], ?UploadedFile $file = null)
    {
        return $this->upload($u, '/documents', ['device_id' => $device, 'title' => 'Bedienungsanleitung', 'document_type' => 'manual', 'file' => $file ?? $this->file('anleitung.pdf', self::PDF), ...$extra]);
    }

    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAHrSy/QAAAABJRU5ErkJggg==');
    }

    private function docx(bool $valid = true): string
    {
        $f = tempnam(sys_get_temp_dir(), 'dx');
        $z = new \ZipArchive;
        $z->open($f, \ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');
        $z->addFromString($valid ? 'word/document.xml' : 'other.txt', '<w/>');
        $z->close();
        $c = (string) file_get_contents($f);
        @unlink($f);

        return $c;
    }

    public function test_upload_prueft_inhalt_nicht_endung(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $d = $this->device();
        $r = $this->newDoc($tech, $d)->assertCreated();
        $v = $r->json('data.current_version');
        $this->assertSame('clean', $v['scan_status']);
        $this->assertSame(1, $v['version_no']);
        $this->assertSame(hash('sha256', self::PDF), $v['sha256']);
        $this->assertSame('anleitung.pdf', $v['original_name']);
        $this->assertNull($r->json('data.pending_version'));
        // erlaubt: Bild, Text, echtes DOCX
        $this->newDoc($tech, $d, [], $this->file('foto.png', $this->png()))->assertCreated();
        $this->newDoc($tech, $d, [], $this->file('liste.csv', "a;b\n1;2\n"))->assertCreated();
        $this->newDoc($tech, $d, [], $this->file('brief.docx', $this->docx()))->assertCreated();
        // abgelehnt: ausführbarer Inhalt mit harmloser Endung, falsche Endung zum Inhalt, getarntes ZIP, leer
        $this->newDoc($tech, $d, [], $this->file('skript.pdf', "<?php echo 'x';"))->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->newDoc($tech, $d, [], $this->file('bild.pdf', $this->png()))->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->newDoc($tech, $d, [], $this->file('tarnung.docx', $this->docx(false)))->assertUnprocessable();
        $this->newDoc($tech, $d, [], $this->file('programm.exe', "MZ\x90\x00\x03\x00"))->assertUnprocessable();
        $this->newDoc($tech, $d, [], $this->file('leer.pdf', ''))->assertUnprocessable();
        config(['documents.max_size_kb' => 1]);
        $this->newDoc($tech, $d, [], $this->file('gross.pdf', self::PDF.str_repeat('A', 2048)))->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->newDoc($tech, $d, ['document_type' => 'geheim'])->assertUnprocessable()->assertJsonValidationErrors(['document_type']);
        // Gerät eines fremden Mandanten ist nicht auffindbar; Leserolle darf nicht hochladen
        $this->newDoc($tech, $this->device('b1'))->assertNotFound();
        $this->newDoc($this->user($this->a, SystemRole::ReadOnly), $d)->assertForbidden();
        $this->actingAsSystem();
        $this->assertSame(4, Document::query()->count());
    }

    public function test_datei_liegt_ausserhalb_des_webverzeichnisses_und_nur_der_berechtigte_abruf_liefert_sie(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $d = $this->device();
        $doc = $this->newDoc($tech, $d)->assertCreated()->json('data');
        $vid = $doc['current_version']['id'];
        $this->actingAsSystem();
        $path = DocumentVersion::query()->findOrFail($vid)->storage_path;
        $this->context()->leaveSystem();
        $this->assertStringStartsWith('documents/', $path);
        $this->assertStringNotContainsString('anleitung', $path, 'zufälliger Speichername');
        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertFalse(Storage::disk('public')->exists($path));
        $this->assertStringNotContainsString(public_path(), Storage::disk('local')->path($path));
        $this->assertStringNotContainsString('storage_path', json_encode($doc));
        $this->assertStringNotContainsString($path, json_encode($doc));
        foreach (["/storage/$path", "/$path", '/storage/documents'] as $url) {
            $this->assertStringNotContainsString('1 0 obj<<>>endobj', (string) $this->get($url)->getContent(), 'Datei darf nicht über eine Adresse erreichbar sein');
        }
        // berechtigter Abruf: Anhang, Typ neutral, mit Schutzkopfzeilen und Protokoll
        $r = $this->api($tech, 'GET', "/api/v1/document-versions/$vid/download")->assertOk();
        $this->assertSame(self::PDF, $r->streamedContent());
        $this->assertStringContainsString('attachment', (string) $r->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $r->headers->get('Content-Type'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $inline = $this->api($tech, 'GET', "/api/v1/document-versions/$vid/download?inline=1")->assertOk();
        $this->assertStringContainsString('inline', (string) $inline->headers->get('Content-Disposition'));
        $this->assertSame('application/pdf', $inline->headers->get('Content-Type'));
        $this->assertStringContainsString('sandbox', (string) $inline->headers->get('Content-Security-Policy'));
        // Text lässt sich nie inline anzeigen
        $t = $this->newDoc($tech, $d, [], $this->file('n.txt', 'hallo'))->assertCreated()->json('data.current_version.id');
        $this->assertStringContainsString('attachment', (string) $this->api($tech, 'GET', "/api/v1/document-versions/$t/download?inline=1")->headers->get('Content-Disposition'));
        $this->actingAsSystem();
        $this->assertSame(3, AuditEvent::query()->where('event', 'document.downloaded')->count());
        $this->context()->leaveSystem();
        // fremder Mandant
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/document-versions/$vid/download")->assertNotFound();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/documents/{$doc['id']}")->assertNotFound();
    }

    public function test_befund_sperrt_datei_und_entfernt_sie(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $d = $this->device();
        $good = $this->newDoc($tech, $d)->assertCreated()->json('data');
        $eicar = SignatureScanner::EICAR;
        $r = $this->upload($tech, '/document-versions', ['document_id' => $good['id'], 'file' => $this->file('neu.txt', $eicar)]);
        // Endung txt passt nicht zum PDF-Dokument? Fassungen dürfen anderen Typ haben: Upload wird angenommen, Scan sperrt
        $r->assertCreated();
        $docs = $this->api($tech, 'GET', "/api/v1/documents?device_id=$d")->assertOk()->json('data.0');
        $this->assertSame($good['current_version']['id'], $docs['current_version']['id'], 'die freigegebene Fassung bleibt aktuell');
        $this->assertSame('infected', $docs['pending_version']['scan_status']);
        $this->assertFalse($docs['pending_version']['downloadable']);
        $this->assertSame('Eicar-Test-Signature', $docs['pending_version']['scan_detail']);
        $bad = $docs['pending_version']['id'];
        $this->api($tech, 'GET', "/api/v1/document-versions/$bad/download")->assertStatus(423);
        $this->actingAsSystem();
        $v = DocumentVersion::query()->findOrFail($bad);
        $this->assertNull($v->storage_path, 'Datei mit Befund wird nicht aufbewahrt');
        $this->assertSame([], Storage::disk('local')->allFiles('quarantine'));
        $this->assertSame(1, AuditEvent::query()->where('event', 'document.blocked')->count());
        $this->assertSame(hash('sha256', $eicar), $v->sha256, 'Prüfsumme bleibt als Nachweis');
        $this->context()->leaveSystem();
        $this->assertSame(0, $this->api($tech, 'GET', "/api/v1/documents/{$good['id']}")->assertOk()->json('data.pending_version.version_no') - 2);
    }

    public function test_scanfehler_sperrt_bis_zur_wiederholung_und_asynchron_ist_die_datei_gesperrt(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $d = $this->device();
        // asynchron: Job noch nicht gelaufen
        config(['queue.default' => 'null']); // Jobs laufen nicht: der Scan steht noch aus
        $doc = $this->newDoc($tech, $d)->assertCreated()->json('data');
        $this->assertNull($doc['current_version']);
        $this->assertSame('pending', $doc['pending_version']['scan_status']);
        $vid = $doc['pending_version']['id'];
        $this->api($tech, 'GET', "/api/v1/document-versions/$vid/download")->assertStatus(423);
        // Scanner nicht erreichbar → error, Datei bleibt in Quarantäne und wird nicht ausgeliefert
        $this->app->bind(VirusScanner::class, fn () => new class implements VirusScanner
        {
            public function scan(string $absolutePath): ScanResult
            {
                return ScanResult::error('ClamAV nicht erreichbar');
            }
        });
        $this->actingAsSystem();
        app(DocumentManager::class)->process(DocumentVersion::query()->findOrFail($vid));
        $this->assertSame('error', DocumentVersion::query()->findOrFail($vid)->scan_status);
        $this->context()->leaveSystem();
        $this->assertNotEmpty(Storage::disk('local')->allFiles('quarantine'));
        $this->api($tech, 'GET', "/api/v1/document-versions/$vid/download")->assertStatus(423);
        // Scanner wieder da: der Befehl stößt die Wiederholung an
        $this->app->bind(VirusScanner::class, fn () => new SignatureScanner);
        config(['queue.default' => 'sync']);
        $this->travel(2)->minutes();
        $this->artisan('documents:rescan')->assertExitCode(0);
        $this->api($tech, 'GET', "/api/v1/document-versions/$vid/download")->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles('quarantine'));
    }

    public function test_clamav_antworten_werden_streng_gedeutet(): void
    {
        $this->assertSame('clean', ClamAvScanner::interpret('stream: OK')->status);
        $f = ClamAvScanner::interpret('stream: Win.Test.EICAR_HDB-1 FOUND');
        $this->assertSame(['infected', 'Win.Test.EICAR_HDB-1'], [$f->status, $f->detail]);
        $this->assertSame('error', ClamAvScanner::interpret('INSTREAM size limit exceeded. ERROR')->status);
        $this->assertSame('error', ClamAvScanner::interpret('')->status);
        $this->assertSame('error', ClamAvScanner::interpret('irgendwas OK danach')->status);
        // nicht erreichbarer Dienst: nie „clean“
        config(['documents.clamav.host' => '127.0.0.1', 'documents.clamav.port' => 1, 'documents.clamav.timeout' => 1]);
        $p = tempnam(sys_get_temp_dir(), 'cl');
        file_put_contents($p, 'x');
        $this->assertSame('error', (new ClamAvScanner)->scan($p)->status);
        @unlink($p);
        config(['documents.scanner' => 'clamav']);
        $this->assertInstanceOf(ClamAvScanner::class, app(VirusScanner::class));
        config(['documents.scanner' => 'signature']);
        $this->assertInstanceOf(SignatureScanner::class, app(VirusScanner::class));
    }

    public function test_neue_fassung_ueberschreibt_nichts(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $d = $this->device();
        $doc = $this->newDoc($tech, $d)->assertCreated()->json('data');
        $v1 = $doc['current_version'];
        $r = $this->upload($tech, '/document-versions', ['document_id' => $doc['id'], 'note' => 'Neue Ausgabe', 'file' => $this->file('anleitung-2.pdf', self::PDF."%v2\n")])->assertCreated();
        $this->assertSame(2, $r->json('data.current_version.version_no'));
        $this->assertSame('Neue Ausgabe', $r->json('data.current_version.note'));
        $versions = $r->json('data.versions');
        $this->assertSame([2, 1], array_column($versions, 'version_no'));
        $this->assertSame($v1['sha256'], $versions[1]['sha256'], 'alte Fassung bleibt unverändert');
        $this->assertSame(self::PDF, $this->api($tech, 'GET', "/api/v1/document-versions/{$v1['id']}/download")->streamedContent());
        $this->assertSame(self::PDF."%v2\n", $this->api($tech, 'GET', '/api/v1/document-versions/'.$r->json('data.current_version.id').'/download')->streamedContent());
        // Fassungen sind technisch unveränderlich, Dokumente nicht löschbar
        $this->actingAsSystem();
        $row = DocumentVersion::query()->findOrFail($v1['id']);
        foreach ([fn () => $row->update(['sha256' => str_repeat('0', 64)]), fn () => $row->delete(), fn () => Document::query()->findOrFail($doc['id'])->delete()] as $try) {
            try {
                $try();
                $this->fail('Änderung wurde nicht verhindert');
            } catch (\LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->context()->leaveSystem();
        $this->upload($tech, '/document-versions', ['document_id' => '00000000-0000-4000-8000-000000000000', 'file' => $this->file('x.pdf', self::PDF)])->assertNotFound();
        $this->upload($this->user($this->b, SystemRole::TenantAdmin), '/document-versions', ['document_id' => $doc['id'], 'file' => $this->file('x.pdf', self::PDF)])->assertNotFound();
    }

    public function test_sichtbarkeit_und_kundentrennung(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $cust = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $other = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $d = $this->device();
        $internal = $this->newDoc($tech, $d, ['title' => 'Interne Notiz'])->assertCreated()->json('data');
        $this->assertSame('internal', $internal['visibility']);
        $public = $this->newDoc($tech, $d, ['title' => 'Zertifikat', 'visibility' => 'customer_visible'])->assertCreated()->json('data');
        // Kunde sieht nur kundensichtbare Dokumente
        $list = $this->api($cust, 'GET', "/api/v1/documents?device_id=$d")->assertOk()->json('data');
        $this->assertSame(['Zertifikat'], array_column($list, 'title'));
        $this->api($cust, 'GET', "/api/v1/documents/{$internal['id']}")->assertNotFound();
        $this->api($cust, 'GET', '/api/v1/document-versions/'.$internal['current_version']['id'].'/download')->assertNotFound();
        $this->api($cust, 'GET', '/api/v1/document-versions/'.$public['current_version']['id'].'/download')->assertOk();
        // anderer Kunde desselben Mandanten sieht nichts
        $this->api($other, 'GET', "/api/v1/documents/{$public['id']}")->assertNotFound();
        $this->api($other, 'GET', "/api/v1/documents?device_id=$d")->assertNotFound();
        // Kunde kann interne Sichtbarkeit nicht wählen: eigene Uploads sind kundensichtbar
        $mine = $this->newDoc($cust, $d, ['title' => 'Vom Kunden', 'visibility' => 'internal'])->assertCreated()->json('data');
        $this->assertSame('customer_visible', $mine['visibility']);
        // Sichtbarkeit ändern: Kunde darf nichts „intern“ machen, Technik schon; Änderung wird protokolliert
        $this->api($cust, 'PATCH', "/api/v1/documents/{$mine['id']}", ['visibility' => 'internal'])->assertOk()->assertJsonPath('data.visibility', 'customer_visible');
        $this->api($tech, 'PATCH', "/api/v1/documents/{$public['id']}", ['visibility' => 'internal', 'title' => 'Zertifikat 2'])->assertOk()->assertJsonPath('data.visibility', 'internal');
        $this->api($cust, 'GET', "/api/v1/documents/{$public['id']}")->assertNotFound();
        $this->api($tech, 'PATCH', "/api/v1/documents/{$public['id']}", ['visibility' => 'geheim'])->assertUnprocessable();
        $this->actingAsSystem();
        $this->assertSame(1, AuditEvent::query()->where('event', 'document.updated')->count());
    }

    public function test_liste_nur_dokumente_des_eigenen_geraets_und_kunden(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician);
        $d1 = $this->device();
        $d2 = $this->device();
        $this->newDoc($tech, $d1, ['title' => 'Eins'])->assertCreated();
        $this->newDoc($tech, $d2, ['title' => 'Zwei'])->assertCreated();
        $this->assertSame(['Eins'], array_column($this->api($tech, 'GET', "/api/v1/documents?device_id=$d1")->assertOk()->json('data'), 'title'));
        $this->api($tech, 'GET', '/api/v1/documents')->assertUnprocessable();
        $this->api($tech, 'GET', '/api/v1/documents?device_id='.$this->device('b1'))->assertNotFound();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/documents?device_id=$d1")->assertNotFound();
        // Standortverantwortliche ohne Standortbezug sehen weder Gerät noch Dokumente
        $this->api($this->user($this->a, SystemRole::SiteManager, ['a1']), 'GET', "/api/v1/documents?device_id=$d1")->assertForbidden();
    }
}
