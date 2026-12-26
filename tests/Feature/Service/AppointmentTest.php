<?php

namespace Tests\Feature\Service;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Events\ServiceAppointmentChanged;
use App\Models\Device;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-084: Termine im Service – Vorschlag, Bestätigung, Konflikte und Mandantentrennung. */
class AppointmentTest extends TestCase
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

    public function test_vorschlag_bestaetigung_verschieben_absagen_mit_benachrichtigungsereignissen(): void
    {
        Event::fake([ServiceAppointmentChanged::class]);
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $id = $this->create($customer);
        $body = ['starts_at' => '2027-03-01T09:00:00+01:00', 'ends_at' => '2027-03-01T10:30:00+01:00', 'technician_id' => $tech->id, 'note' => 'Bitte Zugang melden'];
        $this->req($customer, 'POST', "/api/v1/service-requests/$id/appointments", $body)->assertForbidden();
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/appointments", ['starts_at' => '2027-03-01T10:00:00Z', 'ends_at' => '2027-03-01T09:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/appointments", array_merge($body, ['technician_id' => $customer->id]))->assertUnprocessable();
        $a = $this->req($lead, 'POST', "/api/v1/service-requests/$id/appointments", $body)->assertCreated()->assertJsonPath('data.status', 'proposed')->assertJsonPath('data.starts_at', '2027-03-01T08:00:00+00:00')->json('data');
        Event::assertDispatched(ServiceAppointmentChanged::class, fn ($e) => $e->change === 'proposed' && $e->serviceRequestId === $id);

        // Betreiber sieht den Vorschlag im Vorgang und bestätigt
        $this->assertSame([$a['id']], array_column($this->req($customer, 'GET', "/api/v1/service-requests/$id")->json('data.appointments'), 'id'));
        $this->req($customer, 'POST', "/api/v1/appointments/{$a['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->req($customer, 'POST', "/api/v1/appointments/{$a['id']}/confirm")->assertUnprocessable();
        Event::assertDispatched(ServiceAppointmentChanged::class, fn ($e) => $e->change === 'confirmed');

        // Verschieben setzt auf „vorgeschlagen“ zurück und benachrichtigt; Kunden dürfen nicht verschieben
        $this->req($customer, 'PATCH', "/api/v1/appointments/{$a['id']}", ['starts_at' => '2027-03-02T09:00:00Z', 'ends_at' => '2027-03-02T10:00:00Z'])->assertForbidden();
        $this->req($lead, 'PATCH', "/api/v1/appointments/{$a['id']}", ['starts_at' => '2027-03-02T09:00:00Z', 'ends_at' => '2027-03-02T10:00:00Z'])->assertOk()->assertJsonPath('data.status', 'proposed');
        Event::assertDispatched(ServiceAppointmentChanged::class, fn ($e) => $e->change === 'rescheduled');

        $this->req($customer, 'POST', "/api/v1/appointments/{$a['id']}/cancel", [])->assertUnprocessable();
        $this->req($customer, 'POST', "/api/v1/appointments/{$a['id']}/cancel", ['reason' => 'Praxis geschlossen'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        Event::assertDispatched(ServiceAppointmentChanged::class, fn ($e) => $e->change === 'cancelled');
        $this->req($lead, 'PATCH', "/api/v1/appointments/{$a['id']}", ['note' => 'x'])->assertUnprocessable();
        $this->assertSame([], $this->req($customer, 'GET', "/api/v1/service-requests/$id")->json('data.appointments'));
    }

    public function test_doppelbuchungen_eines_technikers_werden_angezeigt_aber_nicht_verhindert(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $other = $this->user($this->a, SystemRole::Technician);
        $one = $this->create($customer);
        $two = $this->create($customer);
        $slot = fn (string $from, string $to, string $who) => ['starts_at' => "2027-03-01T$from:00Z", 'ends_at' => "2027-03-01T$to:00Z", 'technician_id' => $who];
        $first = $this->req($lead, 'POST', "/api/v1/service-requests/$one/appointments", $slot('09:00', '10:00', $tech->id))->assertCreated()->assertJsonPath('data.conflicts', [])->json('data');
        $this->req($lead, 'POST', "/api/v1/service-requests/$two/appointments", $slot('10:00', '11:00', $tech->id))->assertCreated()->assertJsonPath('data.conflicts', []);
        $this->req($lead, 'POST', "/api/v1/service-requests/$two/appointments", $slot('09:30', '10:30', $other->id))->assertCreated()->assertJsonPath('data.conflicts', []);
        $clash = $this->req($lead, 'POST', "/api/v1/service-requests/$two/appointments", $slot('09:30', '10:15', $tech->id))->assertCreated()->json('data');
        $this->assertCount(2, $clash['conflicts'], 'überschneidet 09:00–10:00 und 10:00–11:00');
        $this->assertContains($first['id'], array_column($clash['conflicts'], 'id'));
        $this->req($lead, 'POST', "/api/v1/appointments/{$clash['id']}/cancel", ['reason' => 'Doppelt'])->assertOk()->assertJsonPath('data.conflicts', []);
        $this->req($lead, 'GET', "/api/v1/appointments/?technician_id={$tech->id}")->assertJsonCount(2, 'data');
        $this->req($customer, 'GET', '/api/v1/appointments')->assertOk();
        $customerView = $this->req($customer, 'GET', "/api/v1/service-requests/$one")->json('data.appointments.0');
        $this->assertSame([], $customerView['conflicts'], 'Disposition bleibt dem Service vorbehalten');
    }

    public function test_kunden_sehen_nur_eigene_termine_und_mandanten_sind_getrennt(): void
    {
        $c1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $c2 = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $leadB = $this->user($this->b, SystemRole::ServiceLead);
        $mk = function (User $by, string $dev, User $who) {
            $id = $this->create($by, $dev);

            return $this->req($who, 'POST', "/api/v1/service-requests/$id/appointments", ['starts_at' => '2027-03-05T09:00:00Z', 'ends_at' => '2027-03-05T10:00:00Z'])->assertCreated()->json('data.id');
        };
        $own = $mk($c1, 'a1', $lead);
        $other = $mk($c2, 'a2', $lead);
        $foreign = $mk($leadB, 'b1', $leadB);
        $this->assertSame([$own], array_column($this->req($c1, 'GET', '/api/v1/appointments')->json('data'), 'id'));
        $this->assertEqualsCanonicalizing([$own, $other], array_column($this->req($lead, 'GET', '/api/v1/appointments')->json('data'), 'id'));
        $this->assertSame([$foreign], array_column($this->req($leadB, 'GET', '/api/v1/appointments')->json('data'), 'id'));
        $this->req($c1, 'POST', "/api/v1/appointments/$other/confirm")->assertNotFound();
        $this->req($lead, 'POST', "/api/v1/appointments/$foreign/cancel", ['reason' => 'x'])->assertNotFound();
        $this->req($lead, 'GET', '/api/v1/appointments?from=2027-03-06T00:00:00Z')->assertJsonCount(0, 'data');
    }
}
