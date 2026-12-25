<?php

namespace Tests\Feature\Catalog;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\DeadlineRequirement;
use App\Models\DeadlineRuleVersion;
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
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class DeadlineRuleTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Organization $orgA;

    private string $type;

    private string $model;

    private string $globalReq;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->orgA = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $gt = DeviceType::query()->create(['tenant_id' => null, 'name' => 'Globaler Laser']);
        $req = DeadlineRequirement::query()->create(['tenant_id' => null, 'device_type_id' => $gt->id, 'kind' => 'maintenance', 'name' => 'Jahreswartung']);
        $v = DeadlineRuleVersion::query()->create(['tenant_id' => null, 'deadline_requirement_id' => $req->id, 'version' => 1, 'interval_type' => 'time', 'time_value' => 12, 'time_unit' => 'months', 'source_kind' => 'manufacturer', 'source_text' => 'Herstellerangabe Handbuch']);
        $v->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->globalReq = $req->id;
        $ot = DeviceType::query()->create(['tenant_id' => $this->a->id, 'name' => 'Eigener Typ']);
        $m = Manufacturer::query()->create(['tenant_id' => $this->a->id, 'name' => 'Eigenwerk']);
        $this->model = DeviceModel::query()->create(['tenant_id' => $this->a->id, 'manufacturer_id' => $m->id, 'device_type_id' => $ot->id, 'name' => 'Modell X'])->id;
        $this->type = $ot->id;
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

    private function rule(array $over = []): array
    {
        return ['interval_type' => 'time', 'time_value' => 12, 'time_unit' => 'months', 'source_kind' => 'standard', 'source_text' => 'Betriebsanleitung Kap. 7', ...$over];
    }

    private function make(User $admin, string $name = 'Wartung', array $rule = [], array $extra = [])
    {
        return $this->api($admin, 'POST', '/api/v1/catalog/deadline-requirements', ['name' => $name, 'kind' => 'maintenance', 'device_type_id' => $this->type, 'rule' => $this->rule($rule), ...$extra]);
    }

    public function test_anlegen_verlangt_quelle_und_beginnt_mit_entwurf(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->make($admin)->assertCreated();
        $this->assertSame([1, 'draft', 'time', 12, 'months', 'DE', 30, 'last_done'], [$r->json('data.versions.0.version'), $r->json('data.versions.0.status'), $r->json('data.versions.0.interval_type'), $r->json('data.versions.0.time_value'), $r->json('data.versions.0.time_unit'), $r->json('data.versions.0.country'), $r->json('data.versions.0.warn_days'), $r->json('data.versions.0.reference')]);
        // Ohne Quelle nicht speicherbar
        $this->make($admin, 'B', ['source_text' => null])->assertStatus(422)->assertJsonValidationErrors(['source_text']);
        $this->make($admin, 'B', ['source_text' => '   '])->assertStatus(422)->assertJsonValidationErrors(['source_text']);
        $this->make($admin, 'B', ['source_kind' => null])->assertStatus(422)->assertJsonValidationErrors(['source_text']);
        $this->make($admin, 'B', ['source_kind' => 'gerücht'])->assertStatus(422);
        $this->assertDatabaseMissing('deadline_requirements', ['name' => 'B']);
        // Weitere Pflichten und Referenzen
        $this->make($admin, 'wartung')->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->make($admin, 'C', [], ['kind' => 'sonstwas'])->assertStatus(422);
        $this->make($admin, 'C', [], ['device_type_id' => (string) Str::uuid()])->assertStatus(422)->assertJsonValidationErrors(['device_type_id']);
        $this->make($admin, 'C', [], ['device_model_id' => (string) Str::uuid()])->assertStatus(422)->assertJsonValidationErrors(['device_model_id']);
        $this->make($admin, 'C', ['country' => 'AT'])->assertStatus(422)->assertJsonValidationErrors(['country']);
        $this->api($admin, 'POST', '/api/v1/catalog/deadline-requirements', ['name' => 'D', 'kind' => 'maintenance', 'device_type_id' => $this->type])->assertStatus(422);
        $this->make($admin, 'Modellfrist', [], ['device_model_id' => $this->model])->assertCreated()->assertJsonPath('data.device_model_id', $this->model);
    }

    public function test_intervallarten_und_toleranz(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->make($admin, 'A', ['time_value' => null])->assertStatus(422)->assertJsonValidationErrors(['time_value']);
        $this->make($admin, 'B', ['interval_type' => 'counter', 'time_value' => null, 'time_unit' => null])->assertStatus(422)->assertJsonValidationErrors(['counter_interval']);
        $c = $this->make($admin, 'C', ['interval_type' => 'counter', 'time_value' => 12, 'counter_field_key' => 'betriebsstunden', 'counter_interval' => 500, 'warn_counter' => 50])->assertCreated();
        $this->assertNull($c->json('data.versions.0.time_value')); // für zählerbasierte Regeln ohne Zeitangabe
        $this->assertSame(500, $c->json('data.versions.0.counter_interval'));
        $this->make($admin, 'D', ['interval_type' => 'counter', 'time_value' => null, 'counter_field_key' => 'h', 'counter_interval' => 5, 'reference' => 'fixed_grid'])->assertStatus(422)->assertJsonValidationErrors(['reference']);
        $this->make($admin, 'E', ['interval_type' => 'whichever_first', 'counter_field_key' => 'zyklen', 'counter_interval' => 1000])->assertCreated()->assertJsonPath('data.versions.0.interval_type', 'whichever_first');
        $this->make($admin, 'F', ['interval_type' => 'whichever_first'])->assertStatus(422)->assertJsonValidationErrors(['counter_interval']);
        // Toleranz nur mit Einheit und Quelle
        $this->make($admin, 'G', ['tolerance_value' => 14])->assertStatus(422)->assertJsonValidationErrors(['tolerance_unit', 'tolerance_source']);
        $this->make($admin, 'H', ['tolerance_value' => 14, 'tolerance_unit' => 'days', 'tolerance_source' => 'Vertrag 4.2'])->assertCreated()->assertJsonPath('data.versions.0.tolerance_value', 14);
        $this->make($admin, 'I', ['reference' => 'commissioning', 'warn_days' => 60])->assertCreated()->assertJsonPath('data.versions.0.warn_days', 60);
    }

    public function test_liste_filter_und_mandantentrennung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->make($admin, 'Eigene Prüfung', [], ['kind' => 'inspection'])->assertCreated();
        $names = fn (User $u, string $q = '') => array_column($this->api($u, 'GET', '/api/v1/catalog/deadline-requirements'.$q)->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Jahreswartung', 'Eigene Prüfung'], $names($admin));
        $this->assertSame(['Eigene Prüfung'], $names($admin, "?device_type_id=$this->type"));
        $this->assertSame(['Eigene Prüfung'], $names($admin, '?kind=inspection'));
        $this->assertSame(['Jahreswartung'], $names($this->user($this->b, SystemRole::TenantAdmin)));
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, true), 'GET', '/api/v1/catalog/deadline-requirements')->assertOk();
    }

    public function test_entwurf_aendern_freigeben_und_unveraenderlichkeit(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $req = $this->make($admin)->json('data');
        $v1 = $req['versions'][0]['id'];
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-rules/$v1", ['time_value' => 24, 'warn_days' => 45])->assertOk()->assertJsonPath('data.time_value', 24)->assertJsonPath('data.warn_days', 45);
        // Die Quelle lässt sich nicht entfernen
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-rules/$v1", ['source_text' => ''])->assertStatus(422)->assertJsonValidationErrors(['source_text']);
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-rules/$v1", ['source_text' => null])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-rules/$v1", ['interval_type' => 'bogus'])->assertStatus(422);
        $this->assertSame(24, $this->api($admin, 'GET', "/api/v1/catalog/deadline-rules/$v1")->json('data.time_value'));

        $ok = $this->api($admin, 'POST', "/api/v1/catalog/deadline-rules/$v1/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame($admin->name, $ok->json('data.approved_by'));
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-rules/$v1", ['time_value' => 6])->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/deadline-rules/$v1")->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-rules/$v1/approve")->assertStatus(422);

        // Neue Version als Entwurf mit übernommenen Werten; die freigegebene bleibt unverändert
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-requirements/{$req['id']}/versions")->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.status', 'draft')->assertJsonPath('data.time_value', 24)->assertJsonPath('data.source_text', 'Betriebsanleitung Kap. 7');
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-requirements/{$req['id']}/versions")->assertStatus(422); // Entwurf vorhanden
        $v2 = $this->api($admin, 'GET', "/api/v1/catalog/deadline-requirements/{$req['id']}")->json('data.versions.1.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-rules/$v2", ['time_value' => 6, 'time_unit' => 'months'])->assertOk();
        $this->assertSame(24, $this->api($admin, 'GET', "/api/v1/catalog/deadline-rules/$v1")->json('data.time_value'));
        $this->api($admin, 'DELETE', "/api/v1/catalog/deadline-rules/$v2")->assertNoContent();

        $this->api($admin, 'POST', "/api/v1/catalog/deadline-rules/$v1/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-rules/$v1/withdraw")->assertStatus(422);

        $this->actingAsSystem();
        $this->expectException(\LogicException::class);
        DeadlineRuleVersion::query()->findOrFail($v1)->update(['time_value' => 1]);
    }

    public function test_ohne_quelle_auch_direkt_nicht_freigabefaehig(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->actingAsSystem();
        $req = DeadlineRequirement::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $this->type, 'kind' => 'other', 'name' => 'Roh']);
        $v = DeadlineRuleVersion::query()->create(['tenant_id' => $this->a->id, 'deadline_requirement_id' => $req->id, 'version' => 1, 'interval_type' => 'time', 'time_value' => 1, 'time_unit' => 'days', 'source_kind' => 'internal', 'source_text' => '']);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-rules/{$v->id}/approve")->assertStatus(422)->assertJsonValidationErrors(['source_text']);
    }

    public function test_loeschen_und_umbenennen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->make($admin)->json('data.id');
        $this->make($admin, 'Zweite')->assertCreated();
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-requirements/$id", ['name' => 'zweite'])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-requirements/$id", ['kind' => 'inspection'])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-requirements/$id", ['name' => 'Umbenannt'])->assertOk()->assertJsonPath('data.name', 'Umbenannt');
        $this->api($admin, 'DELETE', "/api/v1/catalog/deadline-requirements/$id")->assertNoContent();
        $this->api($admin, 'GET', "/api/v1/catalog/deadline-requirements/$id")->assertNotFound();
    }

    public function test_globale_regeln_sind_schreibgeschuetzt_und_kopierbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $g = $this->api($admin, 'GET', "/api/v1/catalog/deadline-requirements/$this->globalReq")->assertOk()->assertJsonPath('data.is_global', true)->json('data');
        $gv = $g['versions'][0]['id'];
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-requirements/$this->globalReq", ['name' => 'X'])->assertForbidden();
        $this->api($admin, 'DELETE', "/api/v1/catalog/deadline-requirements/$this->globalReq")->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-requirements/$this->globalReq/versions")->assertForbidden();
        $this->api($admin, 'PATCH', "/api/v1/catalog/deadline-rules/$gv", ['time_value' => 1])->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-rules/$gv/withdraw")->assertForbidden();

        $copy = $this->api($admin, 'POST', "/api/v1/catalog/deadline-requirements/$this->globalReq/copy")->assertCreated()->assertJsonPath('data.derived_from_id', $this->globalReq)->assertJsonPath('data.is_global', false);
        $this->assertSame(['draft', 'Herstellerangabe Handbuch', 12], [$copy->json('data.versions.0.status'), $copy->json('data.versions.0.source_text'), $copy->json('data.versions.0.time_value')]);
        $this->assertSame([$copy->json('data.id')], array_column($this->api($admin, 'GET', '/api/v1/catalog/deadline-requirements')->json('data'), 'id'));
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-requirements/$this->globalReq/copy")->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/deadline-requirements/{$copy->json('data.id')}/copy")->assertCreated()->assertJsonPath('data.name', 'Jahreswartung (Kopie)');
    }

    public function test_fremder_mandant_und_lesende_rollen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $req = $this->make($admin, 'Geheim')->json('data');
        $b = $this->user($this->b, SystemRole::TenantAdmin);
        $this->api($b, 'GET', "/api/v1/catalog/deadline-requirements/{$req['id']}")->assertNotFound();
        $this->api($b, 'GET', "/api/v1/catalog/deadline-rules/{$req['versions'][0]['id']}")->assertNotFound();
        $this->api($b, 'POST', "/api/v1/catalog/deadline-rules/{$req['versions'][0]['id']}/approve")->assertNotFound();
        $this->make($b, 'Fremd', [], ['device_type_id' => $this->type])->assertStatus(422); // Typ eines anderen Mandanten
        $ro = $this->user($this->a, SystemRole::ReadOnly);
        $this->api($ro, 'GET', "/api/v1/catalog/deadline-requirements/{$req['id']}")->assertOk();
        $this->api($ro, 'POST', "/api/v1/catalog/deadline-rules/{$req['versions'][0]['id']}/approve")->assertForbidden();
        $this->make($ro, 'x')->assertForbidden();
    }
}
