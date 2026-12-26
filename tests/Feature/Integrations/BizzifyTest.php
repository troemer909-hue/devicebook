<?php

namespace Tests\Feature\Integrations;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Integrations\Bizzify\BizzifyClient;
use App\Integrations\Bizzify\BizzifyUnavailable;
use App\Integrations\Bizzify\HttpBizzifyClient;
use App\Models\Device;
use App\Models\IntegrationLog;
use App\Models\IntegrationOutbox;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\Support\FakeBizzifyClient;
use Tests\TestCase;

/** DB-097/098: Bizzify nur für den Eastcon-Mandanten – Kontaktabgleich, Importvorschläge, Rückmeldung, Ausfall. */
class BizzifyTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, Device> */
    private array $dev = [];

    private FakeBizzifyClient $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeBizzifyClient;
        $this->app->instance(BizzifyClient::class, $this->fake);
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

    private function eastcon(bool $enable = true): User
    {
        config(['integrations.bizzify.tenant_id' => $this->a->id, 'integrations.bizzify.base_url' => 'https://bizzify.test/api', 'integrations.bizzify.token' => 'test-token-not-real', 'integrations.bizzify.backoff_ms' => [0, 0]]);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        if ($enable) {
            $this->req($admin, 'PUT', '/api/v1/integrations/bizzify', ['enabled' => true])->assertOk();
        }

        return $admin;
    }

    public function test_nur_eastcon_mandant_und_ohne_bizzify_nutzbar(): void
    {
        $adminA = $this->user($this->a, SystemRole::TenantAdmin);
        $adminB = $this->user($this->b, SystemRole::TenantAdmin);
        // nicht konfiguriert: für niemanden verfügbar, DeviceBook läuft
        $this->assertFalse($this->req($adminA, 'GET', '/api/v1/integrations/bizzify')->assertOk()->json('data.available'));
        $this->req($adminA, 'PUT', '/api/v1/integrations/bizzify', ['enabled' => true])->assertNotFound();
        $this->req($adminA, 'GET', '/api/v1/service-requests')->assertOk();

        $this->eastcon(false);
        $this->req($adminA, 'GET', '/api/v1/integrations/bizzify')->assertJsonPath('data.available', true)->assertJsonPath('data.enabled', false);
        $this->req($adminB, 'GET', '/api/v1/integrations/bizzify')->assertOk()->assertJsonPath('data.available', false);
        $this->req($adminB, 'PUT', '/api/v1/integrations/bizzify', ['enabled' => true])->assertNotFound();
        $this->req($adminB, 'GET', '/api/v1/integrations/bizzify/contacts?query=Muster')->assertNotFound();
        $this->req($adminB, 'GET', '/api/v1/integrations/bizzify/outbox')->assertNotFound();
        // nicht aktiviert
        $this->req($adminA, 'GET', '/api/v1/integrations/bizzify/contacts?query=Muster')->assertStatus(409);
        $this->req($this->user($this->a, SystemRole::ServiceLead), 'PUT', '/api/v1/integrations/bizzify', ['enabled' => true])->assertForbidden();
        $this->req($adminA, 'PUT', '/api/v1/integrations/bizzify', ['enabled' => true])->assertOk()->assertJsonPath('data.enabled', true);
        config(['integrations.bizzify.token' => '']);
        $this->req($adminA, 'PUT', '/api/v1/integrations/bizzify', ['enabled' => true])->assertUnprocessable();
    }

    public function test_kontaktabgleich_und_verknuepfung(): void
    {
        $admin = $this->eastcon();
        $orgName = $this->org['a1']->name;
        $this->fake->contacts = [['id' => 'K-2', 'name' => 'Völlig anderer Name GmbH'], ['id' => 'K-1', 'name' => $orgName]];
        $m = $this->req($admin, 'POST', '/api/v1/integrations/bizzify/matches', ['organization_id' => $this->org['a1']->id])->assertOk()->json();
        $this->assertSame('K-1', $m['data'][0]['id'], 'ähnlichster zuerst');
        $this->assertSame(100, $m['data'][0]['score']);
        $this->assertNull($m['linked']);
        $this->req($admin, 'PUT', '/api/v1/integrations/bizzify/links', ['organization_id' => $this->org['a1']->id, 'external_id' => 'K-1'])->assertOk();
        $this->req($admin, 'PUT', '/api/v1/integrations/bizzify/links', ['organization_id' => $this->org['a2']->id, 'external_id' => 'K-1'])->assertUnprocessable()->assertJsonValidationErrors('external_id');
        $this->assertSame('K-1', $this->req($admin, 'POST', '/api/v1/integrations/bizzify/matches', ['organization_id' => $this->org['a1']->id])->json('linked'));
        $this->assertTrue(collect($this->req($admin, 'POST', '/api/v1/integrations/bizzify/matches', ['organization_id' => $this->org['a2']->id])->json('data'))->firstWhere('id', 'K-1')['linked_elsewhere']);
        $this->req($admin, 'DELETE', '/api/v1/integrations/bizzify/links', ['organization_id' => $this->org['a1']->id])->assertOk()->assertJsonPath('data.external_id', null);
        $this->req($admin, 'PUT', '/api/v1/integrations/bizzify/links', ['organization_id' => $this->org['b1']->id, 'external_id' => 'K-9'])->assertNotFound();
        $this->req($this->user($this->a, SystemRole::CustomerAdmin, ['a1']), 'PUT', '/api/v1/integrations/bizzify/links', ['organization_id' => $this->org['a1']->id, 'external_id' => 'X'])->assertForbidden();
        // Ausfall: klare Meldung, kein Absturz
        $this->fake->down = true;
        $this->req($admin, 'GET', '/api/v1/integrations/bizzify/contacts?query=Muster')->assertStatus(503);
        $this->req($admin, 'GET', '/api/v1/integrations/bizzify')->assertJsonPath('data.last_status', 'failed');
        $this->req($admin, 'GET', '/api/v1/devices')->assertOk();
    }

    public function test_importvorschlaege_nur_nach_bestaetigung(): void
    {
        $admin = $this->eastcon();
        $this->fake->serials = [
            ['id' => 'S-1', 'serial_number' => 'BZ-1001', 'product_name' => 'Laser Pro', 'contact_id' => 'K-1', 'sold_on' => '2026-05-01'],
            ['id' => 'S-2', 'serial_number' => 'BZ-1002', 'product_name' => 'Handstück', 'contact_id' => null, 'sold_on' => '2026-05-02'],
        ];
        $this->req($admin, 'PUT', '/api/v1/integrations/bizzify/links', ['organization_id' => $this->org['a1']->id, 'external_id' => 'K-1'])->assertOk();
        $before = $this->req($admin, 'GET', '/api/v1/devices')->json('meta.total') ?? count($this->req($admin, 'GET', '/api/v1/devices')->json('data'));
        $this->req($admin, 'POST', '/api/v1/integrations/bizzify/pull')->assertOk()->assertJsonPath('data.new', 2);
        $this->req($admin, 'POST', '/api/v1/integrations/bizzify/pull')->assertOk()->assertJsonPath('data.new', 0);
        $list = $this->req($admin, 'GET', '/api/v1/integrations/bizzify/suggestions')->json('data');
        $this->assertCount(2, $list);
        $this->assertSame($this->org['a1']->id, $list[0]['suggested_organization_id'], 'Organisation über den verknüpften Kontakt vorbelegt');
        $this->assertNull($list[1]['suggested_organization_id']);
        $count = fn () => $this->req($admin, 'GET', '/api/v1/devices')->json('meta.total') ?? count($this->req($admin, 'GET', '/api/v1/devices')->json('data'));
        $this->assertSame($before, $count(), 'es wird nichts automatisch angelegt');

        $accept = ['suggestion_id' => $list[0]['id'], 'organization_id' => $this->org['a1']->id, 'device_type_id' => $this->dev['a1']->device_type_id, 'site_id' => $this->dev['a1']->site_id];
        $this->req($this->user($this->a, SystemRole::CustomerAdmin, ['a1']), 'POST', '/api/v1/integrations/bizzify/suggestions/accept', $accept)->assertForbidden();
        $id = $this->req($admin, 'POST', '/api/v1/integrations/bizzify/suggestions/accept', $accept)->assertCreated()->json('data.device_id');
        $device = $this->req($admin, 'GET', "/api/v1/devices/$id")->assertOk()->json('data');
        $this->assertSame('BZ-1001', $device['serial_number']);
        $this->assertSame('Laser Pro', $device['name']);
        $this->assertSame('2026-05-01', $device['purchased_on']);
        $this->req($admin, 'POST', '/api/v1/integrations/bizzify/suggestions/accept', $accept)->assertNotFound();
        $this->req($admin, 'POST', '/api/v1/integrations/bizzify/suggestions/dismiss', ['suggestion_id' => $list[1]['id']])->assertOk();
        $this->assertSame([], $this->req($admin, 'GET', '/api/v1/integrations/bizzify/suggestions')->json('data'));
        $this->fake->down = true;
        $this->req($admin, 'POST', '/api/v1/integrations/bizzify/pull')->assertStatus(503);
    }

    public function test_rueckmeldung_mit_wiederholung_und_ohne_personendaten(): void
    {
        $admin = $this->eastcon();
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->req($admin, 'PUT', '/api/v1/integrations/bizzify/links', ['organization_id' => $this->org['a1']->id, 'external_id' => 'K-1'])->assertOk();
        $id = $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Geheimer Titel'])->assertCreated()->json('data.id');
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/assign", ['assignee_id' => $tech->id])->assertOk();
        foreach ([[$tech, 'in_progress'], [$tech, 'scheduled'], [$tech, 'in_work']] as [$u, $to]) {
            $this->req($u, 'POST', "/api/v1/service-requests/$id/transition", ['status' => $to])->assertOk();
        }
        $this->req($tech, 'POST', "/api/v1/service-requests/$id/work-orders", ['performed_on' => '2026-05-02', 'work_done' => 'Geheime Arbeit', 'duration_minutes' => 45])->assertCreated();
        $this->req($tech, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'review'])->assertOk();
        $this->assertSame(0, IntegrationOutbox::query()->withoutGlobalScopes()->count());
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'completed'])->assertOk();

        // Ausfall: vorgemerkt, später erneut
        $this->fake->down = true;
        $out = $this->req($admin, 'GET', '/api/v1/integrations/bizzify/outbox')->json('data');
        $this->assertCount(1, $out);
        $this->assertSame('pending', $out[0]['status']);
        $this->artisan('integrations:bizzify --outbox')->assertSuccessful();
        $out = $this->req($admin, 'GET', '/api/v1/integrations/bizzify/outbox')->json('data');
        $this->assertSame([1, 'pending'], [$out[0]['attempts'], $out[0]['status']]);
        $this->assertNotNull($out[0]['next_attempt_at']);
        $this->assertSame([], $this->fake->feedback);

        // wieder erreichbar: manuelle Wiederholung sendet genau einmal
        $this->fake->down = false;
        $this->req($admin, 'POST', '/api/v1/integrations/bizzify/outbox/retry')->assertOk()->assertJsonPath('data.sent', 1);
        $this->req($admin, 'POST', '/api/v1/integrations/bizzify/outbox/retry')->assertOk()->assertJsonPath('data.sent', 0);
        $this->assertCount(1, $this->fake->feedback);
        $p = $this->fake->feedback[0];
        $this->assertSame(['completed_on', 'contact_id', 'reference', 'serial_number', 'work_minutes'], collect($p)->keys()->sort()->values()->all());
        $this->assertSame(['K-1', 'SR-00001', 45], [$p['contact_id'], $p['reference'], $p['work_minutes']]);
        $json = json_encode($p);
        foreach (['Geheimer Titel', 'Geheime Arbeit', $customer->email, $customer->name, $tech->name] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        // nach Fehlschlägen bis zum Limit: sichtbar als fehlgeschlagen
        config(['integrations.bizzify.outbox_max_attempts' => 1]);
        $this->actingAsSystem();
        IntegrationOutbox::query()->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now()->subMinute()]);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->fake->down = true;
        $this->artisan('integrations:bizzify --outbox')->assertSuccessful();
        $this->assertSame('failed', $this->req($admin, 'GET', '/api/v1/integrations/bizzify/outbox')->json('data.0.status'));
    }

    public function test_http_client_wiederholt_bei_serverfehlern_protokolliert_ohne_inhalte_und_sendet_token_aus_der_umgebung(): void
    {
        $this->eastcon(false);
        $this->app->bind(BizzifyClient::class, HttpBizzifyClient::class);
        $this->app->forgetInstance(BizzifyClient::class);
        $client = app(BizzifyClient::class);
        Http::fake(['bizzify.test/*' => Http::sequence()->push([], 503)->push([], 503)->push(['data' => [['id' => 7, 'name' => 'Kunde X']]], 200)->push([], 401)]);
        $this->actingAsSystem();
        $this->context()->leaveSystem();
        $this->context()->runForTenant($this->a->id, function () use ($client) {
            $this->assertSame([['id' => '7', 'name' => 'Kunde X']], $client->contacts('Kunde'));
            $log = IntegrationLog::query()->where('status', 'ok')->first();
            $this->assertSame(['ok', 3, 'contacts'], [$log->status, $log->attempts, $log->operation]);
        });
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer test-token-not-real') && str_starts_with($r->url(), 'https://bizzify.test/api/contacts'));
        // Client-Fehler: keine Wiederholung
        $this->context()->runForTenant($this->a->id, function () use ($client) {
            try {
                $client->contacts('x');
                $this->fail('erwartet');
            } catch (BizzifyUnavailable $e) {
                $this->assertSame('http_401', $e->getMessage());
            }
            $log = IntegrationLog::query()->where('status', 'failed')->first();
            $this->assertSame(['failed', 1, 401], [$log->status, $log->attempts, $log->http_status]);
            $this->assertStringNotContainsString('test-token-not-real', json_encode($log->toArray()));
        });
    }
}
