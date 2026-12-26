<?php

namespace Tests\Feature\Users;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\Device;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\TemporaryAccess;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use App\Models\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-099: Zeitlich begrenzter Zugang externer Prüfer – Einladung, Umfang, Ablauf, Widerruf, Mandantentrennung. */
class TemporaryAccessTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, Device> */
    private array $dev = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['security.rate_limits.api' => 100000]);
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org['a1'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['a2'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['b1'] = Organization::factory()->create(['tenant_id' => $this->b->id]);
        $this->dev['a1'] = IsolationFixtures::device($this->a, $this->org['a1']);
        $this->dev['a2'] = IsolationFixtures::device($this->a, $this->org['a2']);
        $this->dev['b1'] = IsolationFixtures::device($this->b, $this->org['b1']);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function user(Tenant $t, SystemRole $role, array $orgs = []): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $orgs ? OrganizationScope::Assigned : OrganizationScope::All]);
        foreach ($orgs as $o) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->org[$o]->id]);
        }
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $u->fresh();
    }

    private function req(User $user, string $method, string $uri, array $body = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $body);
    }

    /** Wie req(), aber als Multipart für Uploads. */
    private function asUser(User $u)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();

        return $this->actingAs($u->fresh(), 'web');
    }

    private function create(User $user, string $device = 'a1', array $extra = []): string
    {
        return (string) $this->req($user, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev[$device]->id, 'title' => 'Handstück defekt', 'description' => 'Zeigt Fehler 12'] + $extra)->assertCreated()->json('data.id');
    }

    private function setStatus(string $id, string $status, array $extra = []): void
    {
        $this->actingAsSystem();
        ServiceRequest::query()->whereKey($id)->update(['status' => $status] + $extra);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    /** Eingeladenen Prüfer wie nach angenommener Einladung aktivieren. */
    private function accepted(string $email): User
    {
        $this->actingAsSystem();
        $u = User::query()->where('email', $email)->firstOrFail();
        $u->update(['status' => UserStatus::Active]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $u->fresh();
    }

    private function invite(User $by, string $org = 'a1', ?string $expires = null, string $email = 'pruefer@example.test'): array
    {
        return $this->req($by, 'POST', '/api/v1/temporary-access', ['organization_id' => $this->org[$org]->id, 'name' => 'Peter Prüfer', 'email' => $email, 'expires_at' => $expires ?? now()->addDays(14)->toIso8601String(), 'purpose' => 'Jahresprüfung'])->assertCreated()->json('data');
    }

    public function test_einladung_nur_fuer_eigene_kunden_und_liste_nur_eigener_mandant(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $adminB = $this->user($this->b, SystemRole::TenantAdmin);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $a = $this->invite($admin);
        $this->assertSame('active', $a['state']);
        $this->req($lead, 'POST', '/api/v1/temporary-access', ['organization_id' => $this->org['a1']->id, 'name' => 'X', 'email' => 'x@example.test', 'expires_at' => now()->addDay()->toIso8601String()])->assertForbidden();
        $this->req($admin, 'POST', '/api/v1/temporary-access', ['organization_id' => $this->org['b1']->id, 'name' => 'X', 'email' => 'y@example.test', 'expires_at' => now()->addDay()->toIso8601String()])->assertNotFound();
        $this->req($admin, 'POST', '/api/v1/temporary-access', ['organization_id' => $this->org['a1']->id, 'name' => 'X', 'email' => 'pruefer@example.test', 'expires_at' => now()->addDay()->toIso8601String()])->assertUnprocessable()->assertJsonValidationErrors('email');
        foreach ([now()->subDay(), now()->addDays(365)] as $bad) {
            $this->req($admin, 'POST', '/api/v1/temporary-access', ['organization_id' => $this->org['a1']->id, 'name' => 'X', 'email' => 'z@example.test', 'expires_at' => $bad->toIso8601String()])->assertUnprocessable()->assertJsonValidationErrors('expires_at');
        }
        $this->assertSame([$a['id']], array_column($this->req($admin, 'GET', '/api/v1/temporary-access')->json('data'), 'id'));
        $this->assertSame([], $this->req($adminB, 'GET', '/api/v1/temporary-access')->json('data'));
        $this->req($adminB, 'POST', "/api/v1/temporary-access/{$a['id']}/revoke", ['reason' => 'x'])->assertNotFound();
    }

    public function test_pruefer_sieht_nur_den_eigenen_kunden_nur_lesend_und_nichts_internes(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $a = $this->invite($admin);
        $inspector = $this->accepted($a['email']);
        $names = array_column($this->req($inspector, 'GET', '/api/v1/devices')->assertOk()->json('data'), 'id');
        $this->assertSame([$this->dev['a1']->id], $names, 'nur Geräte der eigenen Kundenorganisation');
        $this->req($inspector, 'GET', "/api/v1/devices/{$this->dev['a2']->id}")->assertNotFound();
        $this->req($inspector, 'GET', "/api/v1/devices/{$this->dev['b1']->id}")->assertNotFound();
        $this->req($inspector, 'PATCH', "/api/v1/devices/{$this->dev['a1']->id}", ['name' => 'Neu'])->assertForbidden();
        $this->req($inspector, 'GET', '/api/v1/users')->assertForbidden();
        $this->req($inspector, 'GET', '/api/v1/service-requests')->assertForbidden();
        $this->req($inspector, 'GET', '/api/v1/warranties')->assertForbidden();
        $this->req($inspector, 'GET', '/api/v1/organizations')->assertForbidden();
        $this->req($inspector, 'GET', '/api/v1/temporary-access')->assertForbidden();
        $this->assertFalse($inspector->hasPermission('content.view_internal'));
    }

    public function test_zugang_endet_mit_ablauf_und_sofort_mit_widerruf(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $a = $this->invite($admin);
        $inspector = $this->accepted($a['email']);
        $this->req($inspector, 'GET', '/api/v1/devices')->assertOk();

        // Ablauf zur Frist: ohne Job sofort wirksam (Middleware), danach auch gesperrt
        Carbon::setTestNow(now()->addDays(15));
        $this->req($inspector, 'GET', '/api/v1/devices')->assertForbidden();
        $this->artisan('access:expire-temporary')->expectsOutput('Beendet: 1')->assertSuccessful();
        $this->artisan('access:expire-temporary')->expectsOutput('Beendet: 0')->assertSuccessful();
        $this->actingAsSystem();
        $this->assertSame(UserStatus::Disabled, User::query()->find($inspector->id)->status);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->assertSame('expired', collect($this->req($admin, 'GET', '/api/v1/temporary-access')->json('data'))->firstWhere('id', $a['id'])['state']);
        Carbon::setTestNow();

        // Widerruf wirkt sofort, Sitzungen enden
        $b = $this->invite($admin, 'a2', null, 'zweiter@example.test');
        $second = $this->accepted($b['email']);
        $this->actingAsSystem();
        UserSession::query()->create(['id' => 'sess-1', 'user_id' => $second->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'last_activity' => time(), 'payload' => '']);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->req($second, 'GET', '/api/v1/devices')->assertOk();
        $this->req($admin, 'POST', "/api/v1/temporary-access/{$b['id']}/revoke", ['reason' => 'Prüfung beendet'])->assertOk()->assertJsonPath('data.state', 'revoked');
        $this->req($second, 'GET', '/api/v1/devices')->assertForbidden();
        $this->actingAsSystem();
        $this->assertSame(0, UserSession::query()->where('user_id', $second->id)->count());
        $this->assertNotNull(TemporaryAccess::query()->find($b['id'])->ended_at);
    }
}
