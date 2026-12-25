<?php

namespace Tests\Feature\Audit;

use App\Audit\AuditEvent;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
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

class AuditEventsApiTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, User> */
    private array $u = [];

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
        $this->u['admin_a'] = $this->make($this->a, SystemRole::TenantAdmin, []);
        $this->u['admin_b'] = $this->make($this->b, SystemRole::TenantAdmin, []);
        $this->u['cust_a1'] = $this->make($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->u['emp_a1'] = $this->make($this->a, SystemRole::Employee, ['a1']);
        $this->u['emp_a2'] = $this->make($this->a, SystemRole::Employee, ['a2']);
        $this->u['emp_both'] = $this->make($this->a, SystemRole::Employee, ['a1', 'a2']);

        $log = app(AuditLogger::class);
        foreach (['admin_a', 'admin_b', 'emp_a1', 'emp_a2', 'emp_both'] as $k) {
            $log->record(AuditEventType::Login, null, [], $this->u[$k]);
        }
        $log->record(AuditEventType::StatusChanged, $this->org['a1'], ['to' => 'x'], $this->u['admin_a']);
        $log->record(AuditEventType::StatusChanged, $this->org['a2'], ['to' => 'y'], $this->u['admin_a']);
    }

    private function make(Tenant $t, SystemRole $role, array $orgs): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $orgs === [] ? OrganizationScope::All : OrganizationScope::Assigned]);
        foreach ($orgs as $o) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->org[$o]->id]);
        }
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);

        return $u->fresh();
    }

    private function as(string $key): static
    {
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $this->context()->leaveSystem();

        return $this->actingAs($this->u[$key], 'web');
    }

    public function test_mandanten_und_kundentrennung(): void
    {
        $r = $this->as('admin_a')->getJson('/api/v1/audit-events')->assertOk();
        $actors = collect($r->json('data'))->pluck('actor')->filter()->unique();
        $this->assertTrue($actors->contains($this->u['admin_a']->email));
        $this->assertFalse($actors->contains($this->u['admin_b']->email), 'Mandant B ist nicht sichtbar');
        $this->assertStringNotContainsString($this->u['admin_b']->email, $r->getContent());

        $r = $this->as('admin_b')->getJson('/api/v1/audit-events')->assertOk();
        $this->assertStringNotContainsString($this->u['admin_a']->email, $r->getContent());

        // Kundenadministrator von a1: Einträge zu a1 und von Benutzern, die nur in a1 arbeiten – nicht a2, nicht Benutzer in beiden
        $r = $this->as('cust_a1')->getJson('/api/v1/audit-events?per_page=100')->assertOk();
        $c = $r->getContent();
        $this->assertStringContainsString($this->u['emp_a1']->email, $c);
        $this->assertStringNotContainsString($this->u['emp_a2']->email, $c);
        $this->assertStringNotContainsString($this->u['emp_both']->email, $c, 'Benutzer, die auch für andere Kunden arbeiten, sind nicht sichtbar');
        $this->assertStringNotContainsString($this->u['admin_b']->email, $c);
        $this->assertStringContainsString($this->org['a1']->id, $c);
        $this->assertStringNotContainsString($this->org['a2']->id, $c);
    }

    public function test_filter_nach_benutzer_zeitraum_objekt_und_ereignisart(): void
    {
        $r = $this->as('admin_a')->getJson('/api/v1/audit-events?event=status.changed')->assertOk();
        $this->assertCount(2, $r->json('data'));
        $this->assertSame('Status geändert', $r->json('data.0.label'));

        $r = $this->as('admin_a')->getJson('/api/v1/audit-events?actor='.urlencode($this->u['emp_a1']->email))->assertOk();
        $this->assertCount(1, $r->json('data'));

        $r = $this->as('admin_a')->getJson('/api/v1/audit-events?subject_id='.$this->org['a2']->id)->assertOk();
        $this->assertCount(2, $r->json('data'), 'Anlage des Kunden und ein weiteres Ereignis');

        $this->as('admin_a')->getJson('/api/v1/audit-events?from='.now()->addDay()->toDateString())->assertOk()->assertJsonCount(0, 'data');
        $this->as('admin_a')->getJson('/api/v1/audit-events?from='.now()->toDateString().'&to='.now()->toDateString())->assertOk()->assertJsonCount(8, 'data');
        $this->as('admin_a')->getJson('/api/v1/audit-events?event=gibtsnicht')->assertStatus(422);
        $this->as('admin_a')->getJson('/api/v1/audit-events?from=2026-02-01&to=2026-01-01')->assertStatus(422);
    }

    public function test_paginierung_und_ereignisarten(): void
    {
        $r = $this->as('admin_a')->getJson('/api/v1/audit-events?per_page=2')->assertOk();
        $this->assertCount(2, $r->json('data'));
        $this->assertSame(8, $r->json('meta.total'));
        $this->assertSame(4, $r->json('meta.last_page'));
        $this->assertCount(count(AuditEventType::cases()), $r->json('event_types'));
        $this->as('admin_a')->getJson('/api/v1/audit-events?per_page=1000')->assertStatus(422);
    }

    public function test_ohne_berechtigung_oder_anmeldung_kein_zugriff(): void
    {
        $this->as('emp_a1')->getJson('/api/v1/audit-events')->assertForbidden();
        $this->as('emp_a1')->get('/api/v1/audit-events/export')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson('/api/v1/audit-events')->assertUnauthorized();
    }

    public function test_export_ist_begrenzt_wie_die_liste_und_wird_protokolliert(): void
    {
        $res = $this->as('cust_a1')->get('/api/v1/audit-events/export?event=auth.login')->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($this->u['emp_a1']->email, $csv);
        $this->assertStringNotContainsString($this->u['emp_both']->email, $csv);
        $this->assertStringNotContainsString($this->u['admin_b']->email, $csv);
        $this->assertStringContainsString('Zeit;Ereignis;Benutzer', $csv);

        $this->actingAsSystem();
        $logged = AuditEvent::query()->where('event', 'export.created')->get();
        $this->assertCount(1, $logged);
        $this->assertSame($this->u['cust_a1']->id, $logged[0]->user_id);
        $this->assertSame('audit_log', $logged[0]->properties['kind']);
    }

    public function test_csv_schuetzt_vor_formeleinschleusung(): void
    {
        $this->actingAsSystem();
        app(AuditLogger::class)->record(AuditEventType::Login, null, [], $this->u['admin_a']);
        AuditEvent::query()->where('event', 'auth.login')->get(); // nur lesen
        app(AuditLogger::class)->record(AuditEventType::Logout, null, [], User::factory()->create(['tenant_id' => $this->a->id, 'email' => '=cmd@example.test']));
        $csv = $this->as('admin_a')->get('/api/v1/audit-events/export?event=auth.logout')->streamedContent();
        $this->assertStringContainsString("'=cmd@example.test", $csv);
    }
}
