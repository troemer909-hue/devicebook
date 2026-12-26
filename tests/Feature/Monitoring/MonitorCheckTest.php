<?php

namespace Tests\Feature\Monitoring;

use App\Monitoring\HealthChecks;
use App\Tenancy\QueueInspector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** DB-105: Betriebsprüfung mit Alarm bei gestopptem Worker, vollem Speicher, totem Scheduler, ablaufendem Zertifikat und hoher Fehlerrate. */
class MonitorCheckTest extends TestCase
{
    use RefreshDatabase;

    private function statuses(): array
    {
        return collect(app(HealthChecks::class)->all())->pluck('status', 'name')->all();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['monitoring.errors_per_hour' => 100000]); // das echte Protokoll dieses Rechners soll die Tests nicht beeinflussen
    }

    private function heartbeat(): void
    {
        Cache::forever(HealthChecks::HEARTBEAT_KEY, time());
    }

    public function test_gesunder_betrieb_ergibt_exitcode_null(): void
    {
        $this->heartbeat();
        config(['monitoring.disk_min_free_percent' => 0, 'monitoring.errors_per_hour' => 100000]);
        $this->artisan('monitor:check')->assertSuccessful();
        $this->assertSame('skipped', $this->statuses()['certificate']);
    }

    public function test_alarm_bei_gestopptem_worker(): void
    {
        $this->heartbeat();
        config(['monitoring.disk_min_free_percent' => 0]);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time() - 3600, 'created_at' => time() - 3600]);
        $this->artisan('monitor:check')->assertFailed();
        $this->assertSame('alarm', $this->statuses()['queue']);
    }

    public function test_alarm_bei_vollem_speicher(): void
    {
        $this->heartbeat();
        config(['monitoring.disk_min_free_percent' => 101]);
        $this->artisan('monitor:check')->assertFailed();
        $this->assertSame('alarm', $this->statuses()['disk']);
    }

    public function test_alarm_ohne_oder_mit_altem_herzschlag_des_schedulers(): void
    {
        config(['monitoring.disk_min_free_percent' => 0]);
        Cache::forget(HealthChecks::HEARTBEAT_KEY);
        $this->assertSame('alarm', $this->statuses()['scheduler']);
        Cache::forever(HealthChecks::HEARTBEAT_KEY, time() - 3600);
        $this->assertSame('alarm', $this->statuses()['scheduler']);
        $this->heartbeat();
        $this->assertSame('ok', $this->statuses()['scheduler']);
    }

    public function test_zertifikat_laeuft_bald_ab(): void
    {
        config(['monitoring.tls_host' => 'example.test', 'monitoring.tls_warn_days' => 21]);
        foreach ([[10, 'alarm'], [90, 'ok'], [null, 'alarm']] as [$days, $expected]) {
            $checks = new class(app(QueueInspector::class), $days) extends HealthChecks
            {
                public function __construct(QueueInspector $q, private ?int $days)
                {
                    parent::__construct($q);
                }

                protected function certificateExpiry(string $host): ?int
                {
                    return $this->days === null ? null : time() + $this->days * 86400 + 60;
                }
            };
            $this->assertSame($expected, $checks->certificate()['status'], "Tage: $days");
        }
    }

    public function test_hohe_fehlerrate_im_anwendungsprotokoll(): void
    {
        $file = storage_path('logs/laravel.log');
        $backup = is_file($file) ? file_get_contents($file) : null;
        try {
            $lines = '';
            for ($i = 0; $i < 6; $i++) {
                $lines .= '['.date('Y-m-d H:i:s')."] testing.ERROR: Fehler $i\n";
            }
            $lines .= '['.date('Y-m-d H:i:s', time() - 7200)."] testing.ERROR: alt\n";
            file_put_contents($file, $lines);
            config(['monitoring.errors_per_hour' => 5]);
            $this->assertSame('alarm', $this->statuses()['errors']);
            config(['monitoring.errors_per_hour' => 6]);
            $this->assertSame('ok', $this->statuses()['errors'], 'der alte Eintrag zählt nicht');
        } finally {
            $backup === null ? @unlink($file) : file_put_contents($file, $backup);
        }
    }

    public function test_alarm_wird_protokolliert_gemailt_und_nicht_wiederholt(): void
    {
        Log::spy();
        config(['monitoring.disk_min_free_percent' => 101, 'monitoring.alert_email' => 'betrieb@example.test']);
        $sent = 0;
        Event::listen(MessageSending::class, function () use (&$sent) {
            $sent++;
        });
        config(['mail.default' => 'array']);
        $this->heartbeat();
        $this->artisan('monitor:check --alert')->assertFailed();
        $this->artisan('monitor:check --alert')->assertFailed();
        Log::shouldHaveReceived('error')->with('monitor.alarm', \Mockery::any())->twice();
        $this->assertSame(1, $sent, 'derselbe Alarm wird nur einmal gemailt');
    }
}
