<?php

namespace Tests\Feature\Catalog;

use App\Authorization\PermissionSync;
use App\Catalog\FieldValidator;
use App\Catalog\FieldValueIndexer;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\DeviceFieldIndex;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use App\Models\FieldGroup;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class FieldDefinitionTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Organization $orgA;

    private string $globalType;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->orgA = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $t = DeviceType::query()->create(['tenant_id' => null, 'name' => 'Globaler Laser']);
        $this->globalType = $t->id;
        $v = DeviceTypeVersion::query()->create(['tenant_id' => null, 'device_type_id' => $t->id, 'version' => 1, 'source' => 'Herstellerdatenblatt']);
        FieldGroup::query()->create(['tenant_id' => null, 'device_type_version_id' => $v->id, 'name' => 'Technische Daten']);
        $v->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->context()->leaveSystem();
        $this->context()->clear();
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

    private function draft(User $admin): string
    {
        return $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Typ '.uniqid()])->json('data.versions.0.id');
    }

    private function field(User $admin, string $version, array $data)
    {
        return $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$version/fields", $data);
    }

    private function check(User $u, string $version, array $values, bool $enforce = true)
    {
        return $this->api($u, 'POST', "/api/v1/catalog/device-type-versions/$version/validate", ['values' => $values, 'enforce_required' => $enforce]);
    }

    public function test_felder_anlegen_aendern_loeschen_und_reihenfolge(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v = $this->draft($admin);
        $g = $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v/groups", ['name' => 'Technik'])->json('data.id');
        $r = $this->field($admin, $v, ['key' => 'power', 'type' => 'decimal', 'label' => 'Leistung', 'unit' => 'kW', 'required' => true, 'filterable' => true, 'field_group_id' => $g, 'rules' => ['min' => 0, 'max' => 100, 'decimals' => 2]])->assertCreated();
        $this->assertSame(['Leistung', 'kW', true, 1, 'customer_visible'], [$r->json('data.label'), $r->json('data.unit'), $r->json('data.required'), $r->json('data.sort_order'), $r->json('data.visibility')]);
        $this->assertSame(2, $this->field($admin, $v, ['key' => 'serial', 'type' => 'text', 'label' => 'Seriennummer'])->json('data.sort_order'));
        $this->assertSame(['power', 'serial'], array_column($this->api($admin, 'GET', "/api/v1/catalog/device-type-versions/$v")->json('data.fields'), 'key'));

        // Schlüssel: Format, eindeutig, unveränderlich
        $this->field($admin, $v, ['key' => 'Power', 'type' => 'text', 'label' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['key']);
        $this->field($admin, $v, ['key' => 'power', 'type' => 'text', 'label' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['key']);
        $fid = $r->json('data.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-definitions/$fid", ['key' => 'neu'])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-definitions/$fid", ['label' => 'Nennleistung', 'rules' => ['min' => 1, 'max' => 50]])->assertOk()->assertJsonPath('data.label', 'Nennleistung')->assertJsonPath('data.rules.max', 50);
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-definitions/$fid", ['rules' => ['min' => 9, 'max' => 5]])->assertStatus(422)->assertJsonValidationErrors(['rules']);
        // Typwechsel entfernt nicht passende Regeln
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-definitions/$fid", ['type' => 'boolean'])->assertOk()->assertJsonPath('data.rules', null);
        // Gruppe aus anderer Version ist unbekannt
        $other = $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/{$this->draft($admin)}/groups", ['name' => 'Fremd'])->json('data.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-definitions/$fid", ['field_group_id' => $other])->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/field-definitions/$fid")->assertNoContent();
        $this->assertSame(['serial'], array_column($this->api($admin, 'GET', "/api/v1/catalog/device-type-versions/$v")->json('data.fields'), 'key'));
    }

    public function test_auswahlfelder_brauchen_eindeutige_werte(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v = $this->draft($admin);
        $this->field($admin, $v, ['key' => 'klasse', 'type' => 'select', 'label' => 'Schutzklasse'])->assertStatus(422)->assertJsonValidationErrors(['options']);
        $this->field($admin, $v, ['key' => 'klasse', 'type' => 'select', 'label' => 'Schutzklasse', 'options' => [['value' => 'I', 'label' => 'I'], ['value' => 'I', 'label' => 'I']]])->assertStatus(422);
        $this->field($admin, $v, ['key' => 'klasse', 'type' => 'select', 'label' => 'Schutzklasse', 'options' => [['value' => 'I']]])->assertStatus(422);
        $this->field($admin, $v, ['key' => 'klasse', 'type' => 'select', 'label' => 'Schutzklasse', 'options' => [['value' => 'I', 'label' => 'Klasse I'], ['value' => 'II', 'label' => 'Klasse II']]])->assertCreated();
        // Link auf unbekannten Typ
        $this->field($admin, $v, ['key' => 'zugehoerig', 'type' => 'link', 'label' => 'Zugehörig', 'link_device_type_id' => (string) Str::uuid()])->assertStatus(422);
        $this->field($admin, $v, ['key' => 'zugehoerig', 'type' => 'link', 'label' => 'Zugehörig'])->assertCreated();
    }

    public function test_alle_feldtypen_gueltige_und_ungueltige_werte(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v = $this->draft($admin);
        $opts = [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B'], ['value' => 'c', 'label' => 'C']];
        foreach ([
            ['text', 'text', ['min_length' => 2, 'max_length' => 5], null],
            ['int', 'integer', ['min' => 0, 'max' => 100], null],
            ['dec', 'decimal', ['min' => 0, 'max' => 10, 'decimals' => 2], null],
            ['day', 'date', ['min' => '2020-01-01', 'max' => '2030-12-31'], null],
            ['sel', 'select', [], $opts],
            ['multi', 'multiselect', ['min_items' => 1, 'max_items' => 2], $opts],
            ['flag', 'boolean', [], null],
            ['doc', 'file', [], null],
            ['pic', 'image', [], null],
            ['rel', 'link', [], null],
        ] as [$key, $type, $rules, $options]) {
            $this->field($admin, $v, array_filter(['key' => $key, 'type' => $type, 'label' => strtoupper($key), 'rules' => $rules ?: null, 'options' => $options], fn ($x) => $x !== null))->assertCreated();
        }
        $uuid = (string) Str::uuid();
        $ok = $this->check($admin, $v, ['text' => 'abc', 'int' => '42', 'dec' => '3.14', 'day' => '2026-05-01', 'sel' => 'b', 'multi' => ['a', 'c'], 'flag' => false, 'doc' => $uuid, 'pic' => $uuid, 'rel' => $uuid])->assertOk();
        $this->assertSame(['text' => 'abc', 'int' => 42, 'dec' => 3.14, 'day' => '2026-05-01', 'sel' => 'b', 'multi' => ['a', 'c'], 'flag' => false, 'doc' => $uuid, 'pic' => $uuid, 'rel' => $uuid], $ok->json('data'));

        $bad = [
            'text' => ['a', 'abcdefg', ['x']], 'int' => ['x', '1.5', -1, 101], 'dec' => ['x', -0.5, 11, '1.234'], 'day' => ['2026-13-40', 'morgen', '2019-12-31', '2031-01-01'],
            'sel' => ['z', ['a']], 'multi' => ['a', ['a', 'a'], ['a', 'b', 'c'], ['z'], []], 'flag' => ['vielleicht'], 'doc' => ['kein-uuid'], 'pic' => [5], 'rel' => ['x'],
        ];
        foreach ($bad as $key => $values) {
            foreach ($values as $value) {
                if ($key === 'multi' && $value === []) {
                    continue; // leer = nicht gesetzt, bei optionalen Feldern erlaubt
                }
                $this->assertSame(422, $this->check($admin, $v, [$key => $value])->getStatusCode(), "Wert für $key wurde akzeptiert: ".json_encode($value));
            }
        }
        // Meldungen tragen die Feldbezeichnung
        $this->assertStringContainsString('INT', $this->check($admin, $v, ['int' => 'x'])->json('errors')['values.int'][0]);
        // Unbekannte Felder werden abgelehnt, leere Werte entfernt
        $this->check($admin, $v, ['gibtsnicht' => 1])->assertStatus(422)->assertJsonValidationErrors(['values.gibtsnicht']);
        $this->assertSame([], $this->check($admin, $v, ['text' => '', 'int' => null, 'multi' => []])->assertOk()->json('data'));
    }

    public function test_pflichtfelder_und_unvollstaendig(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v = $this->draft($admin);
        $this->field($admin, $v, ['key' => 'serial', 'type' => 'text', 'label' => 'Seriennummer', 'required' => true])->assertCreated();
        $this->field($admin, $v, ['key' => 'mobil', 'type' => 'boolean', 'label' => 'Mobil', 'required' => true])->assertCreated();
        $this->check($admin, $v, [])->assertStatus(422)->assertJsonValidationErrors(['values.serial', 'values.mobil']);
        $this->check($admin, $v, ['serial' => 'S1', 'mobil' => false])->assertOk()->assertJsonPath('data.mobil', false); // „Nein“ erfüllt ein Pflichtfeld
        // Ohne Pflichtprüfung (Migration): kein Fehler, aber als unvollständig gemeldet
        $this->check($admin, $v, ['serial' => 'S1'], false)->assertOk()->assertJsonPath('missing_required', ['mobil']);
    }

    public function test_nur_entwuerfe_sind_aenderbar_und_neue_versionen_erben_felder(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $type = $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Server'])->json('data');
        $v1 = $type['versions'][0]['id'];
        $g = $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/groups", ['name' => 'HW'])->json('data.id');
        $f = $this->field($admin, $v1, ['key' => 'ram', 'type' => 'integer', 'label' => 'RAM', 'unit' => 'GB', 'field_group_id' => $g, 'required' => true])->json('data.id');
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/approve")->assertOk();

        $this->field($admin, $v1, ['key' => 'cpu', 'type' => 'text', 'label' => 'CPU'])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-definitions/$f", ['label' => 'Speicher'])->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/field-definitions/$f")->assertStatus(422);

        // Neue Version: Felder samt Gruppenzuordnung kopiert, Änderungen betreffen nur den Entwurf
        $v2 = $this->api($admin, 'POST', "/api/v1/catalog/device-types/{$type['id']}/versions")->assertCreated();
        $f2 = $v2->json('data.fields.0');
        $this->assertSame(['ram', 'GB', true], [$f2['key'], $f2['unit'], $f2['required']]);
        $this->assertSame($v2->json('data.groups.0.id'), $f2['field_group_id']);
        $this->assertNotSame($f, $f2['id']);
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-definitions/{$f2['id']}", ['label' => 'Speicher'])->assertOk();
        $this->assertSame('RAM', $this->api($admin, 'GET', "/api/v1/catalog/device-type-versions/$v1")->json('data.fields.0.label'));
        // Entwurf löschen entfernt seine Felder; Typ löschen entfernt alle
        $this->api($admin, 'DELETE', "/api/v1/catalog/device-type-versions/{$v2->json('data.id')}")->assertNoContent();
        $this->api($admin, 'DELETE', "/api/v1/catalog/device-types/{$type['id']}")->assertNoContent();
        $this->actingAsSystem();
        $this->assertSame(0, FieldDefinition::query()->count());
    }

    public function test_interne_felder_sieht_nur_wer_interne_inhalte_sehen_darf(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v = $this->draft($admin);
        $this->field($admin, $v, ['key' => 'ek', 'type' => 'decimal', 'label' => 'Einkaufspreis', 'visibility' => 'internal'])->assertCreated();
        $this->field($admin, $v, ['key' => 'serial', 'type' => 'text', 'label' => 'Seriennummer'])->assertCreated();
        $this->assertSame(['ek', 'serial'], array_column($this->api($admin, 'GET', "/api/v1/catalog/device-type-versions/$v")->json('data.fields'), 'key'));
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, true);
        $this->assertSame(['serial'], array_column($this->api($customer, 'GET', "/api/v1/catalog/device-type-versions/$v")->json('data.fields'), 'key'));
        $this->field($customer, $v, ['key' => 'x', 'type' => 'text', 'label' => 'x'])->assertForbidden();
    }

    public function test_filterbare_felder_sind_indiziert(): void
    {
        $this->assertContains('dfi_str', array_column(Schema::getIndexes('device_field_index'), 'name'));
        $this->assertContains('dfi_num', array_column(Schema::getIndexes('device_field_index'), 'name'));
        $this->assertContains('dfi_date', array_column(Schema::getIndexes('device_field_index'), 'name'));

        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v = $this->draft($admin);
        $opts = [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']];
        $this->field($admin, $v, ['key' => 'serial', 'type' => 'text', 'label' => 'S', 'filterable' => true])->assertCreated();
        $this->field($admin, $v, ['key' => 'hours', 'type' => 'integer', 'label' => 'H', 'searchable' => true])->assertCreated();
        $this->field($admin, $v, ['key' => 'since', 'type' => 'date', 'label' => 'D', 'filterable' => true])->assertCreated();
        $this->field($admin, $v, ['key' => 'tags', 'type' => 'multiselect', 'label' => 'T', 'options' => $opts, 'filterable' => true])->assertCreated();
        $this->field($admin, $v, ['key' => 'mobile', 'type' => 'boolean', 'label' => 'M', 'filterable' => true])->assertCreated();
        $this->field($admin, $v, ['key' => 'note', 'type' => 'text', 'label' => 'N'])->assertCreated(); // weder filter- noch durchsuchbar

        $this->actingAsSystem();
        $version = DeviceTypeVersion::query()->findOrFail($v);
        $validator = app(FieldValidator::class);
        $indexer = app(FieldValueIndexer::class);
        $values = $validator->validate($version, ['serial' => 'S-1', 'hours' => 120, 'since' => '2026-01-02', 'tags' => ['a', 'b'], 'mobile' => true, 'note' => 'nicht indiziert']);
        $rows = $indexer->rowsFor($version, $values);
        $this->assertCount(6, $rows); // serial, hours, since, 2× tags, mobile – nicht note
        $by = collect($rows)->groupBy('field_id');
        $this->assertCount(5, $by);

        $device = (string) Str::uuid();
        $indexer->sync($device, $this->a->id, $version, $values);
        $this->assertSame(6, DeviceFieldIndex::query()->where('device_id', $device)->count());
        $this->assertSame(1, DeviceFieldIndex::query()->where('v_str', 'S-1')->count());
        $this->assertSame(1, DeviceFieldIndex::query()->where('v_num', 120)->count());
        $this->assertSame(1, DeviceFieldIndex::query()->where('v_date', '2026-01-02')->count());
        // Erneutes Speichern ersetzt die Zeilen
        $indexer->sync($device, $this->a->id, $version, ['serial' => 'S-2']);
        $this->assertSame(['S-2'], DeviceFieldIndex::query()->where('device_id', $device)->pluck('v_str')->all());
    }

    public function test_fremder_mandant_und_lesende_rollen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v = $this->draft($admin);
        $f = $this->field($admin, $v, ['key' => 'serial', 'type' => 'text', 'label' => 'Geheimfeld'])->json('data.id');
        $b = $this->user($this->b, SystemRole::TenantAdmin);
        $this->field($b, $v, ['key' => 'x', 'type' => 'text', 'label' => 'x'])->assertNotFound();
        $this->check($b, $v, [])->assertNotFound();
        $this->api($b, 'PATCH', "/api/v1/catalog/field-definitions/$f", ['label' => 'x'])->assertNotFound();
        $this->api($b, 'DELETE', "/api/v1/catalog/field-definitions/$f")->assertNotFound();
        $ro = $this->user($this->a, SystemRole::ReadOnly);
        $this->check($ro, $v, [])->assertOk();
        $this->api($ro, 'PATCH', "/api/v1/catalog/field-definitions/$f", ['label' => 'x'])->assertForbidden();
    }
}
