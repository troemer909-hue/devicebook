<?php

namespace Tests\Feature\Maintenance;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Calibration;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-068: Messmittel und Kalibrierung. */
class InstrumentTest extends TestCase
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
        $this->org['a1'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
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

    private function api(User $user, string $method, string $uri, array $data = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $user->unsetRelation('tenant');
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    private function make(User $u, string $name = 'Manometer M1', array $extra = [])
    {
        return $this->api($u, 'POST', '/api/v1/instruments', ['name' => $name, 'serial_number' => 'SN-1', ...$extra]);
    }

    private function calibrate(User $u, string $id, string $on, array $extra = [])
    {
        return $this->api($u, 'POST', "/api/v1/instruments/$id/calibrations", ['calibrated_on' => $on, 'result' => 'passed', ...$extra]);
    }

    public function test_anlegen_und_aendern(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $r = $this->make($lead)->assertCreated()->assertJsonPath('data.calibration_interval_months', 12)->assertJsonPath('data.calibration.status', 'not_assessable')->assertJsonPath('data.calibration.reason', 'none');
        $id = $r->json('data.id');
        $this->api($lead, 'PATCH', "/api/v1/instruments/$id", ['calibration_interval_months' => 6, 'notes' => 'Werkstatt'])->assertOk()->assertJsonPath('data.calibration_interval_months', 6);
        $this->make($lead, '')->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->make($lead, 'X', ['calibration_interval_months' => 0])->assertUnprocessable()->assertJsonValidationErrors(['calibration_interval_months']);
        $this->make($lead, 'Y', ['device_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors(['device_id']);
        // Messmittel gehören dem Servicebetrieb: Kunden haben keinen Zugriff, Techniker dürfen nur lesen
        $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a1']), 'GET', "/api/v1/instruments/$id")->assertForbidden();
        $this->api($this->user($this->a, SystemRole::Technician), 'GET', "/api/v1/instruments/$id")->assertOk();
        $this->api($this->user($this->a, SystemRole::Technician), 'PATCH', "/api/v1/instruments/$id", ['notes' => 'x'])->assertForbidden();
    }

    public function test_liste_und_mandantentrennung(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $id = $this->make($lead, 'Eigenes')->json('data.id');
        $names = fn (User $u, string $q = '') => array_column($this->api($u, 'GET', '/api/v1/instruments'.$q)->assertOk()->json('data'), 'name');
        $this->assertSame(['Eigenes'], $names($lead));
        $this->assertSame([], $names($this->user($this->b, SystemRole::TenantAdmin)));
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/instruments/$id")->assertNotFound();
        $this->api($lead, 'POST', "/api/v1/instruments/$id/retire")->assertOk();
        $this->assertSame([], $names($lead));
        $this->assertSame(['Eigenes'], $names($lead, '?with_retired=1'));
    }

    public function test_kalibrierfrist_ueber_die_fristberechnung_und_status(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $id = $this->make($lead, 'Waage', ['calibration_interval_months' => 12, 'warn_days' => 30])->json('data.id');
        // ohne Ablaufdatum aus dem Intervall
        $on = now()->subMonths(6)->toDateString();
        $c = $this->calibrate($lead, $id, $on, ['certificate_number' => 'K-1', 'laboratory' => 'Labor Nord'])->assertCreated();
        $this->assertSame(now()->subMonths(6)->addMonths(12)->toDateString(), $c->json('data.valid_until'));
        $s = $this->api($lead, 'GET', "/api/v1/instruments/$id")->json('data.calibration');
        $this->assertSame('ok', $s['status']);
        $this->assertSame($c->json('data.valid_until'), $s['valid_until']);
        // Frist in Kürze: Zertifikat nennt ein eigenes Ablaufdatum
        $this->calibrate($lead, $id, now()->subDay()->toDateString(), ['valid_until' => now()->addDays(10)->toDateString()])->assertCreated();
        $this->assertSame('soon', $this->api($lead, 'GET', "/api/v1/instruments/$id")->json('data.calibration.status'));
        // abgelaufen
        $id2 = $this->make($lead, 'Alt')->json('data.id');
        $this->calibrate($lead, $id2, now()->subYears(2)->toDateString())->assertCreated();
        $this->assertSame('overdue', $this->api($lead, 'GET', "/api/v1/instruments/$id2")->json('data.calibration.status'));
        $this->assertSame('expired', $this->api($lead, 'GET', "/api/v1/instruments/$id2")->json('data.calibration.reason'));
        // durchgefallene Kalibrierung gilt nicht, auch wenn die Frist läuft
        $id3 = $this->make($lead, 'Defekt')->json('data.id');
        $this->calibrate($lead, $id3, now()->toDateString(), ['result' => 'failed'])->assertCreated();
        $this->assertSame('failed', $this->api($lead, 'GET', "/api/v1/instruments/$id3")->json('data.calibration.reason'));
        // Prüfungen der Eingabe und Verlauf
        $this->calibrate($lead, $id, now()->addDay()->toDateString())->assertUnprocessable()->assertJsonValidationErrors(['calibrated_on']);
        $this->calibrate($lead, $id, now()->toDateString(), ['valid_until' => now()->subDay()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors(['valid_until']);
        $this->calibrate($lead, $id, now()->toDateString(), ['result' => 'gut'])->assertUnprocessable()->assertJsonValidationErrors(['result']);
        $this->assertCount(2, $this->api($lead, 'GET', "/api/v1/instruments/$id/calibrations")->assertOk()->json('data'));
        // Verlauf ist unveränderlich
        $this->actingAsSystem();
        try {
            Calibration::query()->firstOrFail()->update(['result' => 'failed']);
            $this->fail('Kalibrierung darf nicht änderbar sein');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
        // außer Betrieb: keine Kalibrierung mehr
        $this->api($lead, 'POST', "/api/v1/instruments/$id/retire")->assertOk();
        $this->api($lead, 'POST', "/api/v1/instruments/$id/retire")->assertUnprocessable();
        $this->calibrate($lead, $id, now()->toDateString())->assertUnprocessable();
    }

    public function test_einsatz_mit_abgelaufener_kalibrierung_wird_markiert(): void
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org['a1']);
        $device->update(['commissioned_on' => now()->subMonths(6)->toDateString()]);
        $req = IsolationFixtures::deviceRequirement($device);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $this->api($lead, 'POST', "/api/v1/devices/$device->id/maintenance-plans", ['deadline_requirement_id' => $req->id])->assertCreated();
        $task = $this->api($lead, 'GET', '/api/v1/maintenance-tasks')->json('data.0.id');
        $good = $this->make($lead, 'Gültig')->json('data.id');
        $this->calibrate($lead, $good, now()->subMonth()->toDateString())->assertCreated();
        $old = $this->make($lead, 'Abgelaufen')->json('data.id');
        $this->calibrate($lead, $old, now()->subYears(3)->toDateString())->assertCreated();
        $never = $this->make($lead, 'Nie kalibriert')->json('data.id');
        $r = $this->api($tech, 'POST', "/api/v1/maintenance-tasks/$task/complete", ['completed_on' => now()->toDateString(), 'instrument_ids' => [$good, $old, $never]])->assertOk()->assertJsonPath('data.instrument_warnings', 2);
        $byName = collect($r->json('data.instruments'))->keyBy('name');
        $this->assertTrue($byName['Gültig']['calibration_valid']);
        $this->assertSame('expired', $byName['Abgelaufen']['reason']);
        $this->assertFalse($byName['Nie kalibriert']['calibration_valid']);
        $this->assertSame('none', $byName['Nie kalibriert']['reason']);
        // Kunden sehen die Markierung, aber keine Namen des Servicebetriebs
        $c = $this->api($this->user($this->a, SystemRole::CustomerAdmin, ['a1']), 'GET', "/api/v1/maintenance-tasks/$task")->assertOk()->json('data');
        $this->assertSame(2, $c['instrument_warnings']);
        $this->assertArrayNotHasKey('instruments', $c);
    }

    public function test_unbekanntes_oder_ausgemustertes_messmittel_wird_abgelehnt(): void
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org['a1']);
        $device->update(['commissioned_on' => now()->subMonths(6)->toDateString()]);
        $req = IsolationFixtures::deviceRequirement($device);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $this->api($lead, 'POST', "/api/v1/devices/$device->id/maintenance-plans", ['deadline_requirement_id' => $req->id])->assertCreated();
        $task = $this->api($lead, 'GET', '/api/v1/maintenance-tasks')->json('data.0.id');
        $foreign = $this->make($this->user($this->b, SystemRole::TenantAdmin), 'Fremd')->json('data.id');
        $this->api($lead, 'POST', "/api/v1/maintenance-tasks/$task/complete", ['completed_on' => now()->toDateString(), 'instrument_ids' => [$foreign]])->assertUnprocessable()->assertJsonValidationErrors(['instrument_ids']);
        $this->assertSame('open', $this->api($lead, 'GET', "/api/v1/maintenance-tasks/$task")->json('data.status'), 'ein abgelehntes Messmittel schließt die Aufgabe nicht');
    }
}
