<?php

namespace Tests\Feature\Users;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use App\Notifications\InvitationNotification;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Concerns\SimulatesSpaBrowser;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase, SimulatesSpaBrowser;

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
    private function user(Tenant $t, SystemRole $role, array $orgs = [], string $name = 'Benutzer'): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'name' => $name, 'organization_scope' => $orgs === [] ? OrganizationScope::All : OrganizationScope::Assigned]);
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
        $user->unsetRelation('tenant');
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    public function test_profil_aendern(): void
    {
        $emp = $this->user($this->a, SystemRole::Employee, ['a1'], 'Eva Alt');
        $other = $this->user($this->a, SystemRole::Employee, ['a1'], 'Otto');
        $r = $this->api($emp, 'PATCH', '/api/v1/profile', ['locale' => 'tr', 'name' => 'Eva Neu'])->assertOk();
        $this->assertSame(['tr', 'Eva Neu'], [$r->json('data.locale'), $r->json('data.name')]);
        $this->assertSame('tr', $this->api($emp, 'GET', '/api/v1/me')->json('data.locale'));
        $this->assertSame('Otto', $other->fresh()->name, 'andere Benutzer bleiben unberührt');

        $this->api($emp, 'PATCH', '/api/v1/profile', ['locale' => 'fr'])->assertStatus(422)->assertJsonValidationErrors(['locale']);
        $this->api($emp, 'PATCH', '/api/v1/profile', ['name' => ''])->assertStatus(422);
        // Rolle, Status und Zuständigkeit sind über das Profil nicht änderbar
        $this->api($emp, 'PATCH', '/api/v1/profile', ['locale' => 'de', 'status' => 'disabled', 'organization_scope' => 'all', 'email' => 'x@example.test'])->assertOk();
        $emp = $emp->fresh();
        $this->assertSame('active', $emp->status->value);
        $this->assertSame('assigned', $emp->organization_scope->value);
        $this->assertNotSame('x@example.test', $emp->email);
        $this->getJson('/api/v1/me')->assertOk(); // Sitzung bleibt gültig
    }

    public function test_liste_zeigt_nur_verwaltbare_benutzer(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin, [], 'Admin A');
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1'], 'Kundenadmin A1');
        $emp1 = $this->user($this->a, SystemRole::Employee, ['a1'], 'Mitarbeiter A1');
        $emp2 = $this->user($this->a, SystemRole::Employee, ['a2'], 'Mitarbeiter A2');
        $both = $this->user($this->a, SystemRole::Employee, ['a1', 'a2'], 'Mitarbeiter A1+A2');
        $this->user($this->b, SystemRole::TenantAdmin, [], 'Admin B');

        $names = fn (User $u) => array_column($this->api($u, 'GET', '/api/v1/users')->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Admin A', 'Kundenadmin A1', 'Mitarbeiter A1', 'Mitarbeiter A2', 'Mitarbeiter A1+A2'], $names($admin));
        $this->assertEqualsCanonicalizing(['Kundenadmin A1', 'Mitarbeiter A1'], $names($ca), 'Kundenadministrator sieht nur Benutzer seines Kunden, nicht Benutzer mit weiterem Kundenbezug');
        $this->api($emp2, 'GET', '/api/v1/users')->assertForbidden();

        $row = $this->api($admin, 'GET', '/api/v1/users')->json('data.0');
        $this->assertEqualsCanonicalizing(['id', 'name', 'email', 'locale', 'status', 'locked', 'last_login_at', 'organization_scope', 'organization_ids', 'roles', 'mfa_enabled'], array_keys($row));
        $this->assertArrayNotHasKey('password', $row);
        $this->assertSame('Mandantenadministrator', collect($this->api($admin, 'GET', '/api/v1/users')->json('data'))->firstWhere('name', 'Admin A')['roles'][0]['name']);
    }

    public function test_vergebbare_rollen_ohne_rechteausweitung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $roles = fn (User $u) => collect($this->api($u, 'GET', '/api/v1/users/roles')->assertOk()->json('data'))->keyBy('key');
        $this->assertFalse($roles($admin)->has('system_admin'), 'Plattformrolle nie anbieten');
        $this->assertTrue($roles($admin)['tenant_admin']['assignable']);
        $this->assertFalse($roles($ca)['tenant_admin']['assignable']);
        $this->assertTrue($roles($ca)['employee']['assignable']);
    }

    public function test_einladen_mit_rolle_und_zustaendigkeit(): void
    {
        Notification::fake();
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->api($admin, 'POST', '/api/v1/users', ['name' => 'Tom Techniker', 'email' => 'tom@example.test', 'locale' => 'ru', 'role' => 'technician', 'scope' => 'assigned', 'organization_ids' => [$this->org['a1']->id]])->assertCreated();
        $this->assertSame('invited', $r->json('data.status'));
        $this->assertSame(['technician'], array_column($r->json('data.roles'), 'key'));
        $this->assertSame([$this->org['a1']->id], $r->json('data.organization_ids'));
        $tom = User::query()->withoutGlobalScopes()->where('email', 'tom@example.test')->sole();
        Notification::assertSentTo($tom, InvitationNotification::class, fn ($n) => $n->locale === 'ru');

        // Eingabeprüfung, doppelte Adresse, unbekannte Rolle, Plattformrolle, fremder Kunde
        $this->api($admin, 'POST', '/api/v1/users', [])->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'role', 'scope']);
        $base = ['name' => 'X', 'email' => 'x@example.test', 'scope' => 'assigned', 'organization_ids' => []];
        $this->api($admin, 'POST', '/api/v1/users', [...$base, 'email' => 'tom@example.test', 'role' => 'employee'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->api($admin, 'POST', '/api/v1/users', [...$base, 'role' => 'gibtsnicht'])->assertStatus(422)->assertJsonValidationErrors(['role']);
        $this->api($admin, 'POST', '/api/v1/users', [...$base, 'role' => 'system_admin'])->assertStatus(422)->assertJsonValidationErrors(['role']);
        $this->api($admin, 'POST', '/api/v1/users', [...$base, 'role' => 'employee', 'organization_ids' => [$this->org['b1']->id]])->assertStatus(422);
        $this->assertSame(0, User::query()->withoutGlobalScopes()->where('email', 'x@example.test')->count(), 'nichts bleibt halb angelegt');

        // Kundenadministrator: keine Rechteausweitung, kein „alle Kunden“, nur eigener Kunde
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->api($ca, 'POST', '/api/v1/users', [...$base, 'role' => 'tenant_admin'])->assertForbidden();
        $this->api($ca, 'POST', '/api/v1/users', [...$base, 'role' => 'employee', 'scope' => 'all'])->assertStatus(422);
        $this->api($ca, 'POST', '/api/v1/users', [...$base, 'role' => 'employee', 'organization_ids' => [$this->org['a2']->id]])->assertStatus(422);
        $this->api($ca, 'POST', '/api/v1/users', [...$base, 'role' => 'employee', 'organization_ids' => [$this->org['a1']->id]])->assertCreated();
        $emp = $this->user($this->a, SystemRole::Employee, ['a1']);
        $this->api($emp, 'POST', '/api/v1/users', [...$base, 'email' => 'y@example.test', 'role' => 'employee'])->assertForbidden();
    }

    public function test_rolle_aendern(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $emp = $this->user($this->a, SystemRole::Employee, ['a1']);
        $r = $this->api($admin, 'PUT', "/api/v1/users/{$emp->id}/role", ['role' => 'technician'])->assertOk();
        $this->assertSame(['technician'], array_column($r->json('data.roles'), 'key'));

        $this->api($admin, 'PUT', "/api/v1/users/{$emp->id}/role", ['role' => 'gibtsnicht'])->assertStatus(422);
        $this->api($admin, 'PUT', "/api/v1/users/{$emp->id}/role", [])->assertStatus(422);
        // letzter Mandantenadministrator kann nicht herabgestuft werden
        $this->api($admin, 'PUT', "/api/v1/users/{$admin->id}/role", ['role' => 'employee'])->assertStatus(422);
        // Rechteausweitung: Kundenadministrator kann Mandantenadministrator nicht vergeben
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->api($ca, 'PUT', "/api/v1/users/{$emp->id}/role", ['role' => 'tenant_admin'])->assertForbidden();
        $this->assertSame(['technician'], $emp->fresh()->roles()->pluck('key')->all());
        // fremder Mandant
        $foreign = $this->user($this->b, SystemRole::Employee);
        $this->api($admin, 'PUT', "/api/v1/users/{$foreign->id}/role", ['role' => 'technician'])->assertNotFound();
    }

    public function test_sperren_beendet_sitzungen_und_entsperren_stellt_zugang_wieder_her(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $emp = $this->user($this->a, SystemRole::Employee, ['a1']);
        $this->actingAsSystem();
        $emp->forceFill(['last_login_at' => now()])->save();
        DB::table('sessions')->insert(['id' => 'sess-emp', 'user_id' => $emp->id, 'payload' => 'x', 'last_activity' => time()]);
        $this->context()->leaveSystem();
        $this->api($emp, 'GET', '/api/v1/me')->assertOk();

        $this->api($admin, 'POST', "/api/v1/users/{$emp->id}/disable")->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $emp->id)->count());
        $this->api($emp, 'GET', '/api/v1/me')->assertForbidden();
        $login = $this->call_api('POST', '/api/v1/auth/login', ['email' => $emp->email, 'password' => UserFactory::PASSWORD]);
        $this->assertNotSame(200, $login->getStatusCode());
        $this->api($admin, 'POST', "/api/v1/users/{$emp->id}/disable")->assertOk(); // wiederholbar

        $this->api($admin, 'POST', "/api/v1/users/{$emp->id}/enable")->assertOk()->assertJsonPath('data.status', 'active');
        $this->api($emp, 'GET', '/api/v1/me')->assertOk();

        $events = array_column($this->api($admin, 'GET', '/api/v1/audit-events?per_page=100')->json('data'), 'event');
        $this->assertContains('user.disabled', $events);
        $this->assertContains('user.enabled', $events);
    }

    public function test_sperren_schutzregeln(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'POST', "/api/v1/users/{$admin->id}/disable")->assertStatus(422);
        // zweiter Administrator: der eine darf den anderen sperren, aber nicht den letzten aktiven
        $second = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'POST', "/api/v1/users/{$second->id}/disable")->assertOk();
        $this->api($second, 'POST', "/api/v1/users/{$admin->id}/disable")->assertForbidden(); // gesperrt: kein Zugriff mehr
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $other = $this->user($this->a, SystemRole::Employee, ['a2']);
        $this->api($ca, 'POST', "/api/v1/users/{$other->id}/disable")->assertForbidden();
        $this->assertSame('active', $other->fresh()->status->value);
    }
}
