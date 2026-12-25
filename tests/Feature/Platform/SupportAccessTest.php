<?php

namespace Tests\Feature\Platform;

use App\Actions\Support\SupportAccessManager;
use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SupportAccessStatus;
use App\Enums\SystemRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SupportAccessRequested;
use App\Tenancy\SupportAccessContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class SupportAccessTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private User $platform;

    private User $adminA;

    private User $employeeA;

    private Organization $orgA;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->orgA = Organization::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Praxis Süd']);
        $this->adminA = $this->makeUser($this->a, SystemRole::TenantAdmin);
        $this->employeeA = $this->makeUser($this->a, SystemRole::Employee);
        $this->platform = User::factory()->create(['tenant_id' => null, 'is_platform_admin' => true, 'email' => 'plattform@example.test', 'name' => 'Paula Plattform']);
        $this->platform->roles()->attach(Role::query()->where('key', 'system_admin')->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function makeUser(Tenant $t, SystemRole $role): User
    {
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => OrganizationScope::All]);
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);

        return $u;
    }

    private function api(User $user, string $method, string $uri, array $data = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        app(SupportAccessContext::class)->clear();
        $user->unsetRelation('tenant');
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    private function request(int $minutes = 60): string
    {
        return $this->api($this->platform, 'POST', "/api/v1/platform/tenants/{$this->a->id}/support-access", ['reason' => 'Fehler bei Gerätesuche prüfen', 'ticket' => 'T-4711', 'duration_minutes' => $minutes])
            ->assertCreated()->json('data.id');
    }

    private function approved(int $minutes = 60): string
    {
        Notification::fake();
        $id = $this->request($minutes);
        $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/approve")->assertOk();

        return $id;
    }

    private function audit(Tenant $t): array
    {
        $this->actingAsSystem();
        $events = AuditEvent::query()->where('tenant_id', $t->id)->orderBy('created_at')->pluck('event')->all();
        $this->context()->leaveSystem();

        return $events;
    }

    public function test_anfrage_freigabe_zugriff_und_protokoll(): void
    {
        Notification::fake();
        $id = $this->request();
        Notification::assertSentTo($this->adminA, SupportAccessRequested::class, fn ($n) => $n->ticket === 'T-4711' && $n->minutes === 60);
        Notification::assertNotSentTo($this->employeeA, SupportAccessRequested::class);

        // Anfrage ist beim Mandanten sichtbar, Zugriff gibt es noch nicht
        $list = $this->api($this->adminA, 'GET', '/api/v1/support-access')->assertOk()->json('data');
        $this->assertSame(['requested'], array_column($list, 'status'));
        $this->assertSame('Paula Plattform', $list[0]['requested_by']);
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertStatus(422);
        $this->api($this->platform, 'GET', '/api/v1/organizations')->assertForbidden();

        // Freigabe → Plattformadministrator tritt ein
        $r = $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/approve", ['duration_minutes' => 30])->assertOk();
        $this->assertSame('approved', $r->json('data.status'));
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertOk();

        // lesen: Kunden, Protokoll; Anzeige in /me
        $orgs = $this->api($this->platform, 'GET', '/api/v1/organizations')->assertOk()->json('data');
        $this->assertSame(['Praxis Süd'], array_column($orgs, 'name'));
        $this->api($this->platform, 'GET', "/api/v1/organizations/{$this->orgA->id}")->assertOk();
        $me = $this->api($this->platform, 'GET', '/api/v1/me')->assertOk()->json('data');
        $this->assertSame($id, $me['support_access']['grant_id']);
        $this->assertSame($this->a->name, $me['support_access']['tenant']['name']);
        $this->assertContains('organizations.view', $me['permissions']);
        $this->assertNotContains('organizations.manage', $me['permissions']);
        $this->assertNotContains('users.manage', $me['permissions']);
        $this->assertNotContains('support.grant', $me['permissions']);

        // schreiben ist gesperrt, auch wo es erlaubt wäre
        $this->api($this->platform, 'POST', '/api/v1/organizations', ['name' => 'Heimlich'])->assertForbidden();
        $this->api($this->platform, 'PATCH', "/api/v1/organizations/{$this->orgA->id}", ['name' => 'Umbenannt'])->assertForbidden();
        $this->api($this->platform, 'DELETE', "/api/v1/organizations/{$this->orgA->id}")->assertForbidden();
        $this->api($this->platform, 'POST', "/api/v1/support-access/$id/revoke")->assertForbidden();
        $this->actingAsSystem();
        $this->assertSame('Praxis Süd', Organization::query()->findOrFail($this->orgA->id)->name);
        $this->context()->leaveSystem();

        // andere Mandanten bleiben verschlossen
        $this->api($this->platform, 'GET', "/api/v1/platform/tenants/{$this->b->id}/support-access")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsSystem();
        $orgB = Organization::factory()->create(['tenant_id' => $this->b->id]);
        $this->context()->leaveSystem();
        $this->api($this->platform, 'GET', "/api/v1/organizations/{$orgB->id}")->assertNotFound();

        // verlassen
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/leave')->assertOk()->assertJsonPath('data.support_access', null);
        $this->api($this->platform, 'GET', '/api/v1/organizations')->assertForbidden();

        // Protokoll des Mandanten: Anfrage, Freigabe, Betreten, jeder Zugriff, Verlassen – für den Mandanten lesbar
        $events = array_column($this->api($this->adminA, 'GET', '/api/v1/audit-events?per_page=100')->assertOk()->json('data'), 'event');
        foreach (['support.requested', 'support.approved', 'support.entered', 'support.used', 'support.left'] as $e) {
            $this->assertContains($e, $events, $e);
        }
        $used = AuditEvent::query()->withoutGlobalScopes()->where('event', 'support.used')->get();
        $this->assertGreaterThanOrEqual(10, $used->count());
        $this->assertGreaterThanOrEqual(4, $used->filter(fn ($e) => ($e->properties['blocked'] ?? false) === true)->count(), 'abgewiesene Schreibversuche sind protokolliert');
        $this->assertSame('plattform@example.test', $used->first()->actor);
        $this->assertStringNotContainsString('Umbenannt', json_encode($used->pluck('properties')), 'Anfrageinhalte stehen nicht im Protokoll');
    }

    public function test_ohne_freigabe_kein_zugriff(): void
    {
        Notification::fake();
        $id = $this->request();
        // Eintreten ohne Freigabe, mit falschem Mandanten, mit erfundener ID
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertStatus(422);
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->b->id, 'grant_id' => $id])->assertStatus(422);
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => (string) Str::uuid()])->assertStatus(422);
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', [])->assertStatus(422);
        $this->api($this->platform, 'GET', '/api/v1/audit-events')->assertForbidden();

        // abgelehnt ist ebenso wenig nutzbar
        $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/deny")->assertOk()->assertJsonPath('data.status', 'denied');
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertStatus(422);
        $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/approve")->assertStatus(422);

        // Mandantenbenutzer ohne support.grant, andere Plattformadministratoren und Mandantenbenutzer auf Plattformrouten
        $this->api($this->employeeA, 'POST', "/api/v1/support-access/$id/approve")->assertForbidden();
        $this->api($this->adminA, 'POST', "/api/v1/platform/tenants/{$this->a->id}/support-access", ['reason' => 'Neugier hier', 'duration_minutes' => 60])->assertForbidden();
        $this->api($this->adminA, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertForbidden();
        $this->assertContains('support.denied', $this->audit($this->a));
    }

    public function test_nur_der_anfragende_kann_die_freigabe_betreten(): void
    {
        $id = $this->approved();
        $this->actingAsSystem();
        $other = User::factory()->create(['tenant_id' => null, 'is_platform_admin' => true, 'email' => 'zweiter@plattform.example.test']);
        $other->roles()->attach(Role::query()->where('key', 'system_admin')->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->api($other, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertStatus(422);
    }

    public function test_freigabe_laeuft_automatisch_ab(): void
    {
        $id = $this->approved(30);
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertOk();
        $this->api($this->platform, 'GET', '/api/v1/organizations')->assertOk();

        $this->travel(31)->minutes();
        // schon vor dem Aufräumlauf wirkt die Freigabe nicht mehr
        $this->api($this->platform, 'GET', '/api/v1/organizations')->assertForbidden();
        $this->api($this->platform, 'GET', '/api/v1/me')->assertOk()->assertJsonPath('data.support_access', null);
        $this->assertSame('expired', $this->api($this->adminA, 'GET', '/api/v1/support-access')->json('data.0.status'));
        $this->assertContains('support.expired', $this->audit($this->a));

        // erneutes Betreten schlägt fehl; der Aufräumlauf ändert nichts mehr
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertStatus(422);
        $this->assertSame(0, app(SupportAccessManager::class)->expireDue());
    }

    public function test_aufraeumlauf_beendet_freigaben_und_alte_anfragen(): void
    {
        Notification::fake();
        $approved = $this->approved(15);
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $approved])->assertOk();
        $this->travel(16)->minutes();
        $this->assertSame(0, Artisan::call('support:expire') ?: 0);
        $this->actingAsSystem();
        $this->assertSame(SupportAccessStatus::Expired, SupportAccessGrant::query()->findOrFail($approved)->status);
        $this->assertNull(User::query()->findOrFail($this->platform->id)->active_support_grant_id, 'Eintritt beendet');
        $this->context()->leaveSystem();

        $open = $this->request();
        $this->travel(8)->days();
        Artisan::call('support:expire');
        $this->assertSame('expired', $this->api($this->adminA, 'GET', '/api/v1/support-access')->json('data.0.status'));
        $this->assertNotNull($open);
    }

    public function test_widerruf_beendet_laufenden_zugriff_sofort(): void
    {
        $id = $this->approved();
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertOk();
        $this->api($this->platform, 'GET', '/api/v1/organizations')->assertOk();

        $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/revoke")->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->api($this->platform, 'GET', '/api/v1/organizations')->assertForbidden();
        $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/revoke")->assertStatus(422);
        $this->assertContains('support.revoked', $this->audit($this->a));
    }

    public function test_anfrage_wird_geprueft(): void
    {
        Notification::fake();
        $url = "/api/v1/platform/tenants/{$this->a->id}/support-access";
        $this->api($this->platform, 'POST', $url, [])->assertStatus(422)->assertJsonValidationErrors(['reason', 'duration_minutes']);
        $this->api($this->platform, 'POST', $url, ['reason' => 'kurz', 'duration_minutes' => 60])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        // länger als die Höchstdauer des Mandanten (Standard 480 Minuten)
        $this->api($this->platform, 'POST', $url, ['reason' => 'Fehler bei Gerätesuche', 'duration_minutes' => 600])->assertStatus(422)->assertJsonValidationErrors(['duration_minutes']);
        $this->api($this->platform, 'POST', $url, ['reason' => 'Fehler bei Gerätesuche', 'duration_minutes' => 60])->assertCreated();
        // nur eine offene Anfrage je Plattformadministrator und Mandant
        $this->api($this->platform, 'POST', $url, ['reason' => 'Noch ein Grund', 'duration_minutes' => 60])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        // gesperrter Mandant
        $this->actingAsSystem();
        $this->b->update(['status' => 'suspended']);
        $this->context()->leaveSystem();
        $this->api($this->platform, 'POST', "/api/v1/platform/tenants/{$this->b->id}/support-access", ['reason' => 'Fehler bei Gerätesuche', 'duration_minutes' => 60])->assertStatus(422);
        // Freigabe darf nur kürzen
        $id = $this->api($this->platform, 'GET', $url)->json('data.0.id');
        $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/approve", ['duration_minutes' => 90])->assertStatus(422);
        $this->api($this->adminA, 'POST', "/api/v1/support-access/$id/approve", ['duration_minutes' => 20])->assertOk();
    }

    public function test_mandant_sieht_nur_eigene_anfragen(): void
    {
        Notification::fake();
        $this->request();
        $this->actingAsSystem();
        $adminB = $this->makeUser($this->b, SystemRole::TenantAdmin);
        $this->context()->leaveSystem();
        $this->assertCount(1, $this->api($this->adminA, 'GET', '/api/v1/support-access')->json('data'));
        $this->assertSame([], $this->api($adminB, 'GET', '/api/v1/support-access')->assertOk()->json('data'));
        $this->api($this->employeeA, 'GET', '/api/v1/support-access')->assertForbidden();
        $this->api($this->platform, 'GET', '/api/v1/support-access')->assertForbidden();
    }

    public function test_mandantensperre_beendet_den_support_zugriff(): void
    {
        $id = $this->approved();
        $this->api($this->platform, 'POST', '/api/v1/platform/support-access/enter', ['tenant_id' => $this->a->id, 'grant_id' => $id])->assertOk();
        $this->actingAsSystem();
        $this->a->update(['status' => 'suspended']);
        $this->context()->leaveSystem();
        $this->api($this->platform, 'GET', '/api/v1/organizations')->assertForbidden();
    }
}
