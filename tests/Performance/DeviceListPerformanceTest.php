<?php

namespace Tests\Performance;

use App\Enums\OrganizationScope;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/**
 * DB-103: Messung der Geräteliste mit Filter bei grosser Datenmenge. Läuft NUR mit PERF_DEVICES=<Anzahl> (sonst übersprungen),
 * am aussagekräftigsten gegen MariaDB (DB_CONNECTION=mariadb …). Ausgabe: Median und 95. Perzentil je Abfrage in Millisekunden.
 * Aufruf: PERF_DEVICES=50000 php artisan test tests/Performance
 * Hinweis: Die Anfragen laufen nacheinander im selben Prozess (keine echte Gleichzeitigkeit); siehe docs/qualitaet/performance.md.
 */
class DeviceListPerformanceTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_geraeteliste_mit_filter_unter_500_ms_im_median(): void
    {
        $count = (int) env('PERF_DEVICES', 0);
        if ($count < 1) {
            $this->markTestSkipped('PERF_DEVICES nicht gesetzt');
        }
        config(['security.rate_limits.api' => 1000000]);
        $this->artisan('permissions:sync');
        $this->actingAsSystem();
        $tenant = Tenant::factory()->create();
        $orgs = Organization::factory()->count(20)->create(['tenant_id' => $tenant->id]);
        $seed = IsolationFixtures::device($tenant, $orgs[0]);
        $types = [$seed->device_type_id];
        $now = now()->toDateTimeString();
        $statuses = ['active', 'active', 'active', 'fault', 'out_of_service'];
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $org = $orgs[$i % 20];
            $rows[] = [
                'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'site_id' => $seed->site_id,
                'device_type_id' => $types[0], 'device_type_version_id' => $seed->device_type_version_id,
                'name' => 'Gerät '.str_pad((string) $i, 6, '0', STR_PAD_LEFT), 'serial_number' => 'SN-'.$i, 'serial_normalized' => 'SN'.$i,
                'inventory_number' => 'INV-'.$i, 'operating_status' => $statuses[$i % 5], 'incomplete' => $i % 17 === 0, 'content_language' => 'de',
                'created_at' => $now, 'updated_at' => $now,
            ];
            if (count($rows) === 1000) {
                DB::table('devices')->insert($rows);
                $rows = [];
            }
        }
        $rows && DB::table('devices')->insert($rows);
        $this->context()->leaveSystem();
        $this->context()->clear();

        $admin = $this->actingAsSystemUser($tenant);
        $cases = [
            'Liste, Seite 1' => '/api/v1/devices',
            'Filter Betriebsstatus' => '/api/v1/devices?operating_status=fault',
            'Filter Kunde + Status, sortiert nach Name' => '/api/v1/devices?organization_id='.$orgs[3]->id.'&operating_status=active&sort=name',
            'Textsuche Seriennummer' => '/api/v1/devices?q=SN-4242',
            'Filter unvollständig' => '/api/v1/devices?incomplete=1',
            'Seite 100' => '/api/v1/devices?page=100&per_page=25',
        ];
        $report = [];
        foreach ($cases as $label => $uri) {
            $times = [];
            for ($n = 0; $n < 15; $n++) {
                $this->flushSession();
                $this->app['auth']->forgetGuards();
                $this->context()->clear();
                $t = hrtime(true);
                $this->actingAs($admin->fresh(), 'web')->getJson($uri)->assertOk();
                $times[] = (hrtime(true) - $t) / 1e6;
            }
            sort($times);
            $report[$label] = ['median' => round($times[7], 1), 'p95' => round($times[13], 1)];
        }
        fwrite(STDERR, "\nDB-103 Messung: $count Geräte, ".DB::connection()->getDriverName()."\n");
        foreach ($report as $label => $r) {
            fwrite(STDERR, sprintf("  %-45s Median %7.1f ms   p95 %7.1f ms\n", $label, $r['median'], $r['p95']));
        }
        foreach ($report as $label => $r) {
            $this->assertLessThan(500, $r['median'], "$label: Median über 500 ms");
        }
    }

    private function actingAsSystemUser(Tenant $tenant): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $tenant->id, 'organization_scope' => OrganizationScope::All]);
        $u->roles()->attach(Role::query()->where('key', 'tenant_admin')->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $u;
    }
}
