<?php

namespace Tests\Feature\Catalog;

use App\Authorization\PermissionSync;
use App\Catalog\Migration\DeviceRecord;
use App\Catalog\Migration\DeviceValueStore;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\ArchivedFieldValue;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Support\ArrayDeviceStore;
use Tests\TestCase;

class TypeMigrationTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Organization $orgA;

    private string $type;

    private string $v1;

    private string $v2;

    private ArrayDeviceStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->orgA = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $type = DeviceType::query()->create(['tenant_id' => $this->a->id, 'name' => 'Laser']);
        $this->type = $type->id;
        $one = DeviceTypeVersion::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $type->id, 'version' => 1]);
        $two = DeviceTypeVersion::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $type->id, 'version' => 2]);
        $f = fn ($v, $key, $t, $extra = []) => FieldDefinition::query()->create(['tenant_id' => $this->a->id, 'device_type_version_id' => $v->id, 'key' => $key, 'type' => $t, 'label' => strtoupper($key), 'sort_order' => 1, ...$extra]);
        // v1: Name (Pflicht), Leistung, Farbe (rot/grün), Altfeld
        $f($one, 'name', 'text', ['required' => true]);
        $f($one, 'power', 'decimal');
        $f($one, 'color', 'select', ['options' => [['value' => 'red', 'label' => 'Rot'], ['value' => 'green', 'label' => 'Grün']]]);
        $f($one, 'legacy', 'text');
        // v2: Altfeld entfernt, Farbe ohne „rot“, Leistung jetzt Ganzzahl, neues Pflichtfeld „serial“
        $f($two, 'name', 'text', ['required' => true]);
        $f($two, 'power', 'integer');
        $f($two, 'color', 'select', ['options' => [['value' => 'green', 'label' => 'Grün'], ['value' => 'blue', 'label' => 'Blau']]]);
        $f($two, 'serial', 'text', ['required' => true]);
        $one->forceFill(['status' => ReleaseStatus::Approved])->save();
        $two->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->v1 = $one->id;
        $this->v2 = $two->id;
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->store = new ArrayDeviceStore;
        $this->app->instance(DeviceValueStore::class, $this->store);
    }

    private function user(Tenant $t, SystemRole $role, bool $org = false): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $org ? OrganizationScope::Assigned : OrganizationScope::All]);
        if ($org) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->orgA->id]);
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

    private function migrate(User $u, string $mode = 'dry_run', array $ids = [], ?string $version = null)
    {
        return $this->api($u, 'POST', '/api/v1/catalog/device-type-versions/'.($version ?? $this->v2).'/migrations', ['mode' => $mode, ...($ids ? ['device_ids' => $ids] : [])]);
    }

    private function devices(): array
    {
        $d1 = (string) Str::uuid();
        $d2 = (string) Str::uuid();
        $d3 = (string) Str::uuid();
        $this->store->add(new DeviceRecord($d1, $this->v1, ['name' => 'Laser 1', 'power' => 5, 'color' => 'red', 'legacy' => 'alte Notiz']));
        $this->store->add(new DeviceRecord($d2, $this->v1, ['name' => 'Laser 2', 'power' => 7, 'color' => 'green', 'serial' => 'S-2']));
        $this->store->add(new DeviceRecord($d3, $this->v1, ['power' => 1]));

        return [$d1, $d2, $d3];
    }

    public function test_probelauf_liefert_bericht_und_aendert_nichts(): void
    {
        [$d1, $d2, $d3] = $this->devices();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $before = $this->store->snapshot();
        $r = $this->migrate($admin)->assertStatus(202)->assertJsonPath('data.mode', 'dry_run');
        $run = $this->api($admin, 'GET', '/api/v1/catalog/type-migrations/'.$r->json('data.id'))->assertOk();
        $this->assertSame(['done', 3, 0], [$run->json('data.status'), $run->json('data.total'), $run->json('data.migrated')]);
        $this->assertSame(2, $run->json('data.incomplete')); // d1 und d3 (d2 hat die Seriennummer)
        $byId = collect($run->json('data.report'))->keyBy('device_id');
        $this->assertSame(['serial'], $byId[$d1]['missing_required']);
        $this->assertEqualsCanonicalizing(['legacy:removed', 'color:invalid'], array_map(fn ($a) => $a['key'].':'.$a['reason'], $byId[$d1]['archived']));
        $this->assertSame([], $byId[$d2]['archived']);
        $this->assertFalse($byId[$d2]['incomplete']);
        $this->assertEqualsCanonicalizing(['name', 'serial'], $byId[$d3]['missing_required']);
        $this->assertSame($before, $this->store->snapshot(), 'Probelauf darf nichts ändern');
        $this->assertSame(0, ArchivedFieldValue::query()->withoutGlobalScopes()->count());
    }

    public function test_ausfuehrung_archiviert_ohne_datenverlust_und_markiert_unvollstaendig(): void
    {
        [$d1, $d2, $d3] = $this->devices();
        $original = $this->store->snapshot();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $run = $this->migrate($admin, 'execute')->assertStatus(202)->json('data.id');
        $res = $this->api($admin, 'GET', "/api/v1/catalog/type-migrations/$run")->json('data');
        $this->assertSame(['done', 3, 3, 2, 0], [$res['status'], $res['total'], $res['migrated'], $res['incomplete'], $res['failed']]);
        $now = $this->store->snapshot();
        foreach ([$d1, $d2, $d3] as $id) {
            $this->assertSame($this->v2, $now[$id]['version']);
        }
        $this->assertSame(['name' => 'Laser 1', 'power' => 5], $now[$d1]['values']);
        $this->assertTrue($now[$d1]['incomplete']);
        $this->assertFalse($now[$d2]['incomplete']);
        $this->assertEquals(['name' => 'Laser 2', 'power' => 7, 'color' => 'green', 'serial' => 'S-2'], $now[$d2]['values']);

        // Keine Datenverluste: Jeder Ausgangswert steht entweder unverändert im Gerät oder im Archiv
        $this->actingAsSystem();
        $archive = ArchivedFieldValue::query()->get()->groupBy('device_id');
        foreach ($original as $id => $o) {
            foreach ($o['values'] as $key => $value) {
                $kept = array_key_exists($key, $now[$id]['values']) && $now[$id]['values'][$key] == $value;
                $archived = ($archive[$id] ?? collect())->contains(fn ($a) => $a->field_key === $key && $a->value == $value);
                $this->assertTrue($kept xor $archived, "Wert $key von Gerät $id geht verloren oder steht doppelt");
            }
        }
        $legacy = $archive[$d1]->firstWhere('field_key', 'legacy');
        $this->assertSame(['alte Notiz', 'removed', $run, $this->v1, $this->v2], [$legacy->value, $legacy->reason, $legacy->run_id, $legacy->from_version_id, $legacy->to_version_id]);
        $this->assertSame('invalid', $archive[$d1]->firstWhere('field_key', 'color')->reason);

        // Wiederholung: bereits migrierte Geräte werden nicht erneut angefasst
        $this->context()->leaveSystem();
        $this->context()->clear();
        $again = $this->api($admin, 'GET', '/api/v1/catalog/type-migrations/'.$this->migrate($admin, 'execute')->json('data.id'))->json('data');
        $this->assertSame([0, 0], [$again['total'], $again['migrated']]);
        $this->actingAsSystem();
        $this->assertSame(2, ArchivedFieldValue::query()->count());
    }

    public function test_auswahl_einzelner_geraete_und_unbekannte_ids(): void
    {
        [$d1, $d2] = $this->devices();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $run = $this->migrate($admin, 'execute', [$d2, (string) Str::uuid()])->json('data.id');
        $this->assertSame([1, 1], [$this->api($admin, 'GET', "/api/v1/catalog/type-migrations/$run")->json('data.total'), $this->api($admin, 'GET', "/api/v1/catalog/type-migrations/$run")->json('data.migrated')]);
        $snap = $this->store->snapshot();
        $this->assertSame($this->v2, $snap[$d2]['version']);
        $this->assertSame($this->v1, $snap[$d1]['version']);
        $this->migrate($admin, 'execute', ['kein-uuid'])->assertStatus(422);
    }

    public function test_ausfuehrung_nur_auf_freigegebene_version(): void
    {
        $this->actingAsSystem();
        $draft = DeviceTypeVersion::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $this->type, 'version' => 3]);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->migrate($admin, 'execute', [], $draft->id)->assertStatus(422);
        $this->migrate($admin, 'dry_run', [], $draft->id)->assertStatus(202);
        $this->migrate($admin, 'unfug')->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$draft->id/withdraw")->assertOk();
        $this->migrate($admin, 'dry_run', [], $draft->id)->assertStatus(422);
    }

    public function test_bericht_ist_als_csv_exportierbar(): void
    {
        [$d1] = $this->devices();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $run = $this->migrate($admin)->json('data.id');
        $csv = $this->api($admin, 'GET', "/api/v1/catalog/type-migrations/$run/export")->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $lines = array_values(array_filter(explode("\n", $csv)));
        $this->assertSame('device_id;from_version_id;result;incomplete;missing_required;archived_fields', $lines[0]);
        $this->assertCount(4, $lines);
        $row = collect($lines)->first(fn ($l) => str_starts_with($l, $d1));
        $this->assertStringContainsString(';yes;serial;', $row);
        $this->assertStringContainsString('legacy:removed', $row);
    }

    public function test_liste_und_mandantentrennung(): void
    {
        $this->devices();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $run = $this->migrate($admin)->json('data.id');
        $this->assertSame([$run], array_column($this->api($admin, 'GET', '/api/v1/catalog/type-migrations')->assertOk()->json('data'), 'id'));
        $b = $this->user($this->b, SystemRole::TenantAdmin);
        $this->assertSame([], $this->api($b, 'GET', '/api/v1/catalog/type-migrations')->json('data'));
        $this->api($b, 'GET', "/api/v1/catalog/type-migrations/$run")->assertNotFound();
        $this->api($b, 'GET', "/api/v1/catalog/type-migrations/$run/export")->assertNotFound();
        $this->migrate($b)->assertNotFound();
        $ro = $this->user($this->a, SystemRole::ReadOnly);
        $this->api($ro, 'GET', "/api/v1/catalog/type-migrations/$run")->assertOk();
        $this->migrate($ro)->assertForbidden();
    }

    public function test_archivierte_werte_sind_unveraenderlich(): void
    {
        $this->devices();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->migrate($admin, 'execute');
        $this->actingAsSystem();
        $a = ArchivedFieldValue::query()->firstOrFail();
        try {
            $a->update(['value' => 'x']);
            $this->fail('Änderung muss scheitern');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $this->expectException(\LogicException::class);
        $a->delete();
    }
}
