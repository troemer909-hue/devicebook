<?php

namespace Tests\Feature\Catalog;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldGroup;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class DeviceTypeTest extends TestCase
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

    public function test_liste_zeigt_globale_und_eigene_typen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Server'])->assertCreated();
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $this->api($other, 'POST', '/api/v1/catalog/device-types', ['name' => 'Feuerlöscher'])->assertCreated();
        $names = fn (User $u) => array_column($this->api($u, 'GET', '/api/v1/catalog/device-types')->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Globaler Laser', 'Server'], $names($admin));
        $this->assertEqualsCanonicalizing(['Globaler Laser', 'Feuerlöscher'], $names($other));
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, true), 'GET', '/api/v1/catalog/device-types')->assertOk();
    }

    public function test_typ_anlegen_beginnt_mit_entwurf(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $cat = $this->api($admin, 'POST', '/api/v1/catalog/categories', ['name' => 'IT'])->json('data.id');
        $r = $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Server', 'category_id' => $cat, 'description' => 'Rack'])->assertCreated();
        $this->assertSame([1], array_column($r->json('data.versions'), 'version'));
        $this->assertSame('draft', $r->json('data.versions.0.status'));
        $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'server'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'X', 'category_id' => (string) Str::uuid()])->assertStatus(422);
        $id = $r->json('data.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/device-types/$id", ['name' => 'Rackserver'])->assertOk()->assertJsonPath('data.name', 'Rackserver');
        $this->api($admin, 'DELETE', "/api/v1/catalog/device-types/$id")->assertNoContent();
        $this->api($admin, 'GET', "/api/v1/catalog/device-types/$id")->assertNotFound();
    }

    public function test_freigegebene_version_ist_unveraenderlich(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $type = $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Server'])->json('data');
        $v1 = $type['versions'][0]['id'];
        $g = $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/groups", ['name' => 'Hardware'])->assertCreated()->json('data.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/device-type-versions/$v1", ['source' => 'Datenblatt 2026'])->assertOk()->assertJsonPath('data.source', 'Datenblatt 2026');

        $approved = $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame($admin->name, $approved->json('data.approved_by'));
        $this->assertNotNull($approved->json('data.approved_at'));

        // Nach der Freigabe: weder Version noch Gruppen änderbar, auch nicht löschbar
        $this->api($admin, 'PATCH', "/api/v1/catalog/device-type-versions/$v1", ['source' => 'anders'])->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/groups", ['name' => 'Neu'])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/field-groups/$g", ['name' => 'Anders'])->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/field-groups/$g")->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/device-type-versions/$v1")->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/approve")->assertStatus(422);
        // Auch direkt am Modell
        $this->actingAsSystem();
        $model = DeviceTypeVersion::query()->findOrFail($v1);
        $this->expectException(\LogicException::class);
        $model->update(['source' => 'direkt']);
    }

    public function test_neue_version_ist_ein_entwurf_mit_uebernommenen_gruppen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $type = $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Server'])->json('data');
        $v1 = $type['versions'][0]['id'];
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/groups", ['name' => 'Hardware'])->assertCreated();
        $this->api($admin, 'POST', "/api/v1/catalog/device-types/{$type['id']}/versions")->assertStatus(422); // Entwurf vorhanden
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/approve")->assertOk();

        $v2 = $this->api($admin, 'POST', "/api/v1/catalog/device-types/{$type['id']}/versions")->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 2);
        $this->assertSame(['Hardware'], array_column($v2->json('data.groups'), 'name'));
        $this->api($admin, 'POST', "/api/v1/catalog/device-types/{$type['id']}/versions")->assertStatus(422);
        // Die Quelle der alten Version bleibt unberührt; der Entwurf ist änderbar
        $this->api($admin, 'PATCH', "/api/v1/catalog/device-type-versions/{$v2->json('data.id')}", ['source' => 'neu'])->assertOk();
        $this->api($admin, 'GET', "/api/v1/catalog/device-type-versions/$v1")->assertJsonPath('data.source', null);
        // Entwurf löschen, danach ist wieder eine Ableitung möglich und die Nummer wird nicht wiederverwendet
        $this->api($admin, 'DELETE', "/api/v1/catalog/device-type-versions/{$v2->json('data.id')}")->assertNoContent();
        $this->api($admin, 'POST', "/api/v1/catalog/device-types/{$type['id']}/versions")->assertCreated()->assertJsonPath('data.version', 3);
    }

    public function test_zurueckziehen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $v1 = $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Server'])->json('data.versions.0.id');
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/approve")->assertOk();
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/withdraw")->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$v1/approve")->assertStatus(422);
    }

    public function test_globale_typen_und_versionen_sind_fuer_mandanten_schreibgeschuetzt_und_kopierbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $global = $this->api($admin, 'GET', "/api/v1/catalog/device-types/$this->globalType")->assertOk()->assertJsonPath('data.is_global', true)->json('data');
        $gv = $global['versions'][0]['id'];
        $this->api($admin, 'PATCH', "/api/v1/catalog/device-types/$this->globalType", ['name' => 'X'])->assertForbidden();
        $this->api($admin, 'DELETE', "/api/v1/catalog/device-types/$this->globalType")->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/device-types/$this->globalType/versions")->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$gv/withdraw")->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/$gv/groups", ['name' => 'X'])->assertForbidden();

        $copy = $this->api($admin, 'POST', "/api/v1/catalog/device-types/$this->globalType/copy")->assertCreated()->assertJsonPath('data.derived_from_id', $this->globalType);
        $cv = $copy->json('data.versions');
        $this->assertCount(1, $cv);
        $this->assertSame('draft', $cv[0]['status']);
        $this->assertSame('Herstellerdatenblatt', $cv[0]['source']);
        $detail = $this->api($admin, 'GET', "/api/v1/catalog/device-type-versions/{$cv[0]['id']}")->json('data');
        $this->assertSame(['Technische Daten'], array_column($detail['groups'], 'name'));
        $this->assertFalse($detail['is_global']);
        $this->api($admin, 'PATCH', "/api/v1/catalog/device-type-versions/{$cv[0]['id']}", ['notes' => 'angepasst'])->assertOk();
        $this->assertSame([$copy->json('data.id')], array_column($this->api($admin, 'GET', '/api/v1/catalog/device-types')->json('data'), 'id'));
        $this->api($admin, 'POST', "/api/v1/catalog/device-types/$this->globalType/copy")->assertStatus(422);
    }

    public function test_nur_pflegende_rollen_aendern(): void
    {
        $ro = $this->user($this->a, SystemRole::ReadOnly);
        $this->api($ro, 'GET', '/api/v1/catalog/device-types')->assertOk();
        $this->api($ro, 'POST', '/api/v1/catalog/device-types', ['name' => 'X'])->assertForbidden();
        $this->api($ro, 'POST', "/api/v1/catalog/device-types/$this->globalType/copy")->assertForbidden();
    }

    public function test_fremder_mandant_erreicht_typen_und_versionen_nicht(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $type = $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Geheimtyp'])->json('data');
        $b = $this->user($this->b, SystemRole::TenantAdmin);
        $v = $type['versions'][0]['id'];
        $this->api($b, 'GET', "/api/v1/catalog/device-types/{$type['id']}")->assertNotFound();
        $this->api($b, 'GET', "/api/v1/catalog/device-type-versions/$v")->assertNotFound();
        $this->api($b, 'POST', "/api/v1/catalog/device-type-versions/$v/approve")->assertNotFound();
        $this->api($b, 'POST', "/api/v1/catalog/device-types/{$type['id']}/copy")->assertNotFound();
    }
}
