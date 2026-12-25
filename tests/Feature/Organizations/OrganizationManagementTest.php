<?php

namespace Tests\Feature\Organizations;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OperatingMode;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class OrganizationManagementTest extends TestCase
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
            $this->org[$n] = Organization::factory()->create(['tenant_id' => $t->id, 'name' => "Kunde $n"]);
        }
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    /** @param  string[]  $orgs */
    private function user(Tenant $t, SystemRole $role, array $orgs = [], ?OrganizationScope $scope = null): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $scope ?? ($orgs === [] ? OrganizationScope::All : OrganizationScope::Assigned)]);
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
        $user->forgetPermissionCache();

        return $this->actingAs($user, 'web')->json($method, $uri, $data);
    }

    public function test_kunde_anlegen_aendern_loeschen_im_eigenen_mandanten(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->api($admin, 'POST', '/api/v1/organizations', ['name' => 'Neue Praxis', 'default_locale' => 'ru'])->assertCreated()->assertJsonPath('data.type', 'customer')->json('data.id');

        $this->actingAsSystem();
        $this->assertSame($this->a->id, Organization::query()->findOrFail($id)->tenant_id, 'gehört zum Mandanten des Anlegenden');
        $this->context()->leaveSystem();

        $this->api($admin, 'PATCH', "/api/v1/organizations/$id", ['name' => 'Neue Praxis Nord'])->assertOk()->assertJsonPath('data.name', 'Neue Praxis Nord');
        $this->api($admin, 'GET', "/api/v1/organizations/$id")->assertOk()->assertJsonPath('data.effective_locale', 'ru');
        $this->api($admin, 'POST', '/api/v1/organizations', [])->assertStatus(422)->assertJsonValidationErrors(['name']);

        $this->api($admin, 'DELETE', "/api/v1/organizations/$id")->assertNoContent();
        $this->api($admin, 'GET', "/api/v1/organizations/$id")->assertNotFound();
        $this->assertCount(2, $this->api($admin, 'GET', '/api/v1/organizations')->json('data'));

        // protokolliert
        $events = $this->api($admin, 'GET', '/api/v1/audit-events?subject_id='.$id)->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['model.created', 'model.updated', 'model.deleted'], array_column($events, 'event'));
    }

    public function test_nur_wer_verwalten_darf_legt_kunden_an(): void
    {
        foreach ([SystemRole::CustomerAdmin, SystemRole::Employee, SystemRole::Technician, SystemRole::ReadOnly] as $role) {
            $u = $this->user($this->a, $role, ['a1']);
            $this->api($u, 'POST', '/api/v1/organizations', ['name' => 'X'])->assertForbidden();
            $this->api($u, 'PATCH', "/api/v1/organizations/{$this->org['a1']->id}", ['name' => 'X'])->assertForbidden();
            $this->api($u, 'DELETE', "/api/v1/organizations/{$this->org['a1']->id}")->assertForbidden();
        }
    }

    public function test_kunden_anderer_mandanten_sind_unerreichbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $foreign = $this->org['b1']->id;
        $this->api($admin, 'GET', "/api/v1/organizations/$foreign")->assertNotFound();
        $this->api($admin, 'PATCH', "/api/v1/organizations/$foreign", ['name' => 'Übernommen'])->assertNotFound();
        $this->api($admin, 'DELETE', "/api/v1/organizations/$foreign")->assertNotFound();
        $this->actingAsSystem();
        $this->assertSame('Kunde b1', Organization::query()->findOrFail($foreign)->name);
    }

    public function test_mitarbeiter_ohne_zuweisung_sieht_den_kunden_nicht(): void
    {
        $unassigned = $this->user($this->a, SystemRole::Employee, [], OrganizationScope::Assigned);
        $this->assertSame([], $this->api($unassigned, 'GET', '/api/v1/organizations')->assertOk()->json('data'));
        $this->api($unassigned, 'GET', "/api/v1/organizations/{$this->org['a1']->id}")->assertNotFound();

        $assigned = $this->user($this->a, SystemRole::Employee, ['a1']);
        $this->assertSame(['Kunde a1'], array_column($this->api($assigned, 'GET', '/api/v1/organizations')->json('data'), 'name'));
        $this->api($assigned, 'GET', "/api/v1/organizations/{$this->org['a1']->id}")->assertOk();
        $this->api($assigned, 'GET', "/api/v1/organizations/{$this->org['a2']->id}")->assertNotFound();

        // Zuweisung wirkt sofort nach dem Entziehen
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'PUT', "/api/v1/users/{$assigned->id}/organizations", ['scope' => 'assigned', 'organization_ids' => []])->assertOk();
        $this->assertSame([], $this->api($assigned->fresh(), 'GET', '/api/v1/organizations')->json('data'));
    }

    public function test_kundenadministrator_wird_angelegt_und_eingeladen(): void
    {
        Notification::fake();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->api($admin, 'POST', "/api/v1/organizations/{$this->org['a1']->id}/admins", ['name' => 'Karla Kunde', 'email' => 'karla@kunde.example.test', 'locale' => 'tr'])->assertCreated();
        $this->assertSame('invited', $r->json('data.status') ?? 'invited');

        $this->actingInTenant($this->a);
        $karla = User::query()->where('email', 'karla@kunde.example.test')->sole();
        $this->assertSame('assigned', $karla->organization_scope->value);
        $this->assertSame([$this->org['a1']->id], $karla->assignedOrganizationIds());
        $this->assertSame(['customer_admin'], $karla->roles()->pluck('key')->all());
        $this->assertSame('tr', $karla->locale->value);
        Notification::assertSentTo($karla, InvitationNotification::class, fn ($n) => $n->locale === 'tr');

        // nur dieser Kunde, nicht die anderen
        $this->context()->clear();
        $this->assertSame(['Kunde a1'], array_column($this->api($karla->fresh(), 'GET', '/api/v1/organizations')->json('data'), 'name'));

        // E-Mail schon vergeben; fremder Kunde unerreichbar
        $this->api($admin, 'POST', "/api/v1/organizations/{$this->org['a1']->id}/admins", ['name' => 'Doppelt', 'email' => 'karla@kunde.example.test'])->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/organizations/{$this->org['b1']->id}/admins", ['name' => 'X', 'email' => 'x@kunde.example.test'])->assertNotFound();
    }

    public function test_kundenadministrator_laedt_nur_fuer_den_eigenen_kunden_ein(): void
    {
        Notification::fake();
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->api($ca, 'POST', "/api/v1/organizations/{$this->org['a1']->id}/admins", ['name' => 'Kollege', 'email' => 'kollege@kunde.example.test'])->assertCreated();
        $this->api($ca, 'POST', "/api/v1/organizations/{$this->org['a2']->id}/admins", ['name' => 'Fremd', 'email' => 'fremd@kunde.example.test'])->assertNotFound();
    }

    public function test_zustaendigkeiten_alle_oder_zugewiesen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $tech = $this->user($this->a, SystemRole::Technician, ['a1']);

        $ids = [$this->org['a1']->id, $this->org['a2']->id];
        $r = $this->api($admin, 'PUT', "/api/v1/users/{$tech->id}/organizations", ['scope' => 'assigned', 'organization_ids' => $ids])->assertOk();
        $this->assertEqualsCanonicalizing($ids, $r->json('data.organization_ids'));
        $this->assertCount(2, $this->api($tech->fresh(), 'GET', '/api/v1/organizations')->json('data'));

        $r = $this->api($admin, 'PUT', "/api/v1/users/{$tech->id}/organizations", ['scope' => 'all', 'organization_ids' => []])->assertOk();
        $this->assertSame('all', $r->json('data.organization_scope'));
        $this->assertNull($r->json('data.organization_ids'));
        $this->assertCount(2, $this->api($tech->fresh(), 'GET', '/api/v1/organizations')->json('data'));

        // Verlauf im Protokoll
        $events = $this->api($admin, 'GET', '/api/v1/audit-events?event=user.responsibility_changed')->json('data');
        $this->assertCount(2, $events);
    }

    public function test_zustaendigkeit_kann_nicht_ueber_die_eigene_sicht_hinaus_vergeben_werden(): void
    {
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $employee = $this->user($this->a, SystemRole::Employee, ['a1']);

        // alle Kunden: nur mit eigenem Zugriff auf alle
        $this->api($ca, 'PUT', "/api/v1/users/{$employee->id}/organizations", ['scope' => 'all', 'organization_ids' => []])->assertStatus(422)->assertJsonValidationErrors(['scope']);
        // fremder Kunde im selben Mandanten, fremder Mandant
        $this->api($ca, 'PUT', "/api/v1/users/{$employee->id}/organizations", ['scope' => 'assigned', 'organization_ids' => [$this->org['a2']->id]])->assertStatus(422)->assertJsonValidationErrors(['organization_ids']);
        $this->api($ca, 'PUT', "/api/v1/users/{$employee->id}/organizations", ['scope' => 'assigned', 'organization_ids' => [$this->org['b1']->id]])->assertStatus(422);
        // innerhalb des eigenen Bereichs erlaubt
        $this->api($ca, 'PUT', "/api/v1/users/{$employee->id}/organizations", ['scope' => 'assigned', 'organization_ids' => [$this->org['a1']->id]])->assertOk();

        // Benutzer eines anderen Kunden bzw. mit Zugriff auf alle Kunden sind für ihn nicht verwaltbar
        $other = $this->user($this->a, SystemRole::Employee, ['a2']);
        $allUser = $this->user($this->a, SystemRole::Employee);
        $this->api($ca, 'PUT', "/api/v1/users/{$other->id}/organizations", ['scope' => 'assigned', 'organization_ids' => [$this->org['a1']->id]])->assertForbidden();
        $this->api($ca, 'PUT', "/api/v1/users/{$allUser->id}/organizations", ['scope' => 'assigned', 'organization_ids' => [$this->org['a1']->id]])->assertForbidden();
        $this->api($ca, 'PUT', "/api/v1/users/{$employee->id}/organizations", ['scope' => 'assigned'])->assertStatus(422);
    }

    public function test_zustaendige_pro_kunde(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $tech = $this->user($this->a, SystemRole::Technician, ['a1']);
        $elsewhere = $this->user($this->a, SystemRole::Technician, ['a2']);
        $all = $this->user($this->a, SystemRole::ServiceLead);
        $r = $this->api($admin, 'GET', "/api/v1/organizations/{$this->org['a1']->id}/responsibles")->assertOk();
        $ids = array_column($r->json('data'), 'id');
        $this->assertContains($tech->id, $ids);
        $this->assertContains($all->id, $ids, 'Zugriff auf alle Kunden zählt mit');
        $this->assertContains($admin->id, $ids);
        $this->assertNotContains($elsewhere->id, $ids);
        $this->assertArrayNotHasKey('password', $r->json('data.0'));
    }

    public function test_eigenbetrieb_erlaubt_keine_weiteren_kunden_und_keine_loeschung(): void
    {
        $this->actingAsSystem();
        $own = Tenant::factory()->create(['operating_mode' => OperatingMode::OwnOperation]);
        $eigen = Organization::factory()->create(['tenant_id' => $own->id, 'type' => 'own_operation', 'name' => 'Eigener Betrieb']);
        $this->context()->leaveSystem();
        $admin = $this->user($own, SystemRole::TenantAdmin);

        $this->api($admin, 'POST', '/api/v1/organizations', ['name' => 'Noch ein Kunde'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->api($admin, 'DELETE', "/api/v1/organizations/{$eigen->id}")->assertForbidden();
        $this->api($admin, 'PATCH', "/api/v1/organizations/{$eigen->id}", ['name' => 'Werkstatt'])->assertOk();
    }

    public function test_auswirkung_auf_abfragen_und_protokoll_fuer_eingeschraenkte_benutzer(): void
    {
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $id = $this->api($admin, 'POST', '/api/v1/organizations', ['name' => 'Heimlicher Kunde'])->assertCreated()->json('data.id');

        // der Kundenadministrator von a1 sieht weder den neuen Kunden noch dessen Protokolleinträge
        $this->assertNotContains($id, array_column($this->api($ca, 'GET', '/api/v1/organizations')->json('data'), 'id'));
        $this->api($ca, 'GET', "/api/v1/organizations/$id")->assertNotFound();
        $log = $this->api($ca, 'GET', '/api/v1/audit-events?per_page=100')->assertOk();
        $this->assertStringNotContainsString($id, $log->getContent());
        $this->actingAsSystem();
        $this->assertGreaterThan(0, AuditEvent::query()->where('subject_id', $id)->count());
    }
}
