<?php

namespace Tests\Feature\Jobs;

use App\Jobs\TenantJob;
use App\Models\Organization;
use App\Models\Tenant;
use App\Tenancy\MissingTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class RecordingJob extends TenantJob
{
    public function handle(): void
    {
        Cache::put('job.seen', [
            'tenant' => $this->tenantId(),
            'orgs' => Organization::query()->orderBy('name')->pluck('name')->all(),
        ]);
    }
}

class FlakyJob extends TenantJob
{
    public function handle(): void
    {
        if (! Cache::get('job.fix')) {
            throw new \RuntimeException('Dienst nicht erreichbar');
        }
        Cache::put('job.done', $this->tenantId());
    }
}

class ReadingJob extends TenantJob
{
    public function handle(): void
    {
        Organization::query()->count();
    }
}

class TenantJobTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'cache.default' => 'array', 'jobs.tries' => 1]);
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        Organization::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Kunde A']);
        Organization::factory()->create(['tenant_id' => $this->b->id, 'name' => 'Kunde B']);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function work(): void
    {
        $this->context()->clear(); // der Worker kennt keinen Kontext aus dem Request
        Artisan::call('queue:work', ['--once' => true, '--sleep' => 0, '--tries' => 1]);
    }

    public function test_job_nutzt_den_mandantenkontext_des_absenders(): void
    {
        $this->actingInTenant($this->a);
        RecordingJob::dispatch();
        $this->assertSame(1, DB::table('jobs')->count());

        $this->work();

        $seen = Cache::get('job.seen');
        $this->assertSame($this->a->id, $seen['tenant']);
        $this->assertSame(['Kunde A'], $seen['orgs'], 'nur Daten des Mandanten A');
        $this->assertFalse($this->context()->hasTenant(), 'Kontext nach dem Job wieder leer');
    }

    public function test_zwei_mandanten_zwei_kontexte(): void
    {
        $this->actingInTenant($this->a);
        RecordingJob::dispatch();
        $this->actingInTenant($this->b);
        RecordingJob::dispatch();

        $this->work();
        $this->assertSame(['Kunde A'], Cache::get('job.seen')['orgs']);
        $this->work();
        $this->assertSame(['Kunde B'], Cache::get('job.seen')['orgs']);
    }

    public function test_ohne_kontext_beim_absenden_scheitert_der_datenzugriff(): void
    {
        $this->context()->clear();
        ReadingJob::dispatch();
        $this->work();

        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertStringContainsString(MissingTenantContext::class, DB::table('failed_jobs')->value('exception'));
    }

    public function test_fehlgeschlagener_job_wird_protokolliert_und_ist_wiederholbar(): void
    {
        $this->actingInTenant($this->a);
        FlakyJob::dispatch();
        $this->work();

        // Bei tries=1 landet der Job sofort in failed_jobs
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertStringContainsString('Dienst nicht erreichbar', DB::table('failed_jobs')->value('exception'));

        $this->assertSame(1, Artisan::call('jobs:health'), 'Alarm bei fehlgeschlagenen Jobs');
        Artisan::call('jobs:failed');
        $out = Artisan::output();
        $this->assertStringContainsString(FlakyJob::class, $out);
        $this->assertStringContainsString($this->a->id, $out, 'Mandant ist erkennbar');
        $this->assertStringNotContainsString('Kunde A', $out, 'keine Nutzdaten');

        Cache::put('job.fix', true);
        Artisan::call('queue:retry', ['id' => ['all']]);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->work();
        $this->assertSame($this->a->id, Cache::get('job.done'));
    }

    public function test_wiederholungsstrategie_ist_konfiguriert(): void
    {
        $job = new RecordingJob;
        config(['jobs.tries' => 4]);
        $this->assertSame(4, $job->tries());
        $this->assertSame([30, 120, 600], $job->backoff());
    }

    public function test_derselbe_schluessel_laeuft_nicht_parallel(): void
    {
        $this->actingInTenant($this->a);
        $one = new RecordingJob;
        $this->actingInTenant($this->b);
        $two = new RecordingJob;
        $this->assertNotSame($one->idempotencyKey(), $two->idempotencyKey());
        $this->assertCount(2, $one->middleware(), 'Kontext und Überlappungsschutz');
    }

    public function test_aufgaben_ueber_alle_mandanten_laufen_je_mandant(): void
    {
        $this->actingAsSystem();
        $suspended = Tenant::factory()->create(['status' => 'suspended']);
        $this->context()->leaveSystem();
        $this->context()->clear();

        $this->assertSame(2, RecordingJob::dispatchForEachTenant(), 'gesperrte Mandanten bleiben außen vor');
        $this->assertSame(2, DB::table('jobs')->count());
        $seen = [];
        for ($i = 0; $i < 2; $i++) {
            $this->work();
            $seen[] = Cache::get('job.seen')['tenant'];
        }
        $this->assertEqualsCanonicalizing([$this->a->id, $this->b->id], $seen);
        $this->assertNotContains($suspended->id, $seen);
    }

    public function test_health_meldet_rueckstau_und_alter(): void
    {
        $this->assertSame(0, Artisan::call('jobs:health'));
        config(['jobs.health.max_pending' => 1]);
        $this->actingInTenant($this->a);
        RecordingJob::dispatch();
        RecordingJob::dispatch();
        $this->assertSame(1, Artisan::call('jobs:health'));
        $this->assertStringContainsString('Rückstau', Artisan::output());

        config(['jobs.health.max_pending' => 100, 'jobs.health.max_age_minutes' => 5]);
        DB::table('jobs')->update(['available_at' => now()->subMinutes(30)->timestamp]);
        $this->assertSame(1, Artisan::call('jobs:health'));
        $this->assertStringContainsString('Worker', Artisan::output());
    }
}
