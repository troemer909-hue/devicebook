<?php

namespace Tests\Feature\Catalog;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\SystemRole;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\FieldDefinition;
use App\Models\Manufacturer;
use App\Models\ModelDocument;
use App\Models\ModelRevision;
use App\Models\ModelVariant;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class ModelCatalogTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Organization $orgA;

    private string $globalModel;

    private string $globalTypeVersion;

    private string $manufacturer;

    private string $type;

    private string $typeVersion;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->orgA = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $gm = Manufacturer::query()->create(['tenant_id' => null, 'name' => 'Globalwerk']);
        $gt = DeviceType::query()->create(['tenant_id' => null, 'name' => 'Globaler Laser']);
        $gv = DeviceTypeVersion::query()->create(['tenant_id' => null, 'device_type_id' => $gt->id, 'version' => 1]);
        $gv->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->globalTypeVersion = $gv->id;
        $model = DeviceModel::query()->create(['tenant_id' => null, 'manufacturer_id' => $gm->id, 'device_type_id' => $gt->id, 'name' => 'ALVI Alpha']);
        $this->globalModel = $model->id;
        ModelVariant::query()->create(['tenant_id' => null, 'device_model_id' => $model->id, 'name' => 'Alpha Plus']);
        $rev = ModelRevision::query()->create(['tenant_id' => null, 'device_model_id' => $model->id, 'revision' => 1, 'device_type_version_id' => $gv->id, 'source' => 'Herstellerunterlage A']);
        ModelDocument::query()->create(['tenant_id' => null, 'model_revision_id' => $rev->id, 'kind' => 'manual', 'title' => 'Handbuch', 'reference' => 'Handbuch 2024']);
        $rev->forceFill(['status' => ReleaseStatus::Approved])->save();
        $om = Manufacturer::query()->create(['tenant_id' => $this->a->id, 'name' => 'Eigenwerk']);
        $ot = DeviceType::query()->create(['tenant_id' => $this->a->id, 'name' => 'Eigener Typ']);
        $ov = DeviceTypeVersion::query()->create(['tenant_id' => $this->a->id, 'device_type_id' => $ot->id, 'version' => 1]);
        FieldDefinition::query()->create(['tenant_id' => $this->a->id, 'device_type_version_id' => $ov->id, 'key' => 'power', 'type' => 'decimal', 'label' => 'Leistung', 'required' => true, 'rules' => ['min' => 0, 'max' => 100]]);
        $ov->forceFill(['status' => ReleaseStatus::Approved])->save();
        $this->manufacturer = $om->id;
        $this->type = $ot->id;
        $this->typeVersion = $ov->id;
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

    private function make(User $admin, string $name = 'M1', array $extra = [])
    {
        return $this->api($admin, 'POST', '/api/v1/catalog/models', ['name' => $name, 'manufacturer_id' => $this->manufacturer, 'device_type_id' => $this->type, ...$extra]);
    }

    public function test_modell_anlegen_beginnt_mit_entwurfsrevision(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->make($admin, 'Modell 1', ['article_number' => 'A-1'])->assertCreated();
        $this->assertSame([['revision' => 1, 'status' => 'draft']], array_map(fn ($x) => ['revision' => $x['revision'], 'status' => $x['status']], $r->json('data.revisions')));
        // Die Typversion wird mit der zuletzt freigegebenen vorbelegt
        $rev = $this->api($admin, 'GET', "/api/v1/catalog/model-revisions/{$r->json('data.revisions.0.id')}")->assertOk();
        $this->assertSame($this->typeVersion, $rev->json('data.device_type_version_id'));
        $this->make($admin, 'MODELL 1')->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->make($admin, 'Modell 1', ['manufacturer_id' => (string) Str::uuid()])->assertStatus(422)->assertJsonValidationErrors(['manufacturer_id']);
        $this->make($admin, 'X', ['device_type_id' => (string) Str::uuid()])->assertStatus(422)->assertJsonValidationErrors(['device_type_id']);
        $this->make($admin, 'X', ['brand_id' => (string) Str::uuid()])->assertStatus(422)->assertJsonValidationErrors(['brand_id']);
        $this->api($admin, 'POST', '/api/v1/catalog/models', [])->assertStatus(422);
        $id = $r->json('data.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/models/$id", ['name' => 'Modell Eins'])->assertOk()->assertJsonPath('data.name', 'Modell Eins');
        $this->api($admin, 'PATCH', "/api/v1/catalog/models/$id", ['device_type_id' => $this->type])->assertStatus(422); // Typ ändert man nicht
        $this->api($admin, 'DELETE', "/api/v1/catalog/models/$id")->assertNoContent();
        $this->api($admin, 'GET', "/api/v1/catalog/models/$id")->assertNotFound();
    }

    public function test_liste_filter_und_mandantentrennung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->make($admin, 'Eigenes Modell')->assertCreated();
        $names = fn (User $u, string $q = '') => array_column($this->api($u, 'GET', '/api/v1/catalog/models'.$q)->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['ALVI Alpha', 'Eigenes Modell'], $names($admin));
        $this->assertSame(['Eigenes Modell'], $names($admin, "?manufacturer_id=$this->manufacturer"));
        $this->assertSame(['ALVI Alpha'], $names($admin, '?q=alvi'));
        $this->assertSame(['ALVI Alpha'], $names($this->user($this->b, SystemRole::TenantAdmin)));
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, true), 'GET', '/api/v1/catalog/models')->assertOk();
    }

    public function test_varianten(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->make($admin)->json('data.id');
        $v = $this->api($admin, 'POST', "/api/v1/catalog/models/$id/variants", ['name' => 'Pro', 'article_number' => 'A-2'])->assertCreated()->json('data.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-variants/$v", ['name' => 'Pro Max'])->assertOk()->assertJsonPath('data.name', 'Pro Max');
        $this->assertSame(['Pro Max'], array_column($this->api($admin, 'GET', "/api/v1/catalog/models/$id")->json('data.variants'), 'name'));
        $this->api($admin, 'POST', "/api/v1/catalog/models/$id/variants", [])->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/model-variants/$v")->assertNoContent();
        $this->assertSame([], $this->api($admin, 'GET', "/api/v1/catalog/models/$id")->json('data.variants'));
    }

    public function test_revision_entwurf_geltungsbereich_technische_daten_und_dokumente(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $m = $this->make($admin)->json('data');
        $base = "/api/v1/catalog/model-revisions/{$m['revisions'][0]['id']}";
        $this->api($admin, 'PATCH', $base, ['valid_from' => '2024-01-01', 'valid_until' => '2025-12-31', 'serial_from' => 'A100', 'serial_to' => 'A999', 'scope_note' => 'Baujahre 2024/25', 'source' => 'Datenblatt 03/2024'])
            ->assertOk()->assertJsonPath('data.valid_until', '2025-12-31')->assertJsonPath('data.serial_to', 'A999');
        $this->api($admin, 'PATCH', $base, ['valid_until' => '2023-01-01'])->assertStatus(422)->assertJsonValidationErrors(['valid_until']);
        // Technische Daten werden gegen die Typversion geprüft; Pflichtwerte dürfen im Entwurf fehlen
        $this->api($admin, 'PATCH', $base, ['technical_data' => ['power' => 500]])->assertStatus(422)->assertJsonValidationErrors(['technical_data.power']);
        $this->api($admin, 'PATCH', $base, ['technical_data' => ['unbekannt' => 1]])->assertStatus(422);
        $this->api($admin, 'PATCH', $base, ['technical_data' => ['power' => '12.5']])->assertOk()->assertJsonPath('data.technical_data.power', 12.5);
        $this->api($admin, 'PATCH', $base, ['device_type_version_id' => $this->globalTypeVersion])->assertStatus(422)->assertJsonValidationErrors(['device_type_version_id']);
        // Dokumente (Metadaten)
        $d = $this->api($admin, 'POST', "$base/documents", ['kind' => 'manual', 'title' => 'Bedienungsanleitung', 'reference' => 'Handbuch 2024', 'language' => 'de', 'version_label' => 'Rev. 3'])->assertCreated()->json('data.id');
        $this->api($admin, 'POST', "$base/documents", ['kind' => 'sonstiges', 'title' => 'x'])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-documents/$d", ['title' => 'Bedienungsanleitung DE'])->assertOk();
        $this->assertSame(['Bedienungsanleitung DE'], array_column($this->api($admin, 'GET', $base)->json('data.documents'), 'title'));
        $this->api($admin, 'DELETE', "/api/v1/catalog/model-documents/$d")->assertNoContent();
    }

    public function test_freigabe_revision_bleibt_unveraendert_und_neue_revision_aendert_nichts(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $m = $this->make($admin)->json('data');
        $r1 = $m['revisions'][0]['id'];
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-revisions/$r1", ['technical_data' => ['power' => 10], 'source' => 'Quelle 1'])->assertOk();
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r1/documents", ['kind' => 'datasheet', 'title' => 'Datenblatt'])->assertCreated();
        $approved = $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r1/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame($admin->name, $approved->json('data.approved_by'));
        $this->assertNotNull($approved->json('data.approved_at'));

        $this->api($admin, 'PATCH', "/api/v1/catalog/model-revisions/$r1", ['source' => 'anders'])->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r1/documents", ['kind' => 'manual', 'title' => 'neu'])->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/model-documents/{$approved->json('data.documents.0.id')}")->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r1/approve")->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/model-revisions/$r1")->assertStatus(422);

        $this->api($admin, 'POST', "/api/v1/catalog/models/{$m['id']}/revisions")->assertCreated()->assertJsonPath('data.revision', 2)->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.technical_data.power', 10)->assertJsonPath('data.source', 'Quelle 1')->assertJsonCount(1, 'data.documents');
        $r2 = $this->api($admin, 'GET', "/api/v1/catalog/models/{$m['id']}")->json('data.revisions.1.id');
        $this->api($admin, 'POST', "/api/v1/catalog/models/{$m['id']}/revisions")->assertStatus(422); // Entwurf vorhanden
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-revisions/$r2", ['technical_data' => ['power' => 20], 'source' => 'Quelle 2'])->assertOk();
        $old = $this->api($admin, 'GET', "/api/v1/catalog/model-revisions/$r1")->assertJsonPath('data.status', 'approved');
        $this->assertSame([10, 'Quelle 1'], [$old->json('data.technical_data.power'), $old->json('data.source')]);
        $this->actingAsSystem();
        $this->expectException(\LogicException::class);
        ModelRevision::query()->findOrFail($r1)->update(['source' => 'direkt']);
    }

    public function test_freigabe_braucht_freigegebene_typversion_und_zurueckziehen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $t = $this->api($admin, 'POST', '/api/v1/catalog/device-types', ['name' => 'Neuer Typ'])->json('data');
        $r = $this->make($admin, 'M2', ['device_type_id' => $t['id']])->json('data.revisions.0.id');
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r/approve")->assertStatus(422)->assertJsonValidationErrors(['device_type_version_id']);
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-revisions/$r", ['technical_data' => ['x' => 1]])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-revisions/$r", ['device_type_version_id' => $t['versions'][0]['id']])->assertOk();
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r/approve")->assertStatus(422); // Typversion noch Entwurf
        $this->api($admin, 'POST', "/api/v1/catalog/device-type-versions/{$t['versions'][0]['id']}/approve")->assertOk();
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r/approve")->assertOk();
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r/withdraw")->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$r/approve")->assertStatus(422);
    }

    public function test_globale_modelle_sind_schreibgeschuetzt_und_kopierbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $g = $this->api($admin, 'GET', "/api/v1/catalog/models/$this->globalModel")->assertOk()->assertJsonPath('data.is_global', true)->json('data');
        $gr = $g['revisions'][0]['id'];
        $this->api($admin, 'PATCH', "/api/v1/catalog/models/$this->globalModel", ['name' => 'X'])->assertForbidden();
        $this->api($admin, 'DELETE', "/api/v1/catalog/models/$this->globalModel")->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/models/$this->globalModel/revisions")->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/models/$this->globalModel/variants", ['name' => 'X'])->assertForbidden();
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-revisions/$gr", ['source' => 'X'])->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/model-revisions/$gr/withdraw")->assertForbidden();

        $copy = $this->api($admin, 'POST', "/api/v1/catalog/models/$this->globalModel/copy")->assertCreated()->assertJsonPath('data.derived_from_id', $this->globalModel)->assertJsonPath('data.is_global', false);
        $this->assertSame(['Alpha Plus'], array_column($copy->json('data.variants'), 'name'));
        $rev = $this->api($admin, 'GET', "/api/v1/catalog/model-revisions/{$copy->json('data.revisions.0.id')}")->assertOk();
        $this->assertSame(['draft', 'Herstellerunterlage A', ['Handbuch']], [$rev->json('data.status'), $rev->json('data.source'), array_column($rev->json('data.documents'), 'title')]);
        $this->api($admin, 'PATCH', "/api/v1/catalog/model-revisions/{$rev->json('data.id')}", ['notes' => 'angepasst'])->assertOk();
        $this->assertSame([$copy->json('data.id')], array_column($this->api($admin, 'GET', '/api/v1/catalog/models')->json('data'), 'id'));
        $this->api($admin, 'POST', "/api/v1/catalog/models/$this->globalModel/copy")->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/catalog/models/{$copy->json('data.id')}/copy")->assertCreated()->assertJsonPath('data.name', 'ALVI Alpha (Kopie)');
    }

    public function test_fremder_mandant_und_lesende_rollen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $m = $this->make($admin, 'Geheim')->json('data');
        $b = $this->user($this->b, SystemRole::TenantAdmin);
        $this->api($b, 'GET', "/api/v1/catalog/models/{$m['id']}")->assertNotFound();
        $this->api($b, 'GET', "/api/v1/catalog/model-revisions/{$m['revisions'][0]['id']}")->assertNotFound();
        $this->api($b, 'POST', "/api/v1/catalog/model-revisions/{$m['revisions'][0]['id']}/approve")->assertNotFound();
        $this->api($b, 'POST', "/api/v1/catalog/models/{$m['id']}/copy")->assertNotFound();
        $ro = $this->user($this->a, SystemRole::ReadOnly);
        $this->api($ro, 'GET', "/api/v1/catalog/models/{$m['id']}")->assertOk();
        $this->api($ro, 'PATCH', "/api/v1/catalog/models/{$m['id']}", ['name' => 'x'])->assertForbidden();
        $this->api($ro, 'POST', "/api/v1/catalog/models/$this->globalModel/copy")->assertForbidden();
        $this->make($ro, 'x')->assertForbidden();
    }
}
