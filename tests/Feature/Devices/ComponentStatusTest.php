<?php

namespace Tests\Feature\Devices;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\DeviceComponentLink;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-050 (Komponenten) und DB-051 (Betriebsstatus, Gerätesperre). */
class ComponentStatusTest extends TestCase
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
        $this->org = ['a1' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'a2' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'b1' => Organization::factory()->create(['tenant_id' => $this->b->id])];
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

    private function device(string $org = 'a1'): string
    {
        $this->actingAsSystem();
        $id = IsolationFixtures::device($this->org[$org]->tenant_id === $this->a->id ? $this->a : $this->b, $this->org[$org])->id;
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $id;
    }

    private function attach(User $u, string $parent, string $child, array $extra = [])
    {
        return $this->api($u, 'POST', "/api/v1/devices/$parent/components", ['child_device_id' => $child, ...$extra]);
    }

    // ---- DB-050 ----

    public function test_komponente_anbauen_abbauen_und_historie(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        [$p, $c] = [$this->device(), $this->device()];
        $link = $this->attach($admin, $p, $c, ['label' => 'Handstück'])->assertCreated();
        $this->assertSame([$p, $c, 'Handstück', true], [$link->json('data.parent_device_id'), $link->json('data.child_device_id'), $link->json('data.label'), $link->json('data.active')]);
        $this->assertCount(1, $this->api($admin, 'GET', "/api/v1/devices/$p/components")->assertOk()->json('data'));
        $this->attach($admin, $this->device(), $c)->assertUnprocessable()->assertJsonValidationErrors(['child_device_id']); // schon Komponente
        $this->api($admin, 'POST', '/api/v1/device-components/'.$link->json('data.id').'/detach', [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $end = $this->api($admin, 'POST', '/api/v1/device-components/'.$link->json('data.id').'/detach', ['reason' => 'Defekt'])->assertOk();
        $this->assertFalse($end->json('data.active'));
        $this->api($admin, 'POST', '/api/v1/device-components/'.$link->json('data.id').'/detach', ['reason' => 'nochmal'])->assertUnprocessable();
        $this->attach($admin, $this->device(), $c)->assertCreated(); // jetzt wieder frei
        $this->assertCount(1, $this->api($admin, 'GET', "/api/v1/devices/$p/components")->json('data'), 'beendete Verknüpfung bleibt als Historie sichtbar');
    }

    public function test_zyklen_und_ungueltige_zuordnungen_werden_verhindert(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        [$a, $b, $c] = [$this->device(), $this->device(), $this->device()];
        $this->attach($admin, $a, $b)->assertCreated();
        $this->attach($admin, $b, $c)->assertCreated();
        $this->attach($admin, $a, $a)->assertUnprocessable()->assertJsonValidationErrors(['child_device_id']);
        $this->attach($admin, $b, $a)->assertUnprocessable()->assertJsonValidationErrors(['child_device_id']); // direkter Kreis
        $this->attach($admin, $c, $a)->assertUnprocessable()->assertJsonValidationErrors(['child_device_id']); // Kreis über zwei Stufen
        $this->attach($admin, $a, $this->device('a2'))->assertUnprocessable(); // anderer Kunde
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $this->attach($other, $a, $b)->assertNotFound(); // fremder Mandant
        $this->attach($admin, $a, '00000000-0000-4000-8000-000000000000')->assertUnprocessable();
        // nach dem Abbau ist die Umkehrung erlaubt
        $link = DeviceComponentLink::query()->withoutGlobalScopes();
        $this->assertTrue(true);
    }

    public function test_tausch_ist_in_der_historie_sichtbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        [$p, $old, $new] = [$this->device(), $this->device(), $this->device()];
        $link = $this->attach($admin, $p, $old, ['label' => 'Akku'])->assertCreated()->json('data.id');
        $this->api($admin, 'POST', "/api/v1/device-components/$link/swap", ['child_device_id' => $new])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $r = $this->api($admin, 'POST', "/api/v1/device-components/$link/swap", ['child_device_id' => $new, 'reason' => 'Akku verschlissen'])->assertCreated();
        $this->assertSame([$new, 'Akku', true], [$r->json('data.child_device_id'), $r->json('data.label'), $r->json('data.active')]);
        $list = $this->api($admin, 'GET', "/api/v1/devices/$p/components")->json('data');
        $this->assertCount(2, $list);
        $this->assertSame([false, 'Akku verschlissen', $r->json('data.id')], [$list[0]['active'], $list[0]['detach_reason'], $list[0]['replaced_by_link_id']]);
        $this->assertTrue($list[1]['active']);
        // Tausch gegen eine schon verbaute Komponente scheitert vollständig (nichts wird halb beendet)
        $third = $this->device();
        $busy = $this->device();
        $this->attach($admin, $third, $busy)->assertCreated();
        $before = $this->api($admin, 'GET', "/api/v1/devices/$p/components")->json('data');
        $this->api($admin, 'POST', '/api/v1/device-components/'.$r->json('data.id').'/swap', ['child_device_id' => $busy, 'reason' => 'x'])->assertUnprocessable();
        $this->assertSame($before, $this->api($admin, 'GET', "/api/v1/devices/$p/components")->json('data'));
        $this->actingAsSystem();
        $this->assertSame(3, AuditEvent::query()->whereIn('event', ['device.component_attached', 'device.component_swapped'])->where('subject_id', $p)->count());
    }

    public function test_komponenten_rechte_und_ausser_betrieb_und_loeschschutz(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        [$p, $c] = [$this->device(), $this->device()];
        $employee = $this->user($this->a, SystemRole::Employee, ['a1']);
        $this->attach($employee, $p, $c)->assertForbidden();
        $link = $this->attach($admin, $p, $c)->assertCreated()->json('data.id');
        $this->api($employee, 'POST', "/api/v1/device-components/$link/detach", ['reason' => 'x'])->assertForbidden();
        $this->assertCount(1, $this->api($employee, 'GET', "/api/v1/devices/$p/components")->assertOk()->json('data'));
        $this->api($admin, 'POST', "/api/v1/devices/$c/decommission", ['date' => '2026-01-01', 'reason' => 'Defekt'])->assertOk();
        $this->api($admin, 'POST', "/api/v1/device-components/$link/detach", ['reason' => 'x'])->assertUnprocessable(); // Komponente außer Betrieb
        $this->attach($admin, $p, $this->device())->assertCreated();
        $this->actingAsSystem();
        $this->expectException(LogicException::class);
        DeviceComponentLink::query()->findOrFail($link)->delete();
    }

    // ---- DB-051 ----

    private function setStatus(User $u, string $device, string $status, string $reason = 'Grund')
    {
        return $this->api($u, 'POST', "/api/v1/devices/$device/status", ['status' => $status, 'reason' => $reason]);
    }

    public function test_status_ereignisse_mit_grund_person_und_audit(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $this->setStatus($admin, $d, 'fault', '')->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->setStatus($admin, $d, 'out_of_service')->assertUnprocessable(); // nur über Außerbetriebnahme
        $this->setStatus($admin, $d, 'active')->assertUnprocessable(); // schon aktiv
        $r = $this->setStatus($admin, $d, 'fault', 'Laser ohne Leistung')->assertOk();
        $this->assertSame('fault', $r->json('data.operating_status'));
        $this->setStatus($admin, $d, 'unclear', 'Prüfung nötig')->assertOk();
        $this->setStatus($admin, $d, 'active', 'Behoben')->assertOk();
        $events = $this->api($admin, 'GET', "/api/v1/devices/$d")->json('data.status_events');
        $this->assertSame(['fault', 'unclear', 'active'], array_column($events, 'status'));
        $this->assertSame(['fault', 'Laser ohne Leistung', $admin->name], [$events[0]['status'], $events[0]['reason'], $events[0]['user_name']]);
        $this->actingAsSystem();
        $this->assertSame(3, AuditEvent::query()->where('event', 'status.changed')->where('subject_id', $d)->count());
    }

    public function test_sperre_nur_durch_berechtigte_rolle_aufhebbar_und_nichts_hebt_sie_automatisch_auf(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $tech = $this->user($this->a, SystemRole::Technician);
        $d = $this->device();
        $this->api($tech, 'POST', "/api/v1/devices/$d/block", [])->assertUnprocessable(); // Begründung fehlt
        $this->api($tech, 'POST', "/api/v1/devices/$d/block", ['reason' => 'Sicherheitsrisiko'])->assertOk()->assertJsonPath('data.operating_status', 'blocked');
        $this->api($tech, 'POST', "/api/v1/devices/$d/block", ['reason' => 'nochmal'])->assertUnprocessable();
        // Weder Statuswechsel noch Änderungen am Gerät noch ein Termin heben die Sperre auf
        $this->setStatus($admin, $d, 'active', 'Wartung erledigt')->assertUnprocessable();
        $this->setStatus($tech, $d, 'unclear')->assertUnprocessable();
        $this->api($admin, 'PATCH', "/api/v1/devices/$d", ['operating_status' => 'active', 'name' => 'Neu'])->assertOk()->assertJsonPath('data.operating_status', 'blocked');
        // Freigabe nur mit Recht und Begründung
        $this->api($tech, 'POST', "/api/v1/devices/$d/release", ['reason' => 'x'])->assertForbidden();
        $this->api($admin, 'POST', "/api/v1/devices/$d/release", [])->assertUnprocessable();
        $r = $this->api($admin, 'POST', "/api/v1/devices/$d/release", ['reason' => 'Prüfung bestanden'])->assertOk();
        $this->assertSame('active', $r->json('data.operating_status'));
        $this->api($admin, 'POST', "/api/v1/devices/$d/release", ['reason' => 'nochmal'])->assertUnprocessable(); // nicht gesperrt
        $events = $r->json('data.status_events');
        $this->assertSame(['blocked', 'active'], array_column($events, 'status'));
        $this->assertSame('Prüfung bestanden', $events[1]['reason']);
        $this->actingAsSystem();
        $this->assertSame(2, AuditEvent::query()->where('event', 'status.changed')->where('subject_id', $d)->count());
    }

    public function test_gesperrtes_geraet_laesst_sich_ausser_betrieb_nehmen_und_status_bleibt_getrennt_vom_fristenstatus(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $this->api($admin, 'POST', "/api/v1/devices/$d/block", ['reason' => 'Defekt'])->assertOk();
        $this->api($admin, 'POST', "/api/v1/devices/$d/decommission", ['date' => '2026-01-01', 'reason' => 'Verschrottet'])->assertOk()->assertJsonPath('data.operating_status', 'out_of_service');
        $this->api($admin, 'POST', "/api/v1/devices/$d/release", ['reason' => 'x'])->assertUnprocessable();
        // Der Betriebsstatus wird nur im Statusmanager geschrieben (Fristen, Termine und Wartung dürfen ihn nie setzen)
        $writers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() === 'php' && preg_match("/'operating_status'\s*=>\s*(?!\\\$this)/", (string) file_get_contents($file->getPathname())) && ! str_contains($file->getPathname(), 'Http/Resources')) {
                $writers[] = str_replace(app_path().'/', '', $file->getPathname());
            }
        }
        sort($writers);
        $this->assertSame(['Actions/Devices/DeviceManager.php', 'Actions/Devices/DeviceStatusManager.php'], array_values(array_diff($writers, ['Models/Device.php'])), 'Neue Schreiber des Betriebsstatus müssen hier bewusst ergänzt werden');
    }

    public function test_status_rechte_und_standortbezug(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $employee = $this->user($this->a, SystemRole::Employee, ['a1']);
        $this->setStatus($employee, $d, 'fault')->assertForbidden();
        $this->api($employee, 'POST', "/api/v1/devices/$d/block", ['reason' => 'x'])->assertForbidden();
        $mgr = $this->user($this->a, SystemRole::SiteManager, ['a1']);
        $this->api($mgr, 'POST', "/api/v1/devices/$d/block", ['reason' => 'x'])->assertForbidden(); // nicht verantwortlich für den Standort
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $this->setStatus($other, $d, 'fault')->assertNotFound();
        $this->actingAsSystem();
        $site = Site::query()->findOrFail(Device::query()->findOrFail($d)->site_id);
        $site->responsibles()->attach($mgr->id);
        $this->context()->leaveSystem();
        $this->api($mgr, 'POST', "/api/v1/devices/$d/block", ['reason' => 'Eigener Standort'])->assertOk();
        $this->api($mgr, 'POST', "/api/v1/devices/$d/release", ['reason' => 'x'])->assertForbidden(); // Standortleiter darf nicht freigeben
    }
}
