<?php

namespace Tests\Feature\Deadlines;

use App\Authorization\PermissionSync;
use App\DueDates\DeadlineEvaluator;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Events\DeadlineStatusChanged;
use App\Models\Device;
use App\Models\DueDate;
use App\Models\DueDateChange;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-072: gespeicherter Fristenstatus, stündliche Neubewertung, Statuswechsel-Ereignisse, Zeitzone je Standort. */
class DueDateTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $this->a->id, 'organization_scope' => OrganizationScope::All]);
        $u->roles()->attach(Role::query()->where('key', SystemRole::ServiceLead->value)->firstOrFail()->id);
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

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    /** Gerät mit Wartungsplan (Zeitregel 12 Monate, in Betrieb seit 6 Monaten): Fälligkeit in 6 Monaten. @return array{0: string, 1: string} Gerät, Plan */
    private function plan(): array
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org);
        $device->update(['commissioned_on' => now()->subMonths(6)->toDateString()]);
        $req = IsolationFixtures::deviceRequirement($device);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $planId = $this->api($this->lead(), 'POST', "/api/v1/devices/{$device->id}/maintenance-plans", ['deadline_requirement_id' => $req->id])->assertCreated()->json('data.id');

        return [$device->id, $planId];
    }

    private function rows(): Collection
    {
        $this->actingAsSystem();

        return DueDate::query()->get();
    }

    private function evaluate(): array
    {
        $this->actingAsSystem();

        return app(DeadlineEvaluator::class)->evaluateAll();
    }

    public function test_plan_speichert_den_fristenstatus_und_der_job_ist_idempotent(): void
    {
        Event::fake([DeadlineStatusChanged::class]);
        [$d, $p] = $this->plan();
        $row = $this->rows()->firstWhere('subject_id', $p);
        $this->assertSame('ok', $row->status);
        $this->assertSame(now()->addMonths(6)->toDateString(), $row->due_on->toDateString());
        $this->assertSame('maintenance', $row->kind);
        $this->assertSame($d, $row->device_id);
        // zweimal bewerten: keine neuen Wechsel, keine Ereignisse (ein erstes „in Ordnung“ benachrichtigt nicht)
        $this->evaluate();
        $this->evaluate();
        $this->assertSame(1, DueDateChange::query()->count());
        Event::assertNotDispatched(DeadlineStatusChanged::class);
        $this->assertSame(1, $this->rows()->count());
    }

    public function test_statuswechsel_erzeugt_genau_ein_ereignis(): void
    {
        Event::fake([DeadlineStatusChanged::class]);
        [, $p] = $this->plan();
        Carbon::setTestNow(now()->addMonths(6)->subDays(10));
        $this->evaluate();
        $this->evaluate();
        $this->assertSame('soon', $this->rows()->firstWhere('subject_id', $p)->status);
        Event::assertDispatchedTimes(DeadlineStatusChanged::class, 1);
        Carbon::setTestNow(now()->addDays(20));
        $this->evaluate();
        $this->evaluate();
        $row = $this->rows()->firstWhere('subject_id', $p);
        $this->assertSame('overdue', $row->status);
        $this->assertLessThan(0, $row->days_remaining);
        Event::assertDispatchedTimes(DeadlineStatusChanged::class, 2);
        Event::assertDispatched(DeadlineStatusChanged::class, fn ($e) => $e->from === 'soon' && $e->to === 'overdue' && $e->subjectId === $p);
        $this->actingAsSystem();
        $this->assertSame(['ok', 'soon', 'overdue'], DueDateChange::query()->orderBy('occurred_at')->orderBy('created_at')->pluck('to_status')->all());
    }

    public function test_tageswechsel_folgt_der_zeitzone_des_standorts(): void
    {
        [$d, $p] = $this->plan();
        $this->actingAsSystem();
        $due = DueDate::query()->where('subject_id', $p)->firstOrFail()->due_on->toDateString();
        // Fälligkeitstag, 12:30 UTC: in Berlin noch derselbe Tag, in Auckland (UTC+12/13) schon der Folgetag
        Carbon::setTestNow(Carbon::parse($due.' 12:30:00', 'UTC'));
        Device::query()->findOrFail($d)->site()->update(['timezone' => 'Europe/Berlin']);
        $this->evaluate();
        $berlin = DueDate::query()->where('subject_id', $p)->firstOrFail()->days_remaining;
        Device::query()->findOrFail($d)->site()->update(['timezone' => 'Pacific/Auckland']);
        $this->evaluate();
        $auckland = DueDate::query()->where('subject_id', $p)->firstOrFail();
        $this->assertSame('Pacific/Auckland', $auckland->timezone);
        $this->assertSame(0, $berlin);
        $this->assertSame(-1, $auckland->days_remaining, 'in Auckland ist der Tag schon weiter');
    }

    public function test_messmittel_kalibrierfrist_wird_gespeichert_und_entfaellt_bei_ausmusterung(): void
    {
        $lead = $this->lead();
        $i = $this->api($lead, 'POST', '/api/v1/instruments', ['name' => 'Manometer'])->assertCreated()->json('data.id');
        $this->assertSame('not_assessable', $this->rows()->firstWhere('subject_id', $i)->status);
        $this->api($lead, 'POST', "/api/v1/instruments/$i/calibrations", ['calibrated_on' => now()->toDateString(), 'result' => 'passed'])->assertCreated();
        $row = $this->rows()->firstWhere('subject_id', $i);
        $this->assertSame('ok', $row->status);
        $this->assertSame('calibration', $row->kind);
        $this->assertSame(now()->addYear()->toDateString(), $row->due_on->toDateString());
        Carbon::setTestNow(now()->addYear()->subDays(5));
        $this->evaluate();
        $this->assertSame('soon', $this->rows()->firstWhere('subject_id', $i)->status);
        $this->api($lead, 'POST', "/api/v1/instruments/$i/retire", ['retired_on' => now()->toDateString()])->assertOk();
        $this->assertNull($this->rows()->firstWhere('subject_id', $i));
    }

    public function test_inaktiver_plan_und_ausgemustertes_geraet_haben_keine_gespeicherte_frist(): void
    {
        [$d, $p] = $this->plan();
        $this->assertNotNull($this->rows()->firstWhere('subject_id', $p));
        $this->api($this->lead(), 'PATCH', "/api/v1/maintenance-plans/$p", ['active' => false])->assertOk();
        $this->assertNull($this->rows()->firstWhere('subject_id', $p));
        // erneut aktivieren; Außerbetriebnahme räumt der Job auf
        $this->api($this->lead(), 'PATCH', "/api/v1/maintenance-plans/$p", ['active' => true])->assertOk();
        $this->assertNotNull($this->rows()->firstWhere('subject_id', $p));
        $this->api($this->lead(), 'POST', "/api/v1/devices/$d/decommission", ['date' => now()->toDateString(), 'reason' => 'Test'])->assertOk();
        $r = $this->evaluate();
        $this->assertSame(1, $r['removed']);
        $this->assertNull($this->rows()->firstWhere('subject_id', $p));
    }

    public function test_gespeicherter_status_ist_mandantengetrennt(): void
    {
        $this->plan();
        $this->context()->clear();
        $this->actingAsSystem();
        $this->assertSame(1, DueDate::query()->count());
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->context()->set($this->b);
        $this->assertSame(0, DueDate::query()->count());
    }
}
