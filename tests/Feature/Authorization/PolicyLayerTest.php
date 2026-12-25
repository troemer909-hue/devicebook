<?php

namespace Tests\Feature\Authorization;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Enums\Visibility;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Support\TenantTestNote;
use Tests\Support\TenantTestNotePolicy;
use Tests\TestCase;

class PolicyLayerTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, TenantTestNote> */
    private array $note = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('tenant_test_notes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('tenant_id')->index();
            $t->uuid('organization_id')->index();
            $t->string('visibility');
        });
        Gate::policy(TenantTestNote::class, TenantTestNotePolicy::class);
        app(PermissionSync::class)->handle();

        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        foreach ([['a1', $this->a], ['a2', $this->a], ['b1', $this->b]] as [$n, $t]) {
            $this->org[$n] = Organization::factory()->create(['tenant_id' => $t->id, 'name' => $n]);
            foreach (Visibility::cases() as $v) {
                $this->note["$n-$v->value"] = TenantTestNote::create([
                    'tenant_id' => $t->id, 'organization_id' => $this->org[$n]->id, 'visibility' => $v,
                ]);
            }
        }
    }

    private function user(Tenant $t, SystemRole $role, ?array $orgs = null): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create([
            'tenant_id' => $t->id,
            'organization_scope' => $orgs === null ? OrganizationScope::All : OrganizationScope::Assigned,
        ]);
        foreach ($orgs ?? [] as $o) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->org[$o]->id]);
        }
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);

        return $u->fresh();
    }

    /** Meldet den Benutzer an und setzt den Kontext wie die Middleware. */
    private function actAs(User $u): void
    {
        Auth::login($u);
        $this->actingInTenant($u->tenant_id, $u->contextOrganizationIds());
    }

    public function test_benutzer_von_mandant_b_erreicht_objekte_von_mandant_a_nicht(): void
    {
        $b = $this->user($this->b, SystemRole::TenantAdmin);
        $this->actAs($b);
        $fremd = $this->note['a1-customer_visible'];
        $fremd = TenantTestNote::withoutGlobalScopes()->find($fremd->id); // nur im Test: Objekt laden
        $this->assertFalse($b->can('view', $fremd));
        $this->assertFalse($b->can('update', $fremd));
        $this->assertFalse($b->can('view', $this->org['a1']->fresh() ?? $this->org['a1']));
        $this->assertSame(0, TenantTestNote::query()->whereKey($fremd->id)->count());
    }

    public function test_servicemitarbeiter_sieht_nur_zugewiesene_kunden(): void
    {
        $tech = $this->user($this->a, SystemRole::Technician, ['a1']);
        $this->actAs($tech);

        $this->assertSame(['a1'], Organization::query()->pluck('name')->all());
        $this->assertTrue($tech->can('view', $this->org['a1']));
        $this->assertFalse($tech->can('view', $this->org['a2']));
        $ids = TenantTestNote::query()->pluck('organization_id')->unique()->all();
        $this->assertSame([$this->org['a1']->id], $ids);
        $this->assertTrue($tech->can('view', $this->note['a1-internal']));
        $this->assertFalse($tech->can('view', $this->note['a2-internal']));
    }

    public function test_kundenbenutzer_sieht_keine_internen_inhalte(): void
    {
        $kunde = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->actAs($kunde);

        $this->assertSame([Visibility::CustomerVisible], TenantTestNote::query()->get()->pluck('visibility')->unique()->all());
        $this->assertNull(TenantTestNote::query()->find($this->note['a1-internal']->id));
        $this->assertTrue($kunde->can('view', $this->note['a1-customer_visible']));
        $this->assertFalse($kunde->can('view', $this->note['a1-internal']), 'Policy blockt auch direkt geladene interne Objekte');
        $this->assertFalse($kunde->can('view', $this->note['a2-customer_visible']), 'anderer Kunde im selben Mandanten');
    }

    public function test_service_sieht_interne_und_kundeninhalte_aller_zugewiesenen_kunden(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->actAs($lead);
        $this->assertSame(4, TenantTestNote::query()->count());
    }

    public function test_ohne_benutzer_sind_interne_inhalte_nicht_sichtbar(): void
    {
        $this->actingInTenant($this->a);
        Auth::logout();
        $this->assertSame(2, TenantTestNote::query()->count());
    }

    public function test_systemkontext_sieht_alles(): void
    {
        $this->actingAsSystem();
        $this->assertSame(6, TenantTestNote::query()->count());
    }

    public function test_neue_inhalte_sind_standardmaessig_intern(): void
    {
        $this->actingAsSystem();
        $n = TenantTestNote::create(['tenant_id' => $this->a->id, 'organization_id' => $this->org['a1']->id]);
        $this->assertTrue($n->fresh()->isInternal());
    }

    public function test_fehlende_berechtigung_verweigert_trotz_passendem_mandanten(): void
    {
        $reader = $this->user($this->a, SystemRole::ReadOnly);
        $this->actAs($reader);
        $this->assertTrue($reader->can('view', $this->org['a1']));
        $this->assertFalse($reader->can('update', $this->org['a1']));
        $this->assertFalse($reader->can('viewAny', User::class));
    }

    public function test_benutzerverwaltung_nur_im_eigenen_kundenbereich(): void
    {
        $kundenAdmin = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $eigener = $this->user($this->a, SystemRole::Employee, ['a1']);
        $fremder = $this->user($this->a, SystemRole::Employee, ['a2']);
        $global = $this->user($this->a, SystemRole::Technician);
        $this->actAs($kundenAdmin);

        $this->assertTrue($kundenAdmin->can('update', $eigener));
        $this->assertFalse($kundenAdmin->can('update', $fremder));
        $this->assertFalse($kundenAdmin->can('update', $global));
        $this->assertTrue($kundenAdmin->can('view', $kundenAdmin));
    }

    public function test_plattformadministrator_hat_keinen_zugriff_auf_mandantendaten(): void
    {
        $this->actingAsSystem();
        $sys = User::factory()->platformAdmin()->create();
        $sys->roles()->attach(Role::query()->where('key', 'system_admin')->firstOrFail()->id);
        $sys = $sys->fresh();
        $this->assertFalse($sys->can('view', $this->org['a1']));
        $this->assertFalse($sys->can('viewAny', Organization::class));
    }
}
