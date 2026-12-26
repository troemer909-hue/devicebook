<?php

namespace Tests\Feature\Devices;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\Training;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-063: Installation und Einweisung. */
class RecordTest extends TestCase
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

    private function dev(string $org = 'a1'): string
    {
        $this->actingAsSystem();
        $id = IsolationFixtures::device($this->a, $this->org[$org])->id;
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $id;
    }

    private function upload(User $u, string $uri, array $data)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $u->unsetRelation('tenant');
        $u->forgetPermissionCache();

        return $this->actingAs($u->fresh(), 'web')->call('POST', '/api/v1'.$uri, $data, [], array_filter(['file' => $data['file'] ?? null], fn ($f) => $f instanceof UploadedFile), ['HTTP_ACCEPT' => 'application/json']);
    }

    private function proof(User $u, string $device, array $extra = [])
    {
        return $this->upload($u, '/documents', ['device_id' => $device, 'title' => 'Nachweis', 'document_type' => 'training_proof', 'visibility' => 'customer_visible', 'file' => UploadedFile::fake()->createWithContent('nachweis.pdf', self::PDF), ...$extra]);
    }

    private function training(User $u, string $device, array $extra = [])
    {
        return $this->api($u, 'POST', "/api/v1/devices/$device/trainings", ['trained_on' => '2026-01-10', 'topic' => 'Bedienung und Sicherheit', 'trainer_name' => 'Erika Einweiserin', 'participants' => [['name' => 'Paul Planer', 'role' => 'Bediener'], ['name' => 'Anna Anwender']], ...$extra]);
    }

    public function test_installation_anlegen_aendern_und_pruefen(): void
    {
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $r = $this->api($tech, 'POST', "/api/v1/devices/$d/installations", ['installed_on' => '2026-01-05', 'performed_by' => 'Montage GmbH', 'notes' => 'Aufstellung in Halle 2'])->assertCreated()
            ->assertJsonPath('data.performed_by', 'Montage GmbH')->assertJsonPath('data.type', 'installation')->assertJsonPath('data.documents', []);
        $id = $r->json('data.id');
        $this->api($tech, 'PATCH', "/api/v1/installations/$id", ['notes' => 'Aufstellung in Halle 3'])->assertOk()->assertJsonPath('data.notes', 'Aufstellung in Halle 3')->assertJsonPath('data.installed_on', '2026-01-05');
        $this->assertSame([$id], array_column($this->api($tech, 'GET', "/api/v1/devices/$d/installations")->assertOk()->json('data'), 'id'));
        $this->api($tech, 'POST', "/api/v1/devices/$d/installations", [])->assertUnprocessable()->assertJsonValidationErrors(['installed_on']);
        $this->api($tech, 'POST', "/api/v1/devices/$d/installations", ['installed_on' => now()->addDay()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors(['installed_on']);
        // Lesende dürfen nicht schreiben, fremde Kunden und Mandanten sehen nichts
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'POST', "/api/v1/devices/$d/installations", ['installed_on' => '2026-01-05'])->assertForbidden();
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'GET', "/api/v1/devices/$d/installations")->assertNotFound();
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'PATCH', "/api/v1/installations/$id", ['notes' => 'x'])->assertNotFound();
        // außer Betrieb genommene Geräte bekommen keine neuen Nachweise
        $this->actingAsSystem();
        Device::query()->whereKey($d)->update(['decommissioned_on' => '2026-01-01']);
        $this->api($tech, 'POST', "/api/v1/devices/$d/installations", ['installed_on' => '2026-01-05'])->assertUnprocessable();
    }

    public function test_einweisung_mit_teilnehmern_datensparsam_und_ohne_namen_im_protokoll(): void
    {
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $t = $this->training($tech, $d)->assertCreated()->assertJsonPath('data.participant_count', 2)->assertJsonPath('data.participants.0.name', 'Anna Anwender')->assertJsonPath('data.trainer_name', 'Erika Einweiserin')->json('data');
        $this->training($tech, $d, ['participants' => []])->assertUnprocessable()->assertJsonValidationErrors(['participants']);
        $this->training($tech, $d, ['participants' => [['role' => 'x']]])->assertUnprocessable()->assertJsonValidationErrors(['participants.0.name']);
        $this->training($tech, $d, ['topic' => ''])->assertUnprocessable()->assertJsonValidationErrors(['topic']);
        // Nur mit Bearbeitungsrecht sind Namen sichtbar; Lesende sehen die Anzahl
        $viewer = $this->api($this->user($this->a, SystemRole::ReadOnly), 'GET', "/api/v1/devices/$d/trainings")->assertOk()->json('data.0');
        $this->assertSame(2, $viewer['participant_count']);
        $this->assertArrayNotHasKey('participants', $viewer);
        $this->assertArrayNotHasKey('trainer_name', $viewer);
        // Ändern ersetzt die Teilnehmerliste
        $this->api($tech, 'PATCH', "/api/v1/trainings/{$t['id']}", ['topic' => 'Bedienung', 'participants' => [['name' => 'Neu Person']]])->assertOk()->assertJsonPath('data.participant_count', 1)->assertJsonPath('data.participants.0.name', 'Neu Person');
        // Das Änderungsprotokoll enthält keine Namen
        $this->actingAsSystem();
        $log = json_encode(AuditEvent::query()->get()->map(fn ($e) => $e->properties)->all());
        foreach (['Erika', 'Paul Planer', 'Anna Anwender', 'Neu Person'] as $name) {
            $this->assertStringNotContainsString($name, (string) $log);
        }
        $this->assertGreaterThanOrEqual(2, AuditEvent::query()->where('event', 'training.participants_changed')->count());
    }

    public function test_nachweise_sind_versioniert_und_an_den_eintrag_gebunden(): void
    {
        Storage::fake('local');
        $d = $this->dev();
        $other = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $t = $this->training($tech, $d)->json('data.id');
        $i = $this->api($tech, 'POST', "/api/v1/devices/$d/installations", ['installed_on' => '2026-01-05'])->json('data.id');
        $doc = $this->proof($tech, $d, ['record_type' => 'training', 'record_id' => $t])->assertCreated()->json('data');
        $this->proof($tech, $d, ['document_type' => 'installation_proof', 'title' => 'Abnahme', 'record_type' => 'installation', 'record_id' => $i])->assertCreated();
        $this->upload($tech, '/document-versions', ['document_id' => $doc['id'], 'note' => 'Unterschrieben', 'file' => UploadedFile::fake()->createWithContent('nachweis-2.pdf', self::PDF."%v2\n")])->assertCreated();
        $record = $this->api($tech, 'GET', "/api/v1/devices/$d/trainings")->json('data.0');
        $this->assertSame(['Nachweis'], array_column($record['documents'], 'title'));
        $this->assertSame(2, $record['documents'][0]['versions'], 'der Nachweis ist versioniert, die erste Fassung bleibt erhalten');
        $this->assertSame(['Abnahme'], array_column($this->api($tech, 'GET', "/api/v1/devices/$d/installations")->json('data.0.documents'), 'title'));
        // Der Nachweis gehört zum Gerät und erscheint auch dort
        $this->assertCount(2, $this->api($tech, 'GET', "/api/v1/documents?device_id=$d")->json('data'));
        // Eintrag eines anderen Geräts oder unbekannte Art werden abgelehnt
        $this->proof($tech, $other, ['record_type' => 'training', 'record_id' => $t])->assertUnprocessable()->assertJsonValidationErrors(['record_id']);
        $this->proof($tech, $d, ['record_type' => 'vertrag', 'record_id' => $t])->assertUnprocessable();
        $this->proof($tech, $d, ['record_id' => $t])->assertUnprocessable();
    }

    public function test_anonymisierung_auf_anforderung_und_nach_frist(): void
    {
        $d = $this->dev();
        $tech = $this->user($this->a, SystemRole::Technician);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $t = $this->training($tech, $d)->json('data.id');
        $this->api($tech, 'POST', "/api/v1/trainings/$t/anonymize")->assertForbidden();
        $r = $this->api($admin, 'POST', "/api/v1/trainings/$t/anonymize")->assertOk()->assertJsonPath('data.anonymized', true)->assertJsonPath('data.participant_count', 2)->assertJsonPath('data.topic', 'Bedienung und Sicherheit');
        $this->assertSame(['[anonymisiert]', '[anonymisiert]'], array_column($r->json('data.participants'), 'name'));
        $this->assertSame('[anonymisiert]', $r->json('data.trainer_name'));
        $this->assertNull($r->json('data.participants.0.role'));
        $this->api($tech, 'PATCH', "/api/v1/trainings/$t", ['topic' => 'neu'])->assertUnprocessable()->assertJsonValidationErrors(['training']);
        $this->api($admin, 'POST', "/api/v1/trainings/$t/anonymize")->assertOk();
        // nach Frist: nur alte Einweisungen
        $old = $this->training($tech, $d, ['trained_on' => now()->subYears(6)->toDateString()])->json('data.id');
        $young = $this->training($tech, $d, ['trained_on' => now()->subYear()->toDateString()])->json('data.id');
        $this->artisan('trainings:anonymize')->assertExitCode(0);
        $this->actingAsSystem();
        $this->assertNotNull(Training::query()->findOrFail($old)->anonymized_at);
        $this->assertNull(Training::query()->findOrFail($young)->anonymized_at);
        $this->assertSame(['request', 'retention'], AuditEvent::query()->where('event', 'training.anonymized')->orderBy('id')->get()->map(fn ($e) => $e->properties['reason'])->unique()->sort()->values()->all());
    }

    public function test_uebergabe_haelt_einweisungen_zurueck_oder_uebergibt_sie_mit_der_kategorie_personenbezogen(): void
    {
        Storage::fake('local');
        $tech = $this->user($this->a, SystemRole::Technician);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $new = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $old = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        foreach ([false, true] as $carry) {
            $d = $this->dev();
            $t = $this->training($tech, $d)->json('data.id');
            $this->proof($tech, $d, ['record_type' => 'training', 'record_id' => $t])->assertCreated();
            $this->api($tech, 'POST', "/api/v1/devices/$d/installations", ['installed_on' => '2026-01-05', 'notes' => 'Installiert'])->assertCreated();
            $this->actingAsSystem();
            $site = Site::factory()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org['a2']->id]);
            $this->context()->leaveSystem();
            $this->context()->clear();
            $this->api($admin, 'POST', "/api/v1/devices/$d/handover", ['target_organization_id' => $this->org['a2']->id, 'handover_date' => '2026-03-01', 'reason' => 'sale', 'site_id' => $site->id, 'categories' => ['personal' => $carry]])->assertCreated();
            // Installationsnachweis gehört zur technischen Historie und geht immer mit
            $this->assertCount(1, $this->api($new, 'GET', "/api/v1/devices/$d/installations")->assertOk()->json('data'));
            $trainings = $this->api($new, 'GET', "/api/v1/devices/$d/trainings")->assertOk()->json('data');
            $titles = array_column($this->api($new, 'GET', "/api/v1/documents?device_id=$d")->json('data'), 'title');
            if ($carry) {
                $this->assertCount(1, $trainings);
                $this->assertSame('Anna Anwender', $trainings[0]['participants'][0]['name']);
                $this->assertContains('Nachweis', $titles);
            } else {
                $this->assertSame([], $trainings, 'Einweisungen des Vorbesitzers gehen nicht mit');
                $this->assertNotContains('Nachweis', $titles);
                $archive = $this->api($old, 'GET', '/api/v1/device-handovers?device_id='.$d)->json('data.0.id');
                $a = $this->api($old, 'GET', "/api/v1/device-handovers/$archive")->assertOk()->json('data.archive');
                $this->assertSame('Bedienung und Sicherheit', $a['trainings'][0]['topic']);
                $this->assertContains('Nachweis', array_column($a['retained_documents'], 'title'));
            }
        }
    }
}
