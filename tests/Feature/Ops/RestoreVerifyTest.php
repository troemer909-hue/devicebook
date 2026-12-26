<?php

namespace Tests\Feature\Ops;

use App\Models\Organization;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-106: Prüfung einer wiederhergestellten Datenbank samt Dateien erkennt Vollständigkeit und Lücken. */
class RestoreVerifyTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_vollstaendige_wiederherstellung_ist_ok_fehlende_datei_wird_gemeldet(): void
    {
        $this->actingAsSystem();
        $tenant = Tenant::factory()->create();
        $org = Organization::factory()->create(['tenant_id' => $tenant->id]);
        [, $version] = IsolationFixtures::document($tenant, $org);
        $dir = sys_get_temp_dir().'/restore-'.uniqid();
        mkdir($dir.'/'.dirname($version->storage_path), 0777, true);
        copy(Storage::disk('local')->path($version->storage_path), $dir.'/'.$version->storage_path);

        $this->artisan('restore:verify', ['--connection' => config('database.default'), '--files' => $dir])->assertSuccessful();

        unlink($dir.'/'.$version->storage_path);
        $this->artisan('restore:verify', ['--connection' => config('database.default'), '--files' => $dir])->assertFailed();
        $this->artisan('restore:verify')->assertExitCode(2);
    }
}
