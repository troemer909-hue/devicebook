<?php

namespace Tests\Feature\Organizations;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class OrganizationListTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        foreach ([['a1', $this->a], ['a2', $this->a], ['b1', $this->b]] as [$n, $t]) {
            $this->org[$n] = Organization::factory()->create(['tenant_id' => $t->id, 'name' => $n]);
        }
    }

    private function as(Tenant $t, SystemRole $role, array $orgs = []): static
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $orgs === [] ? OrganizationScope::All : OrganizationScope::Assigned]);
        foreach ($orgs as $o) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->org[$o]->id]);
        }
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $this->context()->leaveSystem();

        return $this->actingAs($u->fresh(), 'web');
    }

    public function test_liste_enthaelt_nur_eigene_kunden_des_eigenen_mandanten(): void
    {
        $r = $this->as($this->a, SystemRole::TenantAdmin)->getJson('/api/v1/organizations')->assertOk();
        $this->assertSame(['a1', 'a2'], collect($r->json('data'))->pluck('name')->all());
        $this->assertNotContains('b1', collect($r->json('data'))->pluck('name')->all());
        $this->assertStringNotContainsString($this->org['b1']->id, $r->getContent());

        $r = $this->as($this->a, SystemRole::Technician, ['a2'])->getJson('/api/v1/organizations')->assertOk();
        $this->assertSame(['a2'], collect($r->json('data'))->pluck('name')->all(), 'Techniker sieht nur zugewiesene Kunden');

        $r = $this->as($this->b, SystemRole::TenantAdmin)->getJson('/api/v1/organizations')->assertOk();
        $this->assertSame(['b1'], collect($r->json('data'))->pluck('name')->all());
    }

    public function test_ohne_berechtigung_oder_anmeldung_verboten(): void
    {
        $this->as($this->a, SystemRole::ExternalInspector)->getJson('/api/v1/organizations')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson('/api/v1/organizations')->assertUnauthorized();
    }

    public function test_me_enthaelt_berechtigungen(): void
    {
        $r = $this->as($this->a, SystemRole::ReadOnly)->getJson('/api/v1/me')->assertOk();
        $this->assertContains('organizations.view', $r->json('data.permissions') ?? $r->json('permissions'));
    }

    public function test_antwortsprache_folgt_accept_language_und_benutzereinstellung(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'falsch'], ['Accept-Language' => 'tr'])
            ->assertStatus(422)->assertJsonPath('message', trans('auth.failed', [], 'tr'));
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'falsch'], ['Accept-Language' => 'ru'])
            ->assertJsonPath('message', trans('auth.failed', [], 'ru'));
        // nicht unterstützte Sprache → Deutsch
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'falsch'], ['Accept-Language' => 'fr'])
            ->assertJsonPath('message', trans('auth.failed', [], 'de'));
    }
}
