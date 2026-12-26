<?php

namespace Tests\Feature\Retention;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\Device;
use App\Models\ErasureLog;
use App\Models\Organization;
use App\Models\RetentionLog;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserOrganization;
use App\Models\Warranty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-101: Aufbewahrungsfristen, Vertragsende mit Auslaufphase, Sperrvermerke und Löschung mit Nachweis. */
class RetentionTest extends TestCase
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

    private string $file = '';

    /** Arbeitet im Systemkontext (Testaufbau). */
    private function sys(callable $fn)
    {
        $this->actingAsSystem();
        try {
            return $fn();
        } finally {
            $this->context()->leaveSystem();
            $this->context()->clear();
        }
    }

    public function test_fristen_nur_im_eigenen_mandanten_und_innerhalb_der_grenzen(): void
    {
        $adminA = $this->user($this->a, SystemRole::TenantAdmin);
        $adminB = $this->user($this->b, SystemRole::TenantAdmin);
        $show = $this->req($adminA, 'GET', '/api/v1/settings/retention')->assertOk()->json('data');
        $this->assertSame(90, $show['notifications']['days']);
        $this->assertNull($show['service_requests']['days']);
        $this->req($adminA, 'PUT', '/api/v1/settings/retention', ['retention' => ['notifications' => 10]])->assertUnprocessable();
        $this->req($adminA, 'PUT', '/api/v1/settings/retention', ['retention' => ['notifications' => null]])->assertUnprocessable();
        $this->req($adminA, 'PUT', '/api/v1/settings/retention', ['retention' => ['unbekannt' => 100]])->assertUnprocessable();
        $this->req($adminA, 'PUT', '/api/v1/settings/retention', ['retention' => ['notifications' => 120, 'service_requests' => 730]])->assertOk()->assertJsonPath('data.notifications.days', 120);
        $this->assertSame(90, $this->req($adminB, 'GET', '/api/v1/settings/retention')->json('data.notifications.days'), 'anderer Mandant unberührt');
        $this->req($this->user($this->a, SystemRole::ServiceLead), 'PUT', '/api/v1/settings/retention', ['retention' => ['notifications' => 100]])->assertForbidden();
    }

    public function test_loeschjob_entfernt_nur_abgelaufene_betriebsdaten_je_mandant_und_protokolliert(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $adminB = $this->user($this->b, SystemRole::TenantAdmin);
        $this->sys(function () use ($admin, $adminB) {
            foreach ([[$admin, $this->a, 100], [$admin, $this->a, 10], [$adminB, $this->b, 100]] as [$u, $t, $age]) {
                $n = UserNotification::query()->create(['tenant_id' => $t->id, 'user_id' => $u->id, 'event' => 'x', 'category' => 'system', 'params' => [], 'link' => null, 'dedupe_key' => uniqid()]);
                $n->forceFill(['created_at' => now()->subDays($age)])->save();
            }
        });
        // Mandant B verlängert seine Frist: seine 100 Tage alte Benachrichtigung bleibt
        $this->req($adminB, 'PUT', '/api/v1/settings/retention', ['retention' => ['notifications' => 200]])->assertOk();
        $this->artisan('retention:run')->assertSuccessful();
        $left = $this->sys(fn () => UserNotification::query()->get()->groupBy('tenant_id')->map->count()->all());
        $this->assertSame(1, $left[$this->a->id], 'A: nur die 10 Tage alte bleibt');
        $this->assertSame(1, $left[$this->b->id], 'B: eigene längere Frist');
        $log = $this->sys(fn () => RetentionLog::query()->where('kind', 'notifications')->get());
        $this->assertSame(1, $log->count());
        $this->assertSame([$this->a->id, 1], [$log[0]->tenant_id, $log[0]->deleted]);
    }

    public function test_abgeschlossene_serviceanfragen_nach_frist_ausser_bei_offenem_garantiefall(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->req($admin, 'PUT', '/api/v1/settings/retention', ['retention' => ['service_requests' => 365]])->assertOk();
        [$old, $held, $fresh] = $this->sys(function () {
            $mk = fn (string $status, int $age) => ServiceRequest::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $this->org['a1']->id, 'device_id' => $this->dev['a1']->id, 'number' => random_int(1000, 99999999), 'title' => 'T', 'status' => $status, 'priority' => 'normal', 'closed_at' => now()->subDays($age)]);

            return [$mk('completed', 400), $mk('completed', 400), $mk('completed', 10)];
        });
        $this->req($admin, 'POST', "/api/v1/devices/{$this->dev['a1']->id}/warranties", ['starts_on' => '2026-01-01', 'ends_on' => '2030-01-01'])->assertCreated();
        $w = $this->req($admin, 'GET', "/api/v1/devices/{$this->dev['a1']->id}/warranties")->json('data.0.id');
        $this->req($admin, 'POST', "/api/v1/warranties/$w/claims", ['reported_on' => '2026-06-01', 'description' => 'Defekt', 'service_request_id' => $held->id])->assertCreated();
        $this->artisan('retention:run')->assertSuccessful();
        $ids = $this->sys(fn () => ServiceRequest::query()->pluck('id')->all());
        $this->assertNotContains($old->id, $ids);
        $this->assertContains($held->id, $ids, 'offener Garantiefall hält den Vorgang zurück');
        $this->assertContains($fresh->id, $ids);
        $this->assertSame(1, $this->sys(fn () => RetentionLog::query()->where('kind', 'service_requests')->value('blocked')));
    }

    /** Kunde mit allem Nötigen für die Löschung: stillgelegtes Gerät, abgeschlossene Anfrage, nur ihm zugeordneter Benutzer. */
    private function endedCustomer(bool $decommission = true): array
    {
        return $this->sys(function () use ($decommission) {
            $org = Organization::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Löschkunde GmbH']);
            $device = IsolationFixtures::device($this->a, $org);
            $device->forceFill(['decommissioned_on' => now()->toDateString()])->save();
            ServiceRequest::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'number' => random_int(1000, 99999999), 'title' => 'T', 'status' => 'completed', 'priority' => 'normal', 'closed_at' => now()]);
            [, $version] = IsolationFixtures::document($this->a, $org);
            Device::query()->where('organization_id', $org->id)->update(['decommissioned_on' => $decommission ? now()->toDateString() : null]);
            $this->file = $version->storage_path;
            $this->org['z'] = $org;

            return [$org, $device];
        });
    }

    public function test_vertragsende_schuetzt_vor_aenderungen_laesst_lesen_und_export_und_ist_widerrufbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        [$org, $device] = $this->endedCustomer(false);
        $this->req($admin, 'POST', "/api/v1/organizations/{$org->id}/end-contract", ['grace_days' => 5])->assertUnprocessable();
        $this->req($this->user($this->a, SystemRole::ServiceLead), 'POST', "/api/v1/organizations/{$org->id}/end-contract", [])->assertForbidden();
        $r = $this->req($admin, 'POST', "/api/v1/organizations/{$org->id}/end-contract", ['grace_days' => 30])->assertOk()->json('data');
        $this->assertNotNull($r['ended_at']);
        $this->req($admin, 'POST', "/api/v1/organizations/{$org->id}/end-contract", [])->assertUnprocessable();
        // Lesen und Export bleiben, Schreiben ist gesperrt
        $this->req($admin, 'GET', "/api/v1/devices/{$device->id}")->assertOk();
        $this->req($admin, 'POST', '/api/v1/exports/reports', ['type' => 'inventory'])->assertStatus(202);
        $this->req($admin, 'PATCH', "/api/v1/devices/{$device->id}", ['name' => 'Neu'])->assertForbidden();
        $this->req($admin, 'POST', '/api/v1/service-requests', ['device_id' => $device->id, 'title' => 'Neu'])->assertUnprocessable();
        $this->req($admin, 'POST', "/api/v1/organizations/{$org->id}/cancel-end")->assertOk()->assertJsonPath('data.ended_at', null);
        $this->req($admin, 'PATCH', "/api/v1/devices/{$device->id}", ['name' => 'Neu'])->assertOk();
    }

    public function test_loeschung_nur_nach_auslaufphase_ohne_sperrvermerk_und_mit_namensbestaetigung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        [$org, $device] = $this->endedCustomer();
        $customer = $this->sys(function () use ($org) {
            $u = User::factory()->create(['tenant_id' => $this->a->id, 'organization_scope' => OrganizationScope::Assigned, 'name' => 'Karl Kunde']);
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $org->id]);

            return $u;
        });
        $url = "/api/v1/organizations/{$org->id}";
        $this->req($admin, 'POST', "$url/erase", ['confirm_name' => 'Löschkunde GmbH'])->assertUnprocessable(); // nicht gemeldet
        $this->req($admin, 'POST', "$url/end-contract", ['grace_days' => 30])->assertOk();
        $this->req($admin, 'POST', "$url/erase", ['confirm_name' => 'Löschkunde GmbH'])->assertUnprocessable(); // Auslaufphase läuft
        $this->assertFalse($this->req($admin, 'GET', "$url/erasure-check")->json('data.can_erase'));

        Carbon::setTestNow(now()->addDays(31));
        // Sperrvermerk: aktives Gerät und laufende Garantie
        $this->sys(fn () => $device->forceFill(['decommissioned_on' => null])->save());
        $w = $this->sys(fn () => Warranty::query()->create(['tenant_id' => $this->a->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'kind' => 'manufacturer', 'starts_on' => '2026-01-01', 'ends_on' => '2035-01-01', 'warn_days' => 30]));
        $check = $this->req($admin, 'GET', "$url/erasure-check")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['active_devices', 'running_warranties'], array_column($check['blockers'], 'reason'));
        $this->assertFalse($check['can_erase']);
        $this->req($admin, 'POST', "$url/erase", ['confirm_name' => 'Löschkunde GmbH'])->assertUnprocessable();
        $this->sys(function () use ($device, $w) {
            $device->forceFill(['decommissioned_on' => now()->toDateString()])->save();
            $w->delete();
        });

        $this->assertTrue($this->req($admin, 'GET', "$url/erasure-check")->json('data.can_erase'));
        $this->req($admin, 'POST', "$url/erase", ['confirm_name' => 'falscher Name'])->assertUnprocessable()->assertJsonValidationErrors('confirm_name');
        $this->req($admin, 'POST', "$url/erase", ['confirm_name' => 'Löschkunde GmbH'])->assertOk();

        $this->sys(function () use ($org, $device, $customer) {
            $this->assertFalse(Organization::query()->withTrashed()->whereKey($org->id)->exists());
            $this->assertFalse(Device::query()->whereKey($device->id)->exists());
            $this->assertFalse(Storage::disk('local')->exists($this->file), 'Datei wurde entfernt');
            $this->assertSame(0, ServiceRequest::query()->where('organization_id', $org->id)->count());
            $c = User::query()->find($customer->id);
            $this->assertSame(UserStatus::Disabled, $c->status);
            $this->assertStringNotContainsString('Karl', $c->name);
            $log = ErasureLog::query()->where('subject_id', $org->id)->first();
            $this->assertSame(['organization', $this->a->id], [$log->subject_type, $log->tenant_id]);
            $this->assertGreaterThan(0, $log->summary['devices']);
            $this->assertStringNotContainsString('Karl', json_encode($log->summary));
            // andere Kunden und Mandanten unberührt
            $this->assertTrue(Device::query()->whereKey($this->dev['a1']->id)->exists());
        });
        Carbon::setTestNow();
    }

    public function test_bestehende_kundenloeschung_beachtet_sperrvermerke(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->req($admin, 'DELETE', "/api/v1/organizations/{$this->org['a1']->id}")->assertUnprocessable(); // aktives Gerät vorhanden
    }
}
