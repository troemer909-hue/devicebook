<?php

namespace Tests\Feature\Catalog;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Brand;
use App\Models\DeviceCategory;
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

class CatalogTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Organization $orgA;

    private string $globalManufacturer;

    private string $globalBrand;

    private string $globalCategory;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->orgA = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $m = Manufacturer::query()->create(['tenant_id' => null, 'name' => 'Globalwerk']);
        $this->globalManufacturer = $m->id;
        $this->globalBrand = Brand::query()->create(['tenant_id' => null, 'manufacturer_id' => $m->id, 'name' => 'Globalmarke'])->id;
        $this->globalCategory = DeviceCategory::query()->create(['tenant_id' => null, 'name' => 'Allgemein'])->id;
        Manufacturer::query()->create(['tenant_id' => $this->b->id, 'name' => 'Fremdwerk B']);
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

    public function test_liste_zeigt_globale_und_eigene_eintraege_aber_keine_fremden(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'POST', '/api/v1/catalog/manufacturers', ['name' => 'Eigenwerk'])->assertCreated();
        $names = fn (User $u) => array_column($this->api($u, 'GET', '/api/v1/catalog/manufacturers')->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Globalwerk', 'Eigenwerk'], $names($admin));
        $this->assertEqualsCanonicalizing(['Globalwerk', 'Fremdwerk B'], $names($this->user($this->b, SystemRole::ReadOnly)));
        $this->assertNotContains('Eigenwerk', $names($this->user($this->b, SystemRole::TenantAdmin)));
        // Kundenbenutzer lesen den Katalog, ändern ihn aber nicht
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, true);
        $this->assertContains('Eigenwerk', $names($customer));
        $this->api($customer, 'POST', '/api/v1/catalog/manufacturers', ['name' => 'X'])->assertForbidden();
    }

    public function test_eintraege_anlegen_aendern_loeschen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $m = $this->api($admin, 'POST', '/api/v1/catalog/manufacturers', ['name' => 'Eigenwerk', 'country' => 'DE', 'website' => 'https://example.test'])->assertCreated()->assertJsonPath('data.is_global', false);
        $mid = $m->json('data.id');
        $this->api($admin, 'POST', '/api/v1/catalog/manufacturers', ['name' => 'EIGENWERK'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->api($admin, 'POST', '/api/v1/catalog/manufacturers', [])->assertStatus(422);
        $this->api($admin, 'POST', '/api/v1/catalog/manufacturers', ['name' => 'Y', 'website' => 'kein-link'])->assertStatus(422);

        $brand = $this->api($admin, 'POST', '/api/v1/catalog/brands', ['name' => 'Eigenmarke', 'manufacturer_id' => $mid])->assertCreated()->json('data.id');
        // Marke an einem globalen Hersteller ist erlaubt; unbekannter oder fremder Hersteller nicht
        $this->api($admin, 'POST', '/api/v1/catalog/brands', ['name' => 'Zusatz', 'manufacturer_id' => $this->globalManufacturer])->assertCreated();
        $this->api($admin, 'POST', '/api/v1/catalog/brands', ['name' => 'Nope', 'manufacturer_id' => (string) Str::uuid()])->assertStatus(422);
        $this->api($admin, 'GET', "/api/v1/catalog/brands?manufacturer_id=$mid")->assertJsonCount(1, 'data');

        // Hersteller mit Marken ist nicht löschbar
        $this->api($admin, 'DELETE', "/api/v1/catalog/manufacturers/$mid")->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/brands/$brand")->assertNoContent();
        $this->api($admin, 'PATCH', "/api/v1/catalog/manufacturers/$mid", ['name' => 'Neuwerk'])->assertOk()->assertJsonPath('data.name', 'Neuwerk');
        $this->api($admin, 'PATCH', "/api/v1/catalog/brands/$this->globalBrand", ['manufacturer_id' => $mid])->assertStatus(422); // Hersteller einer Marke ändert man nicht
        $this->api($admin, 'DELETE', "/api/v1/catalog/manufacturers/$mid")->assertNoContent();

        // Kategorien: Hierarchie ohne Zyklen
        $p = $this->api($admin, 'POST', '/api/v1/catalog/categories', ['name' => 'Medizintechnik'])->assertCreated()->json('data.id');
        $c = $this->api($admin, 'POST', '/api/v1/catalog/categories', ['name' => 'Röntgen', 'parent_id' => $p])->assertCreated()->json('data.id');
        $this->api($admin, 'PATCH', "/api/v1/catalog/categories/$p", ['parent_id' => $c])->assertStatus(422)->assertJsonValidationErrors(['parent_id']);
        $this->api($admin, 'DELETE', "/api/v1/catalog/categories/$p")->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/catalog/categories/$c")->assertNoContent();
        $this->api($admin, 'DELETE', "/api/v1/catalog/categories/$p")->assertNoContent();
        $this->assertSame('de', $this->api($admin, 'GET', "/api/v1/catalog/categories/$this->globalCategory")->json('data.content_language'));
    }

    public function test_globale_eintraege_sind_fuer_mandanten_unveraenderbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        foreach (['manufacturers' => $this->globalManufacturer, 'brands' => $this->globalBrand, 'categories' => $this->globalCategory] as $path => $id) {
            $this->api($admin, 'GET', "/api/v1/catalog/$path/$id")->assertOk()->assertJsonPath('data.is_global', true)->assertJsonPath('data.editable', false);
            $this->api($admin, 'PATCH', "/api/v1/catalog/$path/$id", ['name' => 'Gekapert'])->assertForbidden();
            $this->api($admin, 'DELETE', "/api/v1/catalog/$path/$id")->assertForbidden();
        }
        $this->actingAsSystem();
        $this->assertSame('Globalwerk', Manufacturer::query()->findOrFail($this->globalManufacturer)->name);
    }

    public function test_kopie_ableiten_ersetzt_das_original_in_der_eigenen_sicht(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $copy = $this->api($admin, 'POST', "/api/v1/catalog/manufacturers/$this->globalManufacturer/copy")->assertCreated()
            ->assertJsonPath('data.is_global', false)->assertJsonPath('data.derived_from_id', $this->globalManufacturer)->json('data.id');
        // Marken des Originals wurden mitkopiert
        $brands = $this->api($admin, 'GET', "/api/v1/catalog/brands?manufacturer_id=$copy")->json('data');
        $this->assertSame(['Globalmarke'], array_column($brands, 'name'));
        // Original verschwindet aus der Liste dieses Mandanten, bleibt aber für andere sichtbar
        $list = $this->api($admin, 'GET', '/api/v1/catalog/manufacturers')->json('data');
        $this->assertSame([$copy], array_column($list, 'id'));
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $this->assertContains($this->globalManufacturer, array_column($this->api($other, 'GET', '/api/v1/catalog/manufacturers')->json('data'), 'id'));
        // Die Kopie ist änderbar, eine zweite Kopie nicht möglich
        $this->api($admin, 'PATCH', "/api/v1/catalog/manufacturers/$copy", ['name' => 'Globalwerk Süd'])->assertOk();
        $this->api($admin, 'POST', "/api/v1/catalog/manufacturers/$this->globalManufacturer/copy")->assertStatus(422);
        // Kopieren darf nur, wer pflegen darf
        $this->api($this->user($this->a, SystemRole::ReadOnly), 'POST', "/api/v1/catalog/categories/$this->globalCategory/copy")->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/catalog/categories/$this->globalCategory/copy")->assertCreated();
        // Kopie eines eigenen Eintrags erhält einen eindeutigen Namen
        $this->assertSame('Globalwerk Süd (Kopie)', $this->api($admin, 'POST', "/api/v1/catalog/manufacturers/$copy/copy")->assertCreated()->json('data.name'));
        $this->assertSame('Globalwerk Süd (Kopie) 2', $this->api($admin, 'POST', "/api/v1/catalog/manufacturers/$copy/copy")->json('data.name'));
    }

    public function test_fremder_mandant_erreicht_eigene_eintraege_nicht(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->api($admin, 'POST', '/api/v1/catalog/manufacturers', ['name' => 'Geheimwerk'])->json('data.id');
        $b = $this->user($this->b, SystemRole::TenantAdmin);
        $this->api($b, 'GET', "/api/v1/catalog/manufacturers/$id")->assertNotFound();
        $this->api($b, 'PATCH', "/api/v1/catalog/manufacturers/$id", ['name' => 'X'])->assertNotFound();
        $this->api($b, 'DELETE', "/api/v1/catalog/manufacturers/$id")->assertNotFound();
        $this->api($b, 'POST', "/api/v1/catalog/manufacturers/$id/copy")->assertNotFound();
        // gleicher Name in einem anderen Mandanten ist erlaubt
        $this->api($b, 'POST', '/api/v1/catalog/manufacturers', ['name' => 'Geheimwerk'])->assertCreated();
    }
}
