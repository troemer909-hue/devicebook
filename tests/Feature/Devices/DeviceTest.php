<?php

namespace Tests\Feature\Devices;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Catalog\Migration\DeviceValueStore;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\DeviceFieldIndex;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use App\Models\Manufacturer;
use App\Models\ModelRevision;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\SiteRoom;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, Site> */
    private array $site = [];

    private DeviceType $type;

    private DeviceTypeVersion $version;

    private DeviceModel $model;

    private ModelRevision $revision;

    private Manufacturer $maker;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org = ['a1' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'a2' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'b1' => Organization::factory()->create(['tenant_id' => $this->b->id])];
        foreach (['s1' => 'a1', 's2' => 'a1', 's3' => 'a2', 'sb' => 'b1'] as $k => $o) {
            $this->site[$k] = Site::factory()->create(['tenant_id' => $this->org[$o]->tenant_id, 'organization_id' => $this->org[$o]->id, 'name' => 'Standort '.$k]);
        }
        $this->type = DeviceType::query()->create(['tenant_id' => $this->a->id, 'name' => 'Laser']);
        $this->version = DeviceTypeVersion::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $this->type->id, 'version' => 1]);
        $field = fn (array $f) => FieldDefinition::query()->create(['tenant_id' => $this->a->id, 'device_type_version_id' => $this->version->id, 'sort_order' => 1, ...$f]);
        $field(['key' => 'leistung', 'type' => 'decimal', 'label' => 'Leistung', 'filterable' => true, 'required' => true]);
        $field(['key' => 'standort_info', 'type' => 'text', 'label' => 'Info', 'searchable' => true]);
        $field(['key' => 'notiz', 'type' => 'text', 'label' => 'Notiz']);
        $this->version->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->maker = Manufacturer::query()->create(['tenant_id' => $this->a->id, 'name' => 'Eigenwerk']);
        $this->model = DeviceModel::query()->create(['tenant_id' => $this->a->id, 'manufacturer_id' => $this->maker->id, 'device_type_id' => $this->type->id, 'name' => 'Modell X']);
        $this->revision = ModelRevision::query()->create(['tenant_id' => $this->a->id, 'device_model_id' => $this->model->id, 'revision' => 1, 'device_type_version_id' => $this->version->id]);
        $this->revision->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    /** @param  string[]  $orgs */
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

    /** @param  array<string, mixed>  $over */
    private function make(User $u, array $over = [])
    {
        return $this->api($u, 'POST', '/api/v1/devices', [
            'organization_id' => $this->org['a1']->id, 'device_type_id' => $this->type->id, 'name' => 'Gerät '.uniqid(), 'site_id' => $this->site['s1']->id,
            'values' => ['leistung' => 100], ...$over,
        ]);
    }

    public function test_geraet_anlegen_referenziert_typversion_und_revision(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->make($admin, ['model_revision_id' => $this->revision->id, 'serial_number' => 'SN 001', 'inventory_number' => 'INV-1', 'values' => ['leistung' => 120.5, 'standort_info' => 'Halle']])->assertCreated();
        $this->assertSame([$this->version->id, $this->revision->id, $this->model->id, $this->maker->id, 'active', false, 'de'], [
            $r->json('data.device_type_version_id'), $r->json('data.model_revision_id'), $r->json('data.device_model_id'), $r->json('data.manufacturer_id'),
            $r->json('data.operating_status'), $r->json('data.incomplete'), $r->json('data.content_language'),
        ]);
        $this->assertSame(120.5, $r->json('data.values.leistung'));
        $id = $r->json('data.id');
        $show = $this->api($admin, 'GET', '/api/v1/devices/'.$id)->assertOk();
        $this->assertCount(1, $show->json('data.assignments'));
        $this->assertSame([$this->site['s1']->id, null], [$show->json('data.assignments.0.site_id'), $show->json('data.assignments.0.valid_until')]);
        $this->assertSame(['active'], array_column($show->json('data.status_events'), 'status'));
        // Index: filterbares und durchsuchbares Feld
        $this->actingAsSystem();
        $this->assertSame(2, DeviceFieldIndex::query()->where('device_id', $id)->count());
        $this->assertSame(1, AuditEvent::query()->where('subject_id', $id)->count() >= 1 ? 1 : 0);
    }

    public function test_pflichtfelder_fehlen_markiert_unvollstaendig_ungueltige_werte_scheitern(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->make($admin, ['values' => []])->assertCreated();
        $this->assertTrue($r->json('data.incomplete'));
        $this->make($admin, ['values' => ['leistung' => 'viel']])->assertUnprocessable()->assertJsonValidationErrors(['values.leistung']);
        $this->make($admin, ['values' => ['gibtsnicht' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['values.gibtsnicht']);
        $this->make($admin, ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }

    public function test_verweise_werden_geprueft(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->make($admin, ['organization_id' => $this->org['b1']->id, 'site_id' => null])->assertUnprocessable()->assertJsonValidationErrors(['organization_id']);
        $this->make($admin, ['site_id' => $this->site['s3']->id])->assertUnprocessable()->assertJsonValidationErrors(['site_id']); // Standort eines anderen Kunden
        $this->make($admin, ['site_id' => $this->site['sb']->id])->assertUnprocessable()->assertJsonValidationErrors(['site_id']); // fremder Mandant
        $this->actingAsSystem();
        $room = SiteRoom::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org['a1']->id, 'site_id' => $this->site['s2']->id, 'name' => 'Raum']);
        $this->context()->leaveSystem();
        $this->make($admin, ['room_id' => $room->id])->assertUnprocessable()->assertJsonValidationErrors(['room_id']); // Raum gehört zu s2
        $this->make($admin, ['site_id' => $this->site['s2']->id, 'room_id' => $room->id])->assertCreated();
        $this->make($admin, ['model_revision_id' => '00000000-0000-4000-8000-000000000000'])->assertUnprocessable()->assertJsonValidationErrors(['model_revision_id']);
        $this->make($admin, ['device_type_id' => '00000000-0000-4000-8000-000000000000'])->assertUnprocessable()->assertJsonValidationErrors(['device_type_id']);
        // Typ ohne freigegebene Version
        $this->actingAsSystem();
        $draftType = DeviceType::query()->create(['tenant_id' => $this->a->id, 'name' => 'Nur Entwurf']);
        DeviceTypeVersion::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $draftType->id, 'version' => 1]);
        $this->context()->leaveSystem();
        $this->make($admin, ['device_type_id' => $draftType->id])->assertUnprocessable()->assertJsonValidationErrors(['device_type_version_id']);
    }

    public function test_dubletten_im_mandanten_werden_verhindert(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $mk = fn (array $o) => $this->make($admin, ['model_revision_id' => $this->revision->id, ...$o]);
        $mk(['serial_number' => 'ab 123'])->assertCreated();
        $mk(['serial_number' => 'AB123'])->assertUnprocessable()->assertJsonValidationErrors(['serial_number']);
        // auch bei einem anderen Kunden desselben Mandanten
        $mk(['serial_number' => 'AB123', 'organization_id' => $this->org['a2']->id, 'site_id' => $this->site['s3']->id])->assertUnprocessable()->assertJsonValidationErrors(['serial_number']);
        $mk(['serial_number' => 'AB124'])->assertCreated();
        // ohne Seriennummer beliebig oft
        $mk([])->assertCreated();
        $mk([])->assertCreated();
        // Inventarnummer je Kunde
        $mk(['inventory_number' => 'I-1'])->assertCreated();
        $mk(['inventory_number' => 'I-1'])->assertUnprocessable()->assertJsonValidationErrors(['inventory_number']);
        $mk(['inventory_number' => 'I-1', 'organization_id' => $this->org['a2']->id, 'site_id' => $this->site['s3']->id])->assertCreated();
        // anderer Mandant: dieselbe Seriennummer mit eigenem Hersteller ist kein Konflikt
        $this->actingAsSystem();
        $tb = DeviceType::query()->create(['tenant_id' => $this->b->id, 'name' => 'B-Typ']);
        $vb = DeviceTypeVersion::query()->create(['tenant_id' => $this->b->id, 'device_type_id' => $tb->id, 'version' => 1]);
        $vb->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->context()->leaveSystem();
        $adminB = $this->user($this->b, SystemRole::TenantAdmin);
        $this->api($adminB, 'POST', '/api/v1/devices', ['organization_id' => $this->org['b1']->id, 'device_type_id' => $tb->id, 'name' => 'B', 'serial_number' => 'AB123', 'site_id' => $this->site['sb']->id])->assertCreated();
        // Ändern auf eine vorhandene Seriennummer
        $other = $mk(['serial_number' => 'ZZ9'])->assertCreated()->json('data.id');
        $this->api($admin, 'PATCH', '/api/v1/devices/'.$other, ['serial_number' => 'ab-123'])->assertOk();
        $this->api($admin, 'PATCH', '/api/v1/devices/'.$other, ['serial_number' => 'AB124'])->assertUnprocessable();
    }

    public function test_liste_nur_eigener_mandant_und_kunde(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $adminB = $this->user($this->b, SystemRole::TenantAdmin);
        $names = fn (User $u, string $q = '') => array_column($this->api($u, 'GET', '/api/v1/devices'.$q)->assertOk()->json('data'), 'name');
        $this->make($admin, ['name' => 'A1-Gerät'])->assertCreated();
        $this->make($admin, ['name' => 'A2-Gerät', 'organization_id' => $this->org['a2']->id, 'site_id' => $this->site['s3']->id])->assertCreated();
        $this->actingAsSystem();
        $tb = DeviceType::query()->create(['tenant_id' => $this->b->id, 'name' => 'B-Typ']);
        $vb = DeviceTypeVersion::query()->create(['tenant_id' => $this->b->id, 'device_type_id' => $tb->id, 'version' => 1]);
        $vb->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->context()->leaveSystem();
        $this->api($adminB, 'POST', '/api/v1/devices', ['organization_id' => $this->org['b1']->id, 'device_type_id' => $tb->id, 'name' => 'B-Gerät', 'site_id' => $this->site['sb']->id])->assertCreated();

        $this->assertEqualsCanonicalizing(['A1-Gerät', 'A2-Gerät'], $names($admin));
        $this->assertSame(['B-Gerät'], $names($adminB));
        $this->assertSame(['A1-Gerät'], $names($admin, '?organization_id='.$this->org['a1']->id));
        $this->assertSame([], $names($admin, '?organization_id='.$this->org['b1']->id), 'fremder Mandant bleibt leer, auch mit Filter');
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->assertSame(['A1-Gerät'], $names($ca));
        $this->assertSame([], $names($ca, '?organization_id='.$this->org['a2']->id));
    }

    public function test_suche_filter_sortierung_und_seiten(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->make($admin, ['name' => 'Alpha', 'serial_number' => 'S-1', 'values' => ['leistung' => 10, 'standort_info' => 'Keller']])->assertCreated();
        $this->make($admin, ['name' => 'Beta', 'serial_number' => 'S-2', 'site_id' => $this->site['s2']->id, 'values' => ['leistung' => 50, 'notiz' => 'Keller']])->assertCreated();
        $this->make($admin, ['name' => 'Gamma_100%', 'inventory_number' => 'X-9', 'values' => ['leistung' => 90]])->assertCreated();
        $names = fn (string $q) => array_column($this->api($admin, 'GET', '/api/v1/devices?'.$q)->assertOk()->json('data'), 'name');

        $this->assertSame(['Alpha', 'Beta', 'Gamma_100%'], $names(''));
        $this->assertSame(['Gamma_100%', 'Beta', 'Alpha'], $names('sort=name&direction=desc'));
        $this->assertSame(['Beta'], $names('q=S-2'));
        $this->assertSame(['Gamma_100%'], $names('q='.urlencode('X-9')));
        $this->assertSame(['Gamma_100%'], $names('q='.urlencode('_100%')), 'Platzhalter werden wörtlich gesucht');
        $this->assertSame(['Alpha'], $names('q=Keller'), 'durchsuchbares Feld, nicht das nicht indizierte');
        $this->assertSame(['Beta'], $names('site_id='.$this->site['s2']->id));
        $this->assertSame(['Beta', 'Gamma_100%'], $names('device_type_id='.$this->type->id.'&fields[leistung][min]=50'));
        $this->assertSame(['Alpha'], $names('device_type_id='.$this->type->id.'&fields[leistung]=10'));
        $this->assertSame(['Alpha', 'Beta'], $names('device_type_id='.$this->type->id.'&fields[leistung][max]=50'));
        $this->assertSame([], $names('device_type_id='.$this->type->id.'&fields[notiz]=Keller'), 'nicht filterbares Feld');
        $page = $this->api($admin, 'GET', '/api/v1/devices?per_page=2&page=2')->assertOk();
        $this->assertSame(['Gamma_100%'], array_column($page->json('data'), 'name'));
        $this->assertSame(3, $page->json('meta.total'));
        $this->api($admin, 'GET', '/api/v1/devices?operating_status=blocked')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_aendern_fuehrt_zuordnungshistorie_und_index_nach(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->make($admin, ['values' => ['leistung' => 10, 'standort_info' => 'alt']])->assertCreated()->json('data.id');
        $r = $this->api($admin, 'PATCH', '/api/v1/devices/'.$id, ['site_id' => $this->site['s2']->id, 'name' => 'Neu', 'values' => ['leistung' => 99]])->assertOk();
        $this->assertSame([$id, $this->site['s2']->id, 'Neu', 99, false], [$r->json('data.id'), $r->json('data.site_id'), $r->json('data.name'), $r->json('data.values.leistung'), $r->json('data.incomplete')]);
        $hist = $this->api($admin, 'GET', '/api/v1/devices/'.$id)->json('data.assignments');
        $this->assertCount(2, $hist);
        $this->assertNotNull($hist[0]['valid_until']);
        $this->assertNull($hist[1]['valid_until']);
        $this->actingAsSystem();
        $rows = DeviceFieldIndex::query()->where('device_id', $id)->get();
        $this->assertCount(1, $rows, 'der alte durchsuchbare Wert ist aus dem Index entfernt');
        $this->assertEquals(99, $rows->first()->v_num);
        $this->context()->leaveSystem();
        // Kunde und Typ sind nach dem Anlegen fest
        $this->api($admin, 'PATCH', '/api/v1/devices/'.$id, ['organization_id' => $this->org['a2']->id])->assertUnprocessable();
        $this->api($admin, 'PATCH', '/api/v1/devices/'.$id, ['device_type_id' => $this->type->id])->assertUnprocessable();
        // Ohne Änderung des Orts entsteht keine neue Zuordnung
        $this->api($admin, 'PATCH', '/api/v1/devices/'.$id, ['name' => 'Nochmal', 'site_id' => $this->site['s2']->id])->assertOk();
        $this->assertCount(2, $this->api($admin, 'GET', '/api/v1/devices/'.$id)->json('data.assignments'));
    }

    public function test_ausser_betrieb_nehmen_schliesst_aenderungen_aus_und_bleibt_erhalten(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->make($admin)->assertCreated()->json('data.id');
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->api($tech, 'POST', '/api/v1/devices/'.$id.'/decommission', ['date' => '2026-01-01', 'reason' => 'x'])->assertForbidden();
        $this->api($admin, 'POST', '/api/v1/devices/'.$id.'/decommission', ['reason' => 'Defekt'])->assertUnprocessable()->assertJsonValidationErrors(['date']);
        $this->api($admin, 'POST', '/api/v1/devices/'.$id.'/decommission', ['date' => '2999-01-01', 'reason' => 'Defekt'])->assertUnprocessable();
        $r = $this->api($admin, 'POST', '/api/v1/devices/'.$id.'/decommission', ['date' => '2026-02-01', 'reason' => 'Defekt'])->assertOk();
        $this->assertSame(['out_of_service', '2026-02-01', 'Defekt'], [$r->json('data.operating_status'), $r->json('data.decommissioned_on'), $r->json('data.decommission_reason')]);
        $this->api($admin, 'PATCH', '/api/v1/devices/'.$id, ['name' => 'Spät'])->assertUnprocessable();
        $this->api($admin, 'POST', '/api/v1/devices/'.$id.'/decommission', ['date' => '2026-02-01', 'reason' => 'nochmal'])->assertUnprocessable();
        $events = $this->api($admin, 'GET', '/api/v1/devices/'.$id)->json('data.status_events');
        $this->assertSame(['active', 'out_of_service'], array_column($events, 'status'));
        $this->assertSame('active', $events[1]['previous_status']);
        $this->actingAsSystem();
        $this->assertSame(1, AuditEvent::query()->where('event', 'status.changed')->where('subject_id', $id)->count());
        $this->context()->leaveSystem();
        $this->assertSame([], $this->api($admin, 'GET', '/api/v1/devices')->json('data'));
        $this->assertCount(1, $this->api($admin, 'GET', '/api/v1/devices?decommissioned=include')->json('data'));
        $this->assertCount(1, $this->api($admin, 'GET', '/api/v1/devices?decommissioned=only')->json('data'));
    }

    public function test_rechte_und_standortbezug(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d1 = $this->make($admin, ['name' => 'Gerät s1'])->assertCreated()->json('data.id');
        $d2 = $this->make($admin, ['name' => 'Gerät s2', 'site_id' => $this->site['s2']->id])->assertCreated()->json('data.id');
        $employee = $this->user($this->a, SystemRole::Employee, ['a1']);
        $this->assertCount(2, $this->api($employee, 'GET', '/api/v1/devices')->assertOk()->json('data'));
        $this->make($employee)->assertForbidden();
        $this->api($employee, 'PATCH', '/api/v1/devices/'.$d1, ['name' => 'x'])->assertForbidden();
        $readOnly = $this->user($this->a, SystemRole::ReadOnly, ['a1']);
        $this->make($readOnly)->assertForbidden();

        // Standortleiter: nur Geräte des eigenen Standorts, anlegen nur dort
        $mgr = $this->user($this->a, SystemRole::SiteManager, ['a1']);
        $this->assertSame([], $this->api($mgr, 'GET', '/api/v1/devices')->assertOk()->json('data'));
        $this->api($mgr, 'GET', '/api/v1/devices/'.$d1)->assertForbidden();
        $this->actingAsSystem();
        $this->site['s1']->responsibles()->attach($mgr->id);
        $this->context()->leaveSystem();
        $this->assertSame(['Gerät s1'], array_column($this->api($mgr, 'GET', '/api/v1/devices')->json('data'), 'name'));
        $this->api($mgr, 'GET', '/api/v1/devices/'.$d1)->assertOk();
        $this->api($mgr, 'GET', '/api/v1/devices/'.$d2)->assertForbidden();
        $this->api($mgr, 'PATCH', '/api/v1/devices/'.$d1, ['name' => 'Eigenes'])->assertOk();
        $this->make($mgr, ['site_id' => $this->site['s2']->id])->assertUnprocessable()->assertJsonValidationErrors(['site_id']);
        $this->make($mgr, ['site_id' => null])->assertUnprocessable()->assertJsonValidationErrors(['site_id']);
        $this->make($mgr)->assertCreated();
        // Verschieben auf einen fremden Standort ist ebenfalls nicht möglich
        $this->api($mgr, 'PATCH', '/api/v1/devices/'.$d1, ['site_id' => $this->site['s2']->id])->assertUnprocessable();
    }

    public function test_kennung_unveraenderlich_und_geraet_nicht_loeschbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->make($admin)->assertCreated()->json('data.id');
        $this->actingAsSystem();
        $device = Device::query()->findOrFail($id);
        try {
            $device->delete();
            $this->fail('Löschen muss scheitern');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
        $device->id = 'andere-kennung';
        $this->expectException(LogicException::class);
        $device->save();
    }

    public function test_wertespeicher_fuer_die_typmigration(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->make($admin, ['values' => ['leistung' => 10]])->assertCreated()->json('data.id');
        $this->actingAsSystem();
        $v2 = DeviceTypeVersion::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $this->type->id, 'version' => 2]);
        FieldDefinition::query()->create(['tenant_id' => $this->a->id, 'device_type_version_id' => $v2->id, 'key' => 'leistung', 'type' => 'decimal', 'label' => 'Leistung', 'filterable' => true, 'sort_order' => 1]);
        $v2->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->context()->leaveSystem();
        $this->context()->set($this->a->id, null);
        $store = app(DeviceValueStore::class);
        $found = iterator_to_array($store->devicesToMigrate($this->type->id, $v2->id, null), false);
        $this->assertSame([$id, $this->version->id, ['leistung' => 10]], [$found[0]->id, $found[0]->typeVersionId, $found[0]->values]);
        $this->assertSame([], iterator_to_array($store->devicesToMigrate($this->type->id, $v2->id, ['00000000-0000-4000-8000-000000000000']), false));
        $store->saveMigrated($id, $v2->id, ['leistung' => 10], false);
        $this->assertSame([], iterator_to_array($store->devicesToMigrate($this->type->id, $v2->id, null), false));
        $this->assertSame($v2->id, Device::query()->findOrFail($id)->device_type_version_id);
        $this->assertSame(1, DeviceFieldIndex::query()->where('device_id', $id)->count());
    }
}
