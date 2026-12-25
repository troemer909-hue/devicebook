<?php

namespace Tests\Feature\Devices;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Handover\HandoverBlocker;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\DeviceComponentLink;
use App\Models\DeviceHandover;
use App\Models\DeviceQrToken;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use App\Models\FieldDefinition;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-061: Übergabe-Assistent. */
class HandoverTest extends TestCase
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

    private function dev(string $org = 'a1', array $extra = []): Device
    {
        $this->actingAsSystem();
        $d = IsolationFixtures::device($this->a, $this->org[$org]);
        FieldDefinition::query()->create(['tenant_id' => $this->a->id, 'device_type_version_id' => $d->device_type_version_id, 'key' => 'leistung', 'type' => 'decimal', 'label' => 'Leistung', 'visibility' => 'customer_visible']);
        $d->forceFill(['purchased_on' => '2024-01-15', 'commissioned_on' => '2024-02-01', 'field_values' => ['leistung' => 5], ...$extra])->save();
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $d->fresh();
    }

    private function doc(Device $device, string $type, string $title): Document
    {
        $this->actingAsSystem();
        $doc = Document::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $device->organization_id, 'title' => $title, 'document_type' => $type, 'visibility' => 'customer_visible']);
        DocumentLink::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $device->organization_id, 'document_id' => $doc->id, 'linkable_type' => 'device', 'linkable_id' => $device->id]);
        $path = 'documents/'.$this->a->id.'/'.$doc->id.'/v1';
        Storage::disk('local')->put($path, '%PDF-1.4 test');
        $v = DocumentVersion::query()->create([
            'tenant_id' => $this->a->id, 'organization_id' => $device->organization_id, 'document_id' => $doc->id, 'version_no' => 1, 'original_name' => $title.'.pdf', 'mime' => 'application/pdf',
            'size' => 13, 'sha256' => hash('sha256', '%PDF-1.4 test'), 'storage_path' => $path, 'scan_status' => 'clean', 'scanned_at' => now(),
        ]);
        $doc->update(['current_version_id' => $v->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $doc->fresh();
    }

    private function site(string $org): Site
    {
        $this->actingAsSystem();
        $s = Site::factory()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org[$org]->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $s;
    }

    private function body(string $to, array $extra = []): array
    {
        return ['target_organization_id' => $this->org[$to]->id, 'handover_date' => '2026-03-01', 'reason' => 'sale', 'site_id' => $this->site($to)->id, ...$extra];
    }

    private function link(Device $parent, Device $child): void
    {
        $this->actingAsSystem();
        DeviceComponentLink::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $parent->organization_id, 'parent_device_id' => $parent->id, 'child_device_id' => $child->id, 'label' => 'Netzteil', 'attached_at' => now()]);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function token(Device $d): string
    {
        $r = $this->api($this->user($this->a, SystemRole::TenantAdmin), 'POST', "/api/v1/devices/{$d->id}/qr-tokens")->assertCreated();

        return $r->json('token') ?? $r->json('data.token') ?? $r->json('plain');
    }

    public function test_vorschau_zeigt_kategorien_mit_voreinstellung_und_nur_service_darf(): void
    {
        $d = $this->dev();
        $this->doc($d, 'manual', 'Anleitung');
        $this->doc($d, 'invoice', 'Rechnung');
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $p = collect($this->api($admin, 'GET', "/api/v1/devices/{$d->id}/handover")->assertOk()->json('data.categories'))->keyBy('key');
        $this->assertSame(['core', 'components', 'manufacturer_documents', 'service_documents', 'commercial', 'personal'], $p->keys()->all());
        $this->assertTrue($p['core']['mandatory']);
        $this->assertTrue($p['manufacturer_documents']['default']);
        $this->assertFalse($p['commercial']['default']);
        $this->assertFalse($p['personal']['default']);
        $this->assertSame(1, $p['manufacturer_documents']['count']);
        $this->assertSame(2, $p['commercial']['count'], 'Rechnung und Kaufdatum');
        $cust = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->api($cust, 'GET', "/api/v1/devices/{$d->id}/handover")->assertForbidden();
        $this->api($cust, 'POST', "/api/v1/devices/{$d->id}/handover", $this->body('a2'))->assertForbidden();
        $this->api($this->user($this->a, SystemRole::Technician), 'POST', "/api/v1/devices/{$d->id}/handover", $this->body('a2'))->assertForbidden();
    }

    public function test_uebergabe_mit_voreinstellung_uebertraegt_technik_und_haelt_kaufmaennisches_zurueck(): void
    {
        $d = $this->dev();
        $child = $this->dev();
        $this->link($d, $child);
        $manual = $this->doc($d, 'manual', 'Anleitung');
        $report = $this->doc($d, 'report', 'Prüfbericht');
        $invoice = $this->doc($d, 'invoice', 'Rechnung');
        $oldToken = $this->token($d);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $site = $this->site('a2');
        $r = $this->api($admin, 'POST', "/api/v1/devices/{$d->id}/handover", ['target_organization_id' => $this->org['a2']->id, 'handover_date' => '2026-03-01', 'reason' => 'sale', 'site_id' => $site->id, 'note' => 'Gebrauchtverkauf'])
            ->assertCreated()->assertJsonPath('data.categories.commercial', false)->assertJsonPath('data.categories.manufacturer_documents', true)->assertJsonPath('data.categories.core', true);
        $newToken = $r->json('qr_token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $newToken);

        $newOwner = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $old = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        // Neuer Kunde: Gerät, Komponente, übernommene Dokumente; ohne Kaufdatum und Rechnung
        $show = $this->api($newOwner, 'GET', "/api/v1/devices/{$d->id}")->assertOk();
        $this->assertSame($this->org['a2']->id, $show->json('data.organization_id'));
        $this->assertSame($site->id, $show->json('data.site_id'));
        $this->assertNull($show->json('data.purchased_on'));
        $this->assertSame('2024-02-01', $show->json('data.commissioned_on'));
        $this->assertSame(['leistung' => 5], $show->json('data.values'));
        $this->api($newOwner, 'GET', "/api/v1/devices/{$child->id}")->assertOk();
        $titles = array_column($this->api($newOwner, 'GET', "/api/v1/documents?device_id={$d->id}")->assertOk()->json('data'), 'title');
        sort($titles);
        $this->assertSame(['Anleitung', 'Prüfbericht'], $titles);
        $this->api($newOwner, 'GET', "/api/v1/documents/{$invoice->id}")->assertNotFound();
        $this->api($newOwner, 'GET', '/api/v1/document-versions/'.$manual->current_version_id.'/download')->assertOk();
        // Neuer QR-Code gilt, der alte nicht mehr
        $this->api($newOwner, 'POST', '/api/v1/qr/resolve', ['token' => $newToken])->assertOk()->assertJsonPath('data.device_id', $d->id);
        $this->api($newOwner, 'POST', '/api/v1/qr/resolve', ['token' => $oldToken])->assertNotFound();
        // Vorbesitzer: kein Zugriff mehr auf Gerät und übernommene Dokumente, aber Archivkopie mit Rechnung
        $this->api($old, 'GET', "/api/v1/devices/{$d->id}")->assertNotFound();
        $this->api($old, 'GET', "/api/v1/devices/{$child->id}")->assertNotFound();
        $this->api($old, 'GET', '/api/v1/document-versions/'.$report->current_version_id.'/download')->assertNotFound();
        $list = $this->api($old, 'GET', '/api/v1/device-handovers')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertArrayNotHasKey('to_organization_name', $list[0], 'der Vorbesitzer erfährt den Übernehmer nicht');
        $archive = $this->api($old, 'GET', '/api/v1/device-handovers/'.$list[0]['id'])->assertOk()->json('data.archive');
        $this->assertSame('2024-01-15', $archive['devices'][$d->id]['purchased_on']);
        $this->assertSame(['Rechnung'], array_column($archive['documents'], 'title'));
        $this->assertSame(['Rechnung'], array_column($archive['retained_documents'], 'title'));
        $this->api($old, 'GET', '/api/v1/document-versions/'.$invoice->current_version_id.'/download')->assertOk();
        // Der neue Kunde sieht die Archivkopie nicht
        $this->api($newOwner, 'GET', '/api/v1/device-handovers')->assertOk()->assertJsonCount(0, 'data');
        $this->api($newOwner, 'GET', '/api/v1/device-handovers/'.$list[0]['id'])->assertNotFound();
        // Serviceorganisation sieht Übernehmer, Zuordnungshistorie und Protokoll
        $svc = $this->api($admin, 'GET', "/api/v1/device-handovers?device_id={$d->id}")->assertOk()->json('data');
        $this->assertSame($this->org['a2']->name, $svc[0]['to_organization_name']);
        $this->actingAsSystem();
        $this->assertSame(1, DeviceAssignment::query()->where('device_id', $d->id)->count());
        $this->assertSame(1, DeviceAssignment::query()->where('device_id', $d->id)->whereNull('valid_until')->where('organization_id', $this->org['a2']->id)->count());
        $e = AuditEvent::query()->where('event', 'device.handed_over')->firstOrFail();
        $this->assertSame($this->org['a2']->id, $e->properties['to']);
        $this->assertSame([$d->id, $child->id], $e->properties['devices']);
        $this->assertSame(2, DeviceQrToken::query()->where('device_id', $d->id)->count());
    }

    public function test_abweichende_auswahl_uebertraegt_kaufmaennisches_und_laesst_komponenten_zurueck(): void
    {
        $d = $this->dev();
        $child = $this->dev();
        $this->link($d, $child);
        $invoice = $this->doc($d, 'invoice', 'Rechnung');
        $manual = $this->doc($d, 'manual', 'Anleitung');
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'POST', "/api/v1/devices/{$d->id}/handover", $this->body('a2', ['categories' => ['commercial' => true, 'components' => false, 'manufacturer_documents' => false, 'core' => false]]))
            ->assertCreated()->assertJsonPath('data.categories.core', true)->assertJsonPath('data.categories.commercial', true)->assertJsonPath('data.categories.components', false);
        $new = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $old = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->assertSame('2024-01-15', $this->api($new, 'GET', "/api/v1/devices/{$d->id}")->json('data.purchased_on'));
        $this->assertSame(['Rechnung'], array_column($this->api($new, 'GET', "/api/v1/documents?device_id={$d->id}")->json('data'), 'title'));
        $this->api($new, 'GET', "/api/v1/devices/{$child->id}")->assertNotFound();
        $this->api($old, 'GET', "/api/v1/devices/{$child->id}")->assertOk();
        $this->api($old, 'GET', '/api/v1/device-handovers/'.$this->api($old, 'GET', '/api/v1/device-handovers')->json('data.0.id'))->assertOk()
            ->assertJsonPath('data.archive.detached_components.0', $child->id)->assertJsonPath('data.archive.documents.0.title', 'Anleitung');
        $this->assertNotNull($manual);
        $this->assertNotNull($invoice);
        $this->actingAsSystem();
        $this->assertSame('handover', DeviceComponentLink::query()->where('parent_device_id', $d->id)->firstOrFail()->detach_reason);
    }

    public function test_pruefungen_zielkunde_standort_kategorien_und_ausser_betrieb(): void
    {
        $d = $this->dev();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $url = "/api/v1/devices/{$d->id}/handover";
        $this->api($admin, 'POST', $url, [])->assertUnprocessable()->assertJsonValidationErrors(['target_organization_id', 'handover_date', 'reason', 'site_id']);
        $this->api($admin, 'POST', $url, $this->body('a1'))->assertUnprocessable()->assertJsonValidationErrors(['target_organization_id']);
        $this->api($admin, 'POST', $url, $this->body('a2', ['site_id' => $this->site('a1')->id]))->assertUnprocessable()->assertJsonValidationErrors(['site_id']);
        $this->api($admin, 'POST', $url, $this->body('a2', ['target_organization_id' => $this->org['b1']->id]))->assertUnprocessable()->assertJsonValidationErrors(['target_organization_id']);
        $this->api($admin, 'POST', $url, $this->body('a2', ['categories' => ['unbekannt' => true]]))->assertUnprocessable()->assertJsonValidationErrors(['categories']);
        $this->api($admin, 'POST', $url, $this->body('a2', ['reason' => 'schenkung']))->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->api($admin, 'POST', $url, $this->body('a2', ['room_id' => (string) Str::uuid()]))->assertUnprocessable()->assertJsonValidationErrors(['room_id']);
        $this->assertSame($this->org['a1']->id, $this->api($admin, 'GET', "/api/v1/devices/{$d->id}")->json('data.organization_id'), 'fehlgeschlagene Übergaben ändern nichts');
        $this->actingAsSystem();
        $this->assertSame(0, DeviceHandover::query()->count());
        Device::query()->whereKey($d->id)->update(['decommissioned_on' => '2025-01-01']);
        $this->api($admin, 'POST', $url, $this->body('a2'))->assertUnprocessable()->assertJsonValidationErrors(['device']);
    }

    public function test_offene_vorgaenge_blockieren_oder_werden_uebergeben(): void
    {
        FakeBlocker::$open = 2;
        FakeBlocker::$transferred = [];
        config(['handover.blockers' => [FakeBlocker::class]]);
        $d = $this->dev();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->assertSame([['key' => 'fake', 'count' => 2]], $this->api($admin, 'GET', "/api/v1/devices/{$d->id}/handover")->json('data.blockers'));
        $this->api($admin, 'POST', "/api/v1/devices/{$d->id}/handover", $this->body('a2'))->assertUnprocessable()->assertJsonValidationErrors(['open_items']);
        $this->assertSame([], FakeBlocker::$transferred);
        $this->api($admin, 'POST', "/api/v1/devices/{$d->id}/handover", $this->body('a2', ['open_items' => 'transfer']))->assertCreated()->assertJsonPath('data.open_items', 'transfer');
        $this->assertSame([[$d->id, $this->org['a2']->id]], FakeBlocker::$transferred);
    }

    public function test_archivkopie_ist_unveraenderlich_und_korrektur_ist_neue_uebergabe(): void
    {
        $d = $this->dev();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'POST', "/api/v1/devices/{$d->id}/handover", $this->body('a2'))->assertCreated();
        $this->actingAsSystem();
        $h = DeviceHandover::query()->firstOrFail();
        try {
            $h->update(['note' => 'geändert']);
            $this->fail('Archivkopie darf nicht geändert werden');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('neue Übergabe', $e->getMessage());
        }
        $this->expectException(\LogicException::class);
        try {
            $h->delete();
        } finally {
            $this->context()->leaveSystem();
            $this->context()->clear();
            // Korrektur: zurück an Kunde 1 ist eine zweite Übergabe, jeder Vorbesitzer hat seine eigene Archivkopie
            $this->api($admin, 'POST', "/api/v1/devices/{$d->id}/handover", $this->body('a1', ['reason' => 'other']))->assertCreated();
            $this->assertSame(1, count($this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a2']), 'GET', '/api/v1/device-handovers')->json('data')));
            $this->assertSame(2, count($this->api($admin, 'GET', "/api/v1/device-handovers?device_id={$d->id}")->json('data')));
        }
    }

    public function test_vorbesitzer_verliert_zugriff_und_behaelt_archivkopie(): void
    {
        $d1 = $this->dev('a1');
        $d2 = $this->dev('a2');
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'POST', "/api/v1/devices/{$d1->id}/handover", $this->body('a2'))->assertCreated();
        $this->api($admin, 'POST', "/api/v1/devices/{$d2->id}/handover", $this->body('a1'))->assertCreated();
        $a1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $a2 = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $this->assertSame([$d1->id], array_column($this->api($a1, 'GET', '/api/v1/device-handovers')->assertOk()->json('data'), 'device_id'), 'jeder Vorbesitzer sieht nur seine Archivkopie');
        $this->assertSame([$d2->id], array_column($this->api($a2, 'GET', '/api/v1/device-handovers')->assertOk()->json('data'), 'device_id'));
        $this->assertCount(2, $this->api($admin, 'GET', '/api/v1/device-handovers')->json('data'));
        $this->assertCount(0, $this->api($other, 'GET', '/api/v1/device-handovers')->json('data'));
        $this->api($a1, 'GET', "/api/v1/devices/{$d1->id}")->assertNotFound();
        $this->api($a1, 'GET', "/api/v1/devices/{$d2->id}")->assertOk();
    }
}

class FakeBlocker implements HandoverBlocker
{
    public static int $open = 0;

    /** @var array<int, array{0: string, 1: string}> */
    public static array $transferred = [];

    public function key(): string
    {
        return 'fake';
    }

    public function open(Device $device): int
    {
        return self::$open;
    }

    public function transfer(Device $device, Organization $to): void
    {
        self::$transferred[] = [$device->id, $to->id];
    }
}
