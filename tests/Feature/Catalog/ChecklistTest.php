<?php

namespace Tests\Feature\Catalog;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\ChecklistItem;
use App\Models\ChecklistVersion;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\Manufacturer;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** DB-064: versionierte Checklisten. */
class ChecklistTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Organization $orgA;

    private string $type;

    private string $model;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->orgA = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $t = DeviceType::query()->create(['tenant_id' => $this->a->id, 'name' => 'Eigener Typ']);
        $m = Manufacturer::query()->create(['tenant_id' => $this->a->id, 'name' => 'Eigenwerk']);
        $this->model = DeviceModel::query()->create(['tenant_id' => $this->a->id, 'manufacturer_id' => $m->id, 'device_type_id' => $t->id, 'name' => 'Modell X'])->id;
        $this->type = $t->id;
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

    private function measurement(array $over = []): array
    {
        return ['key' => 'druck', 'type' => 'measurement', 'label' => 'Betriebsdruck', 'unit' => 'bar', 'target_nominal' => 6, 'target_min' => 5.5, 'target_max' => 6.5, 'source_kind' => 'manufacturer', 'source_text' => 'Betriebsanleitung Kap. 4.2', ...$over];
    }

    private function items(): array
    {
        return [['key' => 'sicht', 'type' => 'yes_no', 'label' => 'Sichtprüfung ohne Befund', 'required' => true], ['key' => 'bemerkung', 'type' => 'text', 'label' => 'Bemerkung'], $this->measurement(), ['key' => 'foto', 'type' => 'photo', 'label' => 'Foto des Typenschilds']];
    }

    private function make(User $admin, string $name = 'Jahreswartung', array $extra = [])
    {
        return $this->api($admin, 'POST', '/api/v1/catalog/checklists', ['name' => $name, 'kind' => 'maintenance', 'device_type_id' => $this->type, 'items' => $this->items(), ...$extra]);
    }

    public function test_anlegen_prueft_messwerte_und_beginnt_mit_entwurf(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->make($admin)->assertCreated()->assertJsonPath('data.versions.0.status', 'draft')->assertJsonPath('data.versions.0.version', 1);
        $v = $this->api($admin, 'GET', '/api/v1/catalog/checklist-versions/'.$r->json('data.versions.0.id'))->assertOk();
        $this->assertSame(['sicht', 'bemerkung', 'druck', 'foto'], array_column($v->json('data.items'), 'key'));
        $this->assertSame([1, 2, 3, 4], array_column($v->json('data.items'), 'sort_order'));
        $this->assertEquals(5.5, $v->json('data.items.2.target_min'));
        $this->assertFalse($v->json('data.usable'));
        // Messwert: Einheit, Sollwert und Quelle sind Pflicht
        $bad = fn (array $over) => $this->make($admin, 'X'.uniqid(), ['items' => [$this->measurement($over)]])->assertUnprocessable();
        $bad(['unit' => null])->assertJsonValidationErrors(['items.0.unit']);
        $bad(['target_nominal' => null, 'target_min' => null, 'target_max' => null])->assertJsonValidationErrors(['items.0.target_nominal']);
        $bad(['source_text' => null])->assertJsonValidationErrors(['items.0.source_text']);
        $bad(['source_kind' => 'gefuehl'])->assertJsonValidationErrors(['items.0.source_text']);
        $bad(['target_min' => 7])->assertJsonValidationErrors(['items.0.target_min']);
        $bad(['target_nominal' => 9])->assertJsonValidationErrors(['items.0.target_max']);
        $bad(['key' => 'Druck!'])->assertJsonValidationErrors(['items.0.key']);
        $this->make($admin, 'Doppelt', ['items' => [['key' => 'a', 'type' => 'text', 'label' => 'A'], ['key' => 'a', 'type' => 'text', 'label' => 'B']]])->assertUnprocessable()->assertJsonValidationErrors(['items.1.key']);
        $this->make($admin, 'Typ', ['items' => [['key' => 'a', 'type' => 'zahl', 'label' => 'A']]])->assertUnprocessable()->assertJsonValidationErrors(['items.0.type']);
        // Doppelter Name je Gerätetyp, unbekannter Typ, Modell eines anderen Typs
        $this->make($admin)->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->make($admin, 'Neu', ['device_type_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors(['device_type_id']);
        $this->make($admin, 'Mit Modell', ['device_model_id' => $this->model])->assertCreated();
        // Messwertfelder bei anderen Typen werden verworfen
        $id = $this->make($admin, 'Verworfen', ['items' => [['key' => 'a', 'type' => 'text', 'label' => 'A', 'unit' => 'bar', 'target_nominal' => 3]]])->assertCreated()->json('data.versions.0.id');
        $this->assertNull($this->api($admin, 'GET', "/api/v1/catalog/checklist-versions/$id")->json('data.items.0.unit'));
    }

    public function test_liste_filter_und_mandantentrennung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->make($admin, 'Wartung')->assertCreated();
        $this->make($admin, 'Prüfung', ['kind' => 'inspection', 'device_model_id' => $this->model])->assertCreated();
        $names = fn (User $u, string $q = '') => array_column($this->api($u, 'GET', '/api/v1/catalog/checklists'.$q)->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Wartung', 'Prüfung'], $names($admin));
        $this->assertSame(['Prüfung'], $names($admin, '?kind=inspection'));
        $this->assertSame(['Prüfung'], $names($admin, "?device_model_id=$this->model"));
        $this->assertSame([], $names($this->user($this->b, SystemRole::TenantAdmin)));
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, true), 'GET', '/api/v1/catalog/checklists')->assertOk();
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, true), 'POST', '/api/v1/catalog/checklists', ['name' => 'x', 'kind' => 'other', 'device_type_id' => $this->type])->assertForbidden();
    }

    public function test_freigabe_macht_version_und_punkte_unveraenderlich(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $list = $this->make($admin)->json('data');
        $vid = $list['versions'][0]['id'];
        // Entwurf: Punkte ersetzen
        $this->api($admin, 'PUT', "/api/v1/catalog/checklist-versions/$vid/items", ['items' => [['key' => 'sicht', 'type' => 'yes_no', 'label' => 'Sicht', 'required' => true]]])->assertOk()->assertJsonCount(1, 'data.items');
        $this->api($admin, 'PUT', "/api/v1/catalog/checklist-versions/$vid/items", ['items' => [$this->measurement(['source_text' => ''])]])->assertUnprocessable();
        $this->assertCount(1, $this->api($admin, 'GET', "/api/v1/catalog/checklist-versions/$vid")->json('data.items'), 'fehlerhafte Eingabe ändert nichts');
        $this->api($admin, 'PATCH', "/api/v1/catalog/checklist-versions/$vid", ['notes' => 'Entwurf'])->assertOk();
        // Freigabe braucht Punkte; der Freigebende wird festgehalten
        $empty = $this->make($admin, 'Leer', ['items' => []])->json('data.versions.0.id');
        $this->api($admin, 'POST', "/api/v1/catalog/checklist-versions/$empty/approve")->assertUnprocessable()->assertJsonValidationErrors(['items']);
        $this->api($admin, 'POST', "/api/v1/catalog/checklist-versions/$vid/approve")->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.usable', true)->assertJsonPath('data.approved_by', $admin->name);
        // danach nichts mehr änderbar, auch nicht auf Modellebene
        $this->api($admin, 'PUT', "/api/v1/catalog/checklist-versions/$vid/items", ['items' => [['key' => 'x', 'type' => 'text', 'label' => 'x']]])->assertUnprocessable();
        $this->api($admin, 'PATCH', "/api/v1/catalog/checklist-versions/$vid", ['notes' => 'x'])->assertUnprocessable();
        $this->api($admin, 'DELETE', "/api/v1/catalog/checklist-versions/$vid")->assertUnprocessable();
        $this->api($admin, 'POST', "/api/v1/catalog/checklist-versions/$vid/approve")->assertUnprocessable();
        $this->actingAsSystem();
        try {
            ChecklistVersion::query()->findOrFail($vid)->update(['notes' => 'heimlich']);
            $this->fail('Freigegebene Version darf nicht änderbar sein');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
        try {
            ChecklistItem::query()->where('checklist_version_id', $vid)->firstOrFail()->update(['label' => 'heimlich']);
            $this->fail('Punkt einer freigegebenen Version darf nicht änderbar sein');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
        try {
            ChecklistItem::query()->create(['tenant_id' => $this->a->id, 'checklist_version_id' => $vid, 'sort_order' => 9, 'key' => 'neu', 'type' => 'text', 'label' => 'neu']);
            $this->fail('Neue Punkte in freigegebener Version nicht zulässig');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
    }

    public function test_neue_version_ableiten_zurueckziehen_und_loeschen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $list = $this->make($admin)->json('data');
        $v1 = $list['versions'][0]['id'];
        $this->api($admin, 'POST', "/api/v1/catalog/checklist-versions/$v1/approve")->assertOk();
        $r = $this->api($admin, 'POST', '/api/v1/catalog/checklists/'.$list['id'].'/versions')->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.status', 'draft');
        $this->assertSame(['sicht', 'bemerkung', 'druck', 'foto'], array_column($r->json('data.items'), 'key'), 'die neue Version übernimmt die Punkte');
        $v2 = $r->json('data.id');
        $this->api($admin, 'POST', '/api/v1/catalog/checklists/'.$list['id'].'/versions')->assertUnprocessable(); // höchstens ein Entwurf
        $this->api($admin, 'PUT', "/api/v1/catalog/checklist-versions/$v2/items", ['items' => [['key' => 'sicht', 'type' => 'yes_no', 'label' => 'Sicht neu']]])->assertOk();
        $this->assertSame('Sichtprüfung ohne Befund', $this->api($admin, 'GET', "/api/v1/catalog/checklist-versions/$v1")->json('data.items.0.label'), 'die erste Version bleibt unverändert');
        $this->api($admin, 'POST', "/api/v1/catalog/checklist-versions/$v2/approve")->assertOk();
        $this->api($admin, 'POST', "/api/v1/catalog/checklist-versions/$v1/withdraw")->assertOk()->assertJsonPath('data.usable', false);
        $this->api($admin, 'POST', "/api/v1/catalog/checklist-versions/$v1/withdraw")->assertUnprocessable();
        // Entwurf löschen; Checkliste ohne freigegebene Version löschen
        $v3 = $this->api($admin, 'POST', '/api/v1/catalog/checklists/'.$list['id'].'/versions')->assertCreated()->json('data.id');
        $this->api($admin, 'DELETE', "/api/v1/catalog/checklist-versions/$v3")->assertNoContent();
        $other = $this->make($admin, 'Wegwerf')->json('data.id');
        $this->api($admin, 'DELETE', "/api/v1/catalog/checklists/$other")->assertNoContent();
        $this->api($admin, 'GET', "/api/v1/catalog/checklists/$other")->assertNotFound();
        // Umbenennen
        $this->api($admin, 'PATCH', '/api/v1/catalog/checklists/'.$list['id'], ['name' => 'Jahreswartung neu'])->assertOk()->assertJsonPath('data.name', 'Jahreswartung neu');
        $this->api($admin, 'PATCH', '/api/v1/catalog/checklists/'.$list['id'], ['device_type_id' => $this->type])->assertUnprocessable();
    }

    public function test_fremder_mandant_und_lesende_ohne_zugriff_auf_aenderungen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $vid = $this->make($admin)->json('data.versions.0.id');
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'POST', "/api/v1/catalog/checklist-versions/$vid/approve")->assertNotFound();
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'POST', "/api/v1/catalog/checklist-versions/$vid/approve")->assertForbidden();
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'GET', "/api/v1/catalog/checklist-versions/$vid")->assertOk();
    }
}
