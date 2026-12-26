<?php

namespace Tests\Feature\Warranty;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\DeviceComponentLink;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-086: Garantien, Verlängerungen, Garantiefälle, Übergabe und Mandantentrennung. */
class WarrantyTest extends TestCase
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

    private function site(string $org): Site
    {
        $this->actingAsSystem();
        $s = Site::factory()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org[$org]->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $s;
    }

    public function test_garantie_ablauf_wird_als_frist_bewertet_und_verlaengerung_wird_angehaengt(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $d = $this->dev['a1']->id;
        $this->req($lead, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => '2026-06-01', 'ends_on' => '2026-01-01'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $this->req($lead, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => '2026-06-01'])->assertUnprocessable();
        $today = now()->toDateString();
        $soon = $this->req($lead, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->addDays(40)->toDateString(), 'provider' => 'Hersteller X', 'warn_days' => 90])->assertCreated()->assertJsonPath('data.status', 'soon')->json('data');
        $running = $this->req($lead, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => $today, 'duration_months' => 24, 'kind' => 'dealer'])->assertCreated()->assertJsonPath('data.status', 'ok')->json('data');
        $over = $this->req($lead, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => '2020-01-01', 'duration_months' => 12])->assertCreated()->assertJsonPath('data.status', 'overdue')->json('data');
        $this->assertSame(now()->addMonthsNoOverflow(24)->toDateString(), $running['ends_on']);

        // Ablauf steht in der Fristenbasis (Dashboard, Hinweise)
        $this->assertSame(1, $this->req($lead, 'GET', '/api/v1/dashboard')->json('data.counts.warranties_expiring'));
        $this->assertSame([$soon['id']], array_column($this->req($lead, 'GET', '/api/v1/warranties?status[]=soon')->json('data'), 'id'));

        // Verlängerung: nur über das bisherige Ende hinaus, wird angehängt, Original bleibt sichtbar
        $this->req($lead, 'POST', "/api/v1/warranties/{$soon['id']}/extensions", ['new_ends_on' => now()->addDays(10)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('new_ends_on');
        $long = now()->addYears(2)->toDateString();
        $ext = $this->req($lead, 'POST', "/api/v1/warranties/{$soon['id']}/extensions", ['new_ends_on' => $long, 'reason' => 'Servicevertrag'])->assertOk()->assertJsonPath('data.status', 'ok')->assertJsonPath('data.effective_ends_on', $long)->json('data');
        $this->assertSame(now()->addDays(40)->toDateString(), $ext['ends_on'], 'ursprüngliches Ende bleibt');
        $this->assertCount(1, $ext['extensions']);
        $this->assertSame(0, $this->req($lead, 'GET', '/api/v1/dashboard')->json('data.counts.warranties_expiring'));
        $this->assertNotNull($over['id']);
    }

    public function test_komponenten_haben_eigene_garantien(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $parent = $this->dev['a1']->id;
        $this->actingAsSystem();
        $child = IsolationFixtures::device($this->a, $this->org['a1']);
        DeviceComponentLink::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $child->organization_id, 'parent_device_id' => $parent, 'child_device_id' => $child->id, 'label' => 'Handstück', 'attached_at' => now()]);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->req($lead, 'POST', "/api/v1/devices/$parent/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24])->assertCreated();
        $this->req($lead, 'POST', "/api/v1/devices/{$child->id}/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 6])->assertCreated();
        $this->assertCount(1, $this->req($lead, 'GET', "/api/v1/devices/$parent/warranties")->json('data'));
        $this->assertCount(1, $this->req($lead, 'GET', "/api/v1/devices/{$child->id}/warranties")->json('data'));
    }

    public function test_garantiefall_dokumentiert_ohne_automatischen_anspruch(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $d = $this->dev['a1']->id;
        $w = $this->req($lead, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24])->assertCreated()->json('data.id');
        $this->req($lead, 'POST', "/api/v1/warranties/$w/claims", ['reported_on' => '2026-05-01'])->assertUnprocessable();
        $this->actingAsSystem();
        $other = ServiceRequest::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org['a2']->id, 'device_id' => $this->dev['a2']->id, 'number' => 9001, 'title' => 'x', 'status' => 'new', 'priority' => 'normal']);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->req($lead, 'POST', "/api/v1/warranties/$w/claims", ['reported_on' => '2026-05-01', 'description' => 'Display defekt', 'service_request_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('service_request_id');
        $c = $this->req($lead, 'POST', "/api/v1/warranties/$w/claims", ['reported_on' => '2026-05-01', 'description' => 'Display defekt'])->assertCreated()->assertJsonPath('data.status', 'open')->json('data');
        $this->assertStringContainsString('keinen automatischen Anspruch', $c['claim_notice']);
        $this->req($lead, 'PATCH', "/api/v1/warranty-claims/{$c['id']}", ['status' => 'accepted', 'decision_note' => 'Hersteller übernimmt'])->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->req($lead, 'PATCH', "/api/v1/warranty-claims/{$c['id']}", ['status' => 'rejected'])->assertUnprocessable();
        $this->req($lead, 'PATCH', "/api/v1/warranty-claims/{$c['id']}", ['status' => 'closed'])->assertOk();
        $detail = $this->req($lead, 'GET', "/api/v1/warranties/$w")->assertOk()->json('data');
        $this->assertSame(['closed'], array_column($detail['claims'], 'status'));
        $this->assertSame('Hersteller übernimmt', $detail['claims'][0]['decision_note']);
    }

    public function test_garantie_folgt_dem_geraet_bei_der_uebergabe(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->dev['a1']->id;
        $w = $this->req($admin, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 36, 'provider' => 'Hersteller'])->assertCreated()->json('data.id');
        $claim = $this->req($admin, 'POST', "/api/v1/warranties/$w/claims", ['reported_on' => '2026-02-01', 'description' => 'Fall'])->assertCreated()->json('data.id');
        $old = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $new = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $this->assertCount(1, $this->req($old, 'GET', '/api/v1/warranties')->json('data'));
        $this->req($admin, 'POST', "/api/v1/devices/$d/handover", ['target_organization_id' => $this->org['a2']->id, 'handover_date' => '2026-03-01', 'reason' => 'sale', 'site_id' => $this->site('a2')->id])->assertCreated();
        $this->assertSame([$w], array_column($this->req($new, 'GET', '/api/v1/warranties')->json('data'), 'id'));
        $this->assertSame([], $this->req($old, 'GET', '/api/v1/warranties')->json('data'));
        $this->req($old, 'GET', "/api/v1/warranties/$w")->assertNotFound();
        $this->assertSame([$claim], array_column($this->req($new, 'GET', "/api/v1/warranties/$w")->assertOk()->json('data.claims'), 'id'));
        $this->assertSame('2029-01-01', $this->req($new, 'GET', "/api/v1/warranties/$w")->json('data.ends_on'));
    }

    public function test_kunden_sehen_nur_eigene_garantien_und_mandanten_sind_getrennt(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $leadB = $this->user($this->b, SystemRole::ServiceLead);
        $c1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $w1 = $this->req($lead, 'POST', "/api/v1/devices/{$this->dev['a1']->id}/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24])->assertCreated()->json('data.id');
        $w2 = $this->req($lead, 'POST', "/api/v1/devices/{$this->dev['a2']->id}/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24])->assertCreated()->json('data.id');
        $wb = $this->req($leadB, 'POST', "/api/v1/devices/{$this->dev['b1']->id}/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24])->assertCreated()->json('data.id');
        $this->assertSame([$w1], array_column($this->req($c1, 'GET', '/api/v1/warranties')->json('data'), 'id'));
        $this->assertEqualsCanonicalizing([$w1, $w2], array_column($this->req($lead, 'GET', '/api/v1/warranties')->json('data'), 'id'));
        $this->assertSame([$wb], array_column($this->req($leadB, 'GET', '/api/v1/warranties')->json('data'), 'id'));
        $this->req($c1, 'GET', "/api/v1/warranties/$w2")->assertNotFound();
        $this->req($lead, 'GET', "/api/v1/warranties/$wb")->assertNotFound();
        // Kunden dürfen ansehen, aber nicht verwalten
        $this->req($c1, 'POST', "/api/v1/devices/{$this->dev['a1']->id}/warranties", ['starts_on' => '2026-01-01', 'duration_months' => 24])->assertForbidden();
        $this->req($c1, 'POST', "/api/v1/warranties/$w1/extensions", ['new_ends_on' => '2035-01-01'])->assertForbidden();
    }
}
